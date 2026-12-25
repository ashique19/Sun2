<?php

namespace App\Services\Channels;

use App\Models\CategoryTagReply;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Support\CategoryKnowledgeQuestions;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxProductQaAutomationService
{
    public const RAW_FLAG = 'auto_product_qa';

    /**
     * Conversation ids already queued this HTTP request.
     *
     * @var array<int, true>
     */
    private static array $scheduled = [];

    public function __construct(
        private InboxQuickReplyMatcher $matcher,
        private ChannelReplyService $replies,
    ) {}

    public static function scheduleAfterInbound(ChannelConversation $conversation, ChannelMessage $message): void
    {
        if ($message->direction !== ChannelMessage::DIRECTION_INBOUND) {
            return;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        if ($message->isImageAttachment() && ! $message->isStickerAttachment()) {
            return;
        }

        $text = trim((string) ($message->body ?? ''));
        if ($text === '' || app(InboxQuickReplyMatcher::class)->looksLikePriceQuery($text)) {
            return;
        }

        $conversationId = (int) $conversation->id;
        $messageId = (int) $message->id;
        if ($conversationId <= 0 || $messageId <= 0 || isset(self::$scheduled[$conversationId])) {
            return;
        }

        if (self::$scheduled === []) {
            app()->terminating(static function (): void {
                self::$scheduled = [];
            });
        }

        self::$scheduled[$conversationId] = true;

        dispatch(function () use ($conversationId, $messageId): void {
            try {
                app(self::class)->replyFromIds($conversationId, $messageId);
            } catch (Throwable $e) {
                Log::warning('Inbox product Q&A automation failed.', [
                    'conversation_id' => $conversationId,
                    'message_id' => $messageId,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }

    public function replyFromIds(int $conversationId, int $messageId): ?ChannelMessage
    {
        $conversation = ChannelConversation::query()->find($conversationId);
        $message = ChannelMessage::query()->find($messageId);
        if (! $conversation || ! $message) {
            return null;
        }

        return $this->reply($conversation, $message);
    }

    public function reply(ChannelConversation $conversation, ChannelMessage $message): ?ChannelMessage
    {
        if ($message->direction !== ChannelMessage::DIRECTION_INBOUND) {
            return null;
        }

        $text = trim((string) ($message->body ?? ''));
        if ($text === '' || $this->matcher->looksLikePriceQuery($text)) {
            return null;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return null;
        }

        return InboxPriceQueryAutomationService::withConversationLock(
            (int) $conversation->id,
            function () use ($conversation, $message, $text): ?ChannelMessage {
                if ($this->alreadyReplied($conversation, $message)) {
                    return null;
                }

                $product = $this->resolveProduct($conversation, $message);
                if (! $product) {
                    return null;
                }

                $colorReply = $this->colorAvailabilityReply($product, $text);
                if ($colorReply !== null) {
                    $matchedQuestionId = 'color_availability';
                    $replyText = $colorReply;
                } else {
                    $answers = $this->resolveLayeredAnswers($product);
                    $matchedQuestionId = $answers !== []
                        ? CategoryKnowledgeQuestions::matchQuestionId($text, array_keys($answers))
                        : null;

                    if ($matchedQuestionId !== null && isset($answers[$matchedQuestionId])) {
                        $replyText = $answers[$matchedQuestionId];
                    } else {
                        $nupurQa = $this->nupurCategoryQa($product, $text);
                        if ($nupurQa === null) {
                            return null;
                        }
                        $matchedQuestionId = $nupurQa['id'];
                        $replyText = $nupurQa['body'];
                    }
                }

                if (! app(InboxAutoReplyContextGate::class)->approveOrHold($conversation, $message, $replyText, 'product_qa:'.$matchedQuestionId)) {
                    return null;
                }

                $result = $this->replies->sendText(
                    $conversation,
                    $replyText,
                    false,
                    $message,
                );

                $stored = $result['message'] ?? null;
                if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
                    return null;
                }

                $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
                $payload[self::RAW_FLAG] = true;
                $payload['auto_product_qa_question'] = $matchedQuestionId;
                $stored->forceFill(['raw_payload' => $payload])->save();

                return $stored->fresh();
            },
        );
    }

    private function resolveProduct(ChannelConversation $conversation, ChannelMessage $inbound): ?Product
    {
        $productId = (int) ($inbound->matched_product_id ?? 0);

        if ($productId <= 0 && $inbound->reply_to_message_id) {
            $replied = ChannelMessage::query()->find($inbound->reply_to_message_id);
            $productId = $this->productIdFromMessage($replied);
        }

        if ($productId <= 0) {
            $cutoff = now()->subHours(24);
            $recent = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->where('sent_at', '>=', $cutoff)
                ->orderByDesc('id')
                ->limit(25)
                ->get(['id', 'matched_product_id', 'raw_payload']);

            foreach ($recent as $msg) {
                $productId = $this->productIdFromMessage($msg);
                if ($productId > 0) {
                    break;
                }
            }
        }

        if ($productId <= 0) {
            return null;
        }

        return Product::query()->with(['category', 'materials', 'tags'])->find($productId);
    }

    /**
     * Merge Q&A answers from lowest to highest priority:
     * 1. Category default
     * 2. Legacy Material default
     * 3. Product Tag defaults
     * 4. Category + Tag overrides
     * 5. Product-specific override
     *
     * @return array<string, string>
     */
    public function resolveLayeredAnswers(Product $product): array
    {
        $answers = CategoryKnowledgeQuestions::mergedAnswersMap(
            $product->category?->ai_reply_notes,
            $product->materials->first()?->ai_reply_notes,
        );

        $tagIds = [];
        foreach ($product->tags as $tag) {
            if (! $tag->is_active) {
                continue;
            }
            $tagIds[] = (int) $tag->id;
            foreach (CategoryKnowledgeQuestions::parseAnswers($tag->ai_reply_notes) as $qid => $ans) {
                if (trim($ans) !== '') {
                    $answers[$qid] = trim($ans);
                }
            }
        }

        if ($product->category_id && $tagIds !== []) {
            $categoryTagReplies = CategoryTagReply::query()
                ->where('category_id', $product->category_id)
                ->whereIn('product_tag_id', $tagIds)
                ->get();

            foreach ($categoryTagReplies as $override) {
                foreach (CategoryKnowledgeQuestions::parseAnswers($override->ai_reply_notes) as $qid => $ans) {
                    if (trim($ans) !== '') {
                        $answers[$qid] = trim($ans);
                    }
                }
            }
        }

        foreach (CategoryKnowledgeQuestions::parseAnswers($product->ai_reply_notes) as $qid => $ans) {
            if (trim($ans) !== '') {
                $answers[$qid] = trim($ans);
            }
        }

        if (! isset($answers['size_fit'])) {
            $sizeNames = $product->tags
                ->filter(fn ($tag) => $tag->is_active && $tag->group === 'size')
                ->pluck('name')
                ->filter()
                ->values()
                ->all();

            if ($sizeNames !== []) {
                $answers['size_fit'] = 'এই প্রোডাক্টটির সাইজ: '.implode(', ', $sizeNames).'।';
            }
        }

        return $answers;
    }

    private function colorAvailabilityReply(Product $product, string $text): ?string
    {
        $compact = preg_replace('/[\s\p{P}]+/u', '', mb_strtolower(trim($text), 'UTF-8')) ?? '';
        if ($compact === '') {
            return null;
        }

        $hasColorWord = str_contains($compact, 'কালার')
            || str_contains($compact, 'color')
            || str_contains($compact, 'colour');
        if (! $hasColorWord) {
            return null;
        }

        // Ignore color guarantee / fading questions.
        foreach (['গ্যারান্টি', 'গারান্টি', 'নষ্ট', 'যাবে', 'উঠ', 'কালো', 'guarantee', 'fade', 'nosto', 'kalo'] as $durabilityCue) {
            if (str_contains($compact, $durabilityCue)) {
                return null;
            }
        }

        $asksAvailability = false;
        foreach (['আছে', 'হবে', 'পাওয়াযাবে', 'পাওয়াযাবে', 'অন্য', 'কিকি', 'available', 'ache', 'hobe', 'other'] as $cue) {
            if (str_contains($compact, $cue)) {
                $asksAvailability = true;
                break;
            }
        }

        if (! $asksAvailability) {
            return null;
        }

        $colorNames = $product->tags
            ->filter(fn ($tag) => $tag->is_active && $tag->group === 'color')
            ->pluck('name')
            ->filter()
            ->values()
            ->all();

        if ($colorNames === []) {
            return null;
        }

        return 'এই প্রোডাক্টটি '.implode(', ', $colorNames).' কালারে পাওয়া যাচ্ছে।';
    }

    private function productIdFromMessage(?ChannelMessage $message): int
    {
        if (! $message) {
            return 0;
        }

        $matched = (int) ($message->matched_product_id ?? 0);
        if ($matched > 0) {
            return $matched;
        }

        $payload = is_array($message->raw_payload) ? $message->raw_payload : [];

        return (int) ($payload[InboxPriceQueryAutomationService::RAW_PRICED_PRODUCT_ID] ?? 0);
    }

    private function alreadyReplied(ChannelConversation $conversation, ChannelMessage $inbound): bool
    {
        $inboundId = (int) $inbound->id;

        return ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->where('reply_to_message_id', $inboundId)
            ->exists();
    }

    /**
     * Built-in Q&A fallbacks for Nupur category (category 16 / নূপুর সমগ্র).
     *
     * @return array{id: string, body: string}|null
     */
    public function nupurCategoryQa(Product $product, string $text): ?array
    {
        $catName = mb_strtolower(trim((string) ($product->category?->name ?? '')), 'UTF-8');
        $catSlug = strtolower(trim((string) ($product->category?->slug ?? '')));
        $isNupur = (int) $product->category_id === 16
            || str_contains($catName, 'নূপুর')
            || str_contains($catName, 'নুপুর')
            || str_contains($catSlug, 'nupur');

        if (! $isNupur) {
            return null;
        }

        $normalized = mb_strtolower(trim($text), 'UTF-8');
        $compact = preg_replace('/[\s\p{P}]+/u', '', $normalized) ?? '';
        if ($compact === '') {
            return null;
        }

        foreach (['baby', 'babu', 'baccha', 'bacchar', 'kids', 'kid', 'choto', 'বাচ্চা', 'বেবি', 'ছোটদের', 'ছোট'] as $babyCue) {
            if (str_contains($compact, $babyCue)) {
                return [
                    'id' => 'nupur_baby_size',
                    'body' => 'সাইজ দিলে সাইজ মত কেটে দেয়া যাবে। দাম একই থাকবে।',
                ];
            }
        }

        foreach ([
            'ইঞ্চি', 'ইনচি', 'লম্বা', 'সাইজ', 'মাপ',
            'inch', 'inchi', 'lomba', 'length', 'size',
        ] as $lengthCue) {
            if (str_contains($compact, $lengthCue)) {
                return [
                    'id' => 'nupur_length',
                    'body' => 'নূপুর বড়দের পা এর মাপে তৈরি। ১০.৫" লম্বা, সাথে দেড় ইঞ্চি এডজাস্টেবল রিং লাগানো থাকবে। মোট ১২ ইঞ্চি।',
                ];
            }
        }

        foreach ([
            'রাফইউজ', 'রাফব্যবহার', 'রাফপরা', 'রেগুলারইউজ', 'রেগুলারপরা', 'রেগুলারব্যবহার',
            'সবসময়পরা', 'সবসময়পরা', 'সবসময়ইউজ', 'সবসময়ইউজ', 'পানিলাগলে', 'পানিতেপরা',
            'roughuse', 'rafuse', 'raufuse', 'regularuse', 'dailyuse',
        ] as $roughCue) {
            if (str_contains($compact, $roughCue)) {
                return [
                    'id' => 'nupur_rough_use',
                    'body' => 'জি, রাফ ইউজ করতে পারবেন। ব্যবহারে ময়লা ও অক্সিডাইজড হবে, কিন্তু রঙ উঠবে না। ঠিকভাবে পরিষ্কার করে নিলে আবার একদম ঝকঝকে হয়ে যাবে। এগুলো অরিজিনাল পিতলের তৈরি নূপুর।',
                ];
            }
        }

        foreach ([
            'পরিষ্কার', 'পরিস্কার', 'পরিষ্কা', 'ধুবো', 'ধুতে', 'ধোয়া', 'ধোয়া', 'ওয়াশ', 'ওয়াশ',
            'clean', 'wash', 'polish', 'পলিশ', 'কালোছাড়', 'কালোছাড়', 'দাগতোল',
        ] as $cleanCue) {
            if (str_contains($compact, $cleanCue)) {
                return [
                    'id' => 'nupur_cleaning',
                    'body' => 'পিতল কালার তেঁতুলের পানিতে কিছুক্ষণ ভিজিয়ে ধুয়ে ভালো করে শুকিয়ে নিলে একদম ঝকঝকে হয়ে যাবে। আর অক্সি কালার রূপার অথবা গহনা পলিশ/কালারের দোকান থেকে ঠিক করে নিতে হবে।',
                ];
            }
        }

        foreach ([
            'guarantee', 'guaranty', 'guarnty', 'garanty', 'garranty', 'waranty', 'warranty',
            'কালারগ্যারান্টি', 'কালারগারান্টি', 'গ্যারান্টি', 'রংউঠবে', 'রঙউঠবে', 'রংযাবে', 'রঙযাবে',
            'কালোহবে', 'কালহবে', 'ronguthbe', 'rongjabe', 'kalohobe', 'colourfade', 'colorfade',
            'colorthakba', 'colorthakbe', 'colourthakba', 'colourthakbe', 'কালারথাকবে', 'রংথাকবে', 'রঙথাকবে',
        ] as $colorCue) {
            if (str_contains($compact, $colorCue)) {
                return [
                    'id' => 'nupur_color_guarantee',
                    'body' => "কালার গ্যারান্টি ২ বছর।\nব্যবহারে ময়লা ও অক্সিডাইজড হবে, কিন্তু রঙ উঠবে না। ঠিকভাবে পরিষ্কার করে নিলে আবার একদম ঝকঝকে হয়ে যাবে।",
                ];
            }
        }

        foreach ([
            'কীসের', 'কিসের', 'কীদিয়েতৈরি', 'কিদিয়েতৈরি', 'কীদিয়েতৈরি', 'কিদিয়েতৈরি',
            'মেটেরিয়াল', 'মেটেরিয়াল', 'ম্যাটেরিয়াল', 'ম্যাটেরিয়াল', 'ম্যাটারিয়াল',
            'পিতলেরকি', 'পিতলকি', 'রূপা', 'রুপা', 'চাঁদি', 'চান্দি',
            'kiser', 'kisher', 'material', 'meterial', 'pitoler', 'brass', 'silver',
        ] as $matCue) {
            if (str_contains($compact, $matCue)) {
                return [
                    'id' => 'nupur_material',
                    'body' => 'অরিজিনাল পিতলের নূপুর।',
                ];
            }
        }

        return null;
    }
}
