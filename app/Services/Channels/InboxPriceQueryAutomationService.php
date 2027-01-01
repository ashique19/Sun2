<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxPricedImageSender;
use App\Support\Bangla;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxPriceQueryAutomationService
{
    public const PHOTO_REQUEST_BODY = 'প্রডাক্টের ছবি দিবেন প্লিজ';

    public const LOW_MATCH_WAIT_BODY = 'এই প্রডাক্টের দাম জানানোর জন্য কিছুক্ষণ সময় দিবেন কাইন্ডলি';

    public const MATCH_MIN_PERCENT = 87.0;

    public const SESSION_MINUTES = 60;

    public const RAW_PHOTO_REQUEST = InboxPricePhotoRequestService::RAW_FLAG;

    public const RAW_PRICED_IMAGE = 'auto_priced_image';

    public const RAW_PRICED_PRODUCT_ID = 'auto_priced_product_id';

    public const RAW_PRICED_REMINDER = 'auto_priced_reminder';

    public const PRICED_REMINDER_BODY = 'উপরে ছবিতে দাম লিখে দিয়েছি, চেক করবেন প্লিজ।';

    public const RAW_LOW_MATCH_WAIT = 'auto_low_match_wait';

    /**
     * Conversation ids already queued this HTTP request.
     *
     * @var array<int, true>
     */
    private static array $scheduledPriceAsks = [];

    /**
     * Photo message ids already queued this HTTP request.
     *
     * @var array<int, true>
     */
    private static array $scheduledPhotos = [];

    private static bool $terminatingRegistered = false;

    public function __construct(
        private InboxAutomationSettings $settings,
        private InboxQuickReplyMatcher $matcher,
        private InboxPricePhotoRequestService $photoRequests,
        private ChannelMessageImageMatchService $matches,
        private InboxPricedImageSender $pricedImages,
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

        $settings = app(InboxAutomationSettings::class);
        if (! $settings->anyEnabled()) {
            return;
        }

        if ($message->isImageAttachment() && ! $message->isStickerAttachment()) {
            return;
        }

        if (! app(self::class)->isPriceAsk($message)) {
            return;
        }

        $conversationId = (int) $conversation->id;
        $messageId = (int) $message->id;
        if ($conversationId <= 0 || $messageId <= 0 || isset(self::$scheduledPriceAsks[$conversationId])) {
            return;
        }

        self::resetScheduledOnTerminate();
        self::$scheduledPriceAsks[$conversationId] = true;

        dispatch(function () use ($conversationId, $messageId): void {
            try {
                app(self::class)->handlePriceAskFromIds($conversationId, $messageId);
            } catch (Throwable $e) {
                Log::warning('Inbox price-query automation failed.', [
                    'conversation_id' => $conversationId,
                    'message_id' => $messageId,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }

    public static function scheduleAfterMatch(ChannelMessage $photo): void
    {
        if ($photo->direction !== ChannelMessage::DIRECTION_INBOUND
            || ! $photo->isImageAttachment()
            || $photo->isStickerAttachment()) {
            return;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $settings = app(InboxAutomationSettings::class);
        if (! $settings->enabled(InboxAutomationSettings::PRICED_IMAGE)
            && ! $settings->enabled(InboxAutomationSettings::LOW_MATCH_WAIT)) {
            return;
        }

        $photoId = (int) $photo->id;
        if ($photoId <= 0 || isset(self::$scheduledPhotos[$photoId])) {
            return;
        }

        self::resetScheduledOnTerminate();
        self::$scheduledPhotos[$photoId] = true;

        dispatch(function () use ($photoId): void {
            try {
                app(self::class)->handleMatchedPhotoFromId($photoId);
            } catch (Throwable $e) {
                Log::warning('Inbox price-query photo automation failed.', [
                    'message_id' => $photoId,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }

    public function handlePriceAskFromIds(int $conversationId, int $messageId): void
    {
        $conversation = ChannelConversation::query()->with('messages')->find($conversationId);
        $message = ChannelMessage::query()->find($messageId);
        if (! $conversation || ! $message) {
            return;
        }

        $this->handlePriceAsk($conversation, $message);
    }

    public function handleMatchedPhotoFromId(int $photoId): void
    {
        $photo = ChannelMessage::query()->find($photoId);
        if (! $photo) {
            return;
        }

        $conversation = ChannelConversation::query()
            ->with('messages')
            ->find((int) $photo->channel_conversation_id);
        if (! $conversation) {
            return;
        }

        $this->handleMatchedPhoto($conversation, $photo);
    }

    public function handlePriceAsk(ChannelConversation $conversation, ChannelMessage $message): void
    {
        if (! $this->settings->anyEnabled()) {
            return;
        }

        if (! $this->isPriceAsk($message)) {
            return;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return;
        }

        $conversation->loadMissing('messages');
        $photos = $this->sessionProductImages($conversation);

        if ($photos === []) {
            if (! $this->settings->enabled(InboxAutomationSettings::PHOTO_REQUEST)) {
                return;
            }

            $this->photoRequests->requestProductPhoto($conversation, $message);

            return;
        }

        usort($photos, function (ChannelMessage $a, ChannelMessage $b): int {
            return $this->matches->topMatchPercent($b) <=> $this->matches->topMatchPercent($a);
        });

        $sentAny = false;
        foreach ($photos as $photo) {
            if ($this->handleMatchedPhoto($conversation, $photo) !== null) {
                $sentAny = true;
            }
        }

        if (! $sentAny && $this->hasEarlierPricedImageInSession($conversation, $message) && ! $this->alreadySentPricedReminder($conversation)) {
            $this->sendPricedReminder($conversation, $message);
        }
    }

    public function handleMatchedPhoto(ChannelConversation $conversation, ChannelMessage $photo): ?ChannelMessage
    {
        $conversation->loadMissing('messages');
        $photo->refresh();

        if (! $this->isSessionProductImage($conversation, $photo)) {
            return null;
        }

        if (! $this->sessionHasPriceAsk($conversation)) {
            return null;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return null;
        }

        if ($this->alreadyAutoRepliedTo($conversation, $photo)) {
            return null;
        }

        if (! $this->matches->hasFinishedMatching($photo)) {
            return null;
        }

        $percent = $this->matches->topMatchPercent($photo);
        $productId = $this->matches->topMatchProductId($photo);

        if ($percent >= self::MATCH_MIN_PERCENT && $productId > 0) {
            if (! $this->settings->enabled(InboxAutomationSettings::PRICED_IMAGE)) {
                return null;
            }

            if ($this->alreadySentAutoPricedImage($conversation, $productId)) {
                return null;
            }

            return $this->sendPricedImage($conversation, $photo, $productId);
        }

        if (! $this->settings->enabled(InboxAutomationSettings::LOW_MATCH_WAIT)) {
            return null;
        }

        if ($this->alreadySentWaitText($conversation)) {
            return null;
        }

        return $this->sendWaitText($conversation, $photo);
    }

    public function isPriceAsk(ChannelMessage $message): bool
    {
        $text = (string) ($message->body ?? '');
        if (
            $this->matcher->isPriceNegotiateAsk($message)
            || $this->matcher->looksLikePriceNegotiate($text)
            || $this->matcher->looksLikeFixedPriceAsk($text)
            || $this->matcher->looksLikeDeliveryCharge($text)
            || $this->looksLikeCombinedTotalAsk($text)
        ) {
            return false;
        }

        return $this->matcher->isWhichProductPriceAsk($message);
    }

    public function looksLikeCombinedTotalAsk(string $text): bool
    {
        $normalized = mb_strtolower(trim($text), 'UTF-8');
        if ($normalized === '') {
            return false;
        }

        $compact = preg_replace('/[\s\p{P}]+/u', '', $normalized) ?? '';
        if ($compact === '') {
            return false;
        }

        foreach ([
            'দোনোটামিলে', 'দুনোটামিলে', 'দুইটামিলে', 'দুটোমিলে', 'দুটিমিলে',
            'তিনটামিলে', 'সবগুলোমিলে', 'সবগুলমিলে', 'সবমিলে', 'সর্বমোট',
            'একসাথেকত', 'একসাথেদাম', 'মোটকত', 'মোটদাম', 'টোটাল',
            'donotamile', 'duitamile', 'sobmile', 'shobmile', 'motkoto', 'total', 'alltogether',
        ] as $cue) {
            if (str_contains($compact, $cue)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<ChannelMessage>
     */
    public function sessionProductImages(ChannelConversation $conversation): array
    {
        $cutoff = $this->sessionCutoff();
        $out = [];

        foreach ($conversation->messages as $message) {
            if (! $this->matcher->isInboundProductImage($message)) {
                continue;
            }

            if (! $this->isInSession($message, $cutoff)) {
                continue;
            }

            $out[] = $message;
        }

        return $out;
    }

    public function sessionHasPriceAsk(ChannelConversation $conversation): bool
    {
        $cutoff = $this->sessionCutoff();

        foreach ($conversation->messages as $message) {
            if (! $this->isInSession($message, $cutoff)) {
                continue;
            }

            if ($this->isPriceAsk($message) || $this->isOutboundPhotoPrompt($message)) {
                return true;
            }
        }

        return false;
    }

    private function isOutboundPhotoPrompt(ChannelMessage $message): bool
    {
        if ($message->direction !== ChannelMessage::DIRECTION_OUTBOUND) {
            return false;
        }

        $body = trim((string) ($message->body ?? ''));
        if ($body === '') {
            return false;
        }

        return preg_match('/(?:দাম\s*জানতে|অর্ডার\s*করতে|প্রো?ডাক্টের\s*ছবি|ছবি\s*(?:পাঠিয়ে|পাঠিয়ে|পাঠান|দিবেন|দিন))/u', $body) === 1;
    }

    private function isSessionProductImage(ChannelConversation $conversation, ChannelMessage $photo): bool
    {
        if ((int) $photo->channel_conversation_id !== (int) $conversation->id) {
            return false;
        }

        if (! $this->matcher->isInboundProductImage($photo)) {
            return false;
        }

        return $this->isInSession($photo, $this->sessionCutoff());
    }

    /**
     * @template T
     *
     * @param  callable(): T  $then
     * @return T
     */
    public static function withConversationLock(int $conversationId, callable $then): mixed
    {
        return DB::transaction(function () use ($conversationId, $then): mixed {
            $locked = ChannelConversation::query()->whereKey($conversationId)->lockForUpdate()->first();
            if (! $locked) {
                return null;
            }

            return $then();
        });
    }

    private function sendPricedImage(ChannelConversation $conversation, ChannelMessage $photo, int $productId): ?ChannelMessage
    {
        $product = Product::query()
            ->with('category')
            ->published()
            ->whereKey($productId)
            ->first();
        if (! $product) {
            return null;
        }

        return self::withConversationLock((int) $conversation->id, function () use ($conversation, $photo, $product, $productId): ?ChannelMessage {
            if ($this->alreadySentAutoPricedImage($conversation, $productId)) {
                return null;
            }

            $result = $this->pricedImages->send($conversation, $product, $photo);
            $stored = $result['message'] ?? null;
            if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
                return null;
            }

            return $this->flagOutbound($stored, self::RAW_PRICED_IMAGE, [
                self::RAW_PRICED_PRODUCT_ID => $productId,
            ]);
        });
    }

    /**
     * For bangles priced per piece, follow the priced image with a clear 1-piece / 1-pair breakdown.
     */
    public function banglePiecePairNote(Product $product): ?string
    {
        $unit = mb_strtolower(trim($product->priceUnitLabel()), 'UTF-8');
        if (! in_array($unit, ['পিস', 'piece', 'pc', 'pcs'], true)) {
            return null;
        }

        $price = (float) ($product->price ?? 0);
        if ($price <= 0 || ! $this->isBanglesProduct($product)) {
            return null;
        }

        $single = $this->formatBanglaPrice($price);
        $pair = $this->formatBanglaPrice($price * 2);

        return "১ পিসের দাম {$single} টাকা।\n১ জোড়ার দাম {$pair} টাকা।";
    }

    private function isBanglesProduct(Product $product): bool
    {
        $category = $product->category;
        $names = array_filter([
            (string) ($category?->name ?? ''),
            (string) ($category?->slug ?? ''),
        ]);

        foreach ($names as $label) {
            if (preg_match('/bangle|চুড়ি|চুড়ি|বালা|\bbala\b/iu', $label)) {
                return true;
            }
        }

        return false;
    }

    private function formatBanglaPrice(float $amount): string
    {
        $formatted = fmod($amount, 1.0) === 0.0
            ? number_format($amount, 0, '.', '')
            : rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');

        return Bangla::digits($formatted);
    }

    private function sendWaitText(ChannelConversation $conversation, ChannelMessage $photo): ?ChannelMessage
    {
        return self::withConversationLock((int) $conversation->id, function () use ($conversation, $photo): ?ChannelMessage {
            if ($this->alreadySentWaitText($conversation)) {
                return null;
            }

            $result = $this->replies->sendText(
                $conversation,
                self::LOW_MATCH_WAIT_BODY,
                false,
                $photo,
            );

            $stored = $result['message'] ?? null;
            if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
                return null;
            }

            return $this->flagOutbound($stored, self::RAW_LOW_MATCH_WAIT);
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function flagOutbound(ChannelMessage $stored, string $flag, array $extra = []): ChannelMessage
    {
        $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
        $payload[$flag] = true;
        foreach ($extra as $key => $value) {
            $payload[$key] = $value;
        }
        $stored->forceFill(['raw_payload' => $payload])->save();

        return $stored->fresh() ?? $stored;
    }

    private function alreadyAutoRepliedTo(ChannelConversation $conversation, ChannelMessage $inbound): bool
    {
        return ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->where('reply_to_message_id', (int) $inbound->id)
            ->exists();
    }

    private function alreadySentAutoPricedImage(ChannelConversation $conversation, int $productId): bool
    {
        if ($productId <= 0) {
            return false;
        }

        $cutoff = now()->subHours(24);
        $recentOutbounds = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->where('sent_at', '>=', $cutoff)
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        foreach ($recentOutbounds as $row) {
            $payload = is_array($row->raw_payload) ? $row->raw_payload : [];
            $isAutoPriced = ($payload[self::RAW_PRICED_IMAGE] ?? false) === true;
            $isStaffPriced = (int) ($payload['priced_image_product_id'] ?? 0) === $productId
                || ((int) ($row->matched_product_id ?? 0) === $productId && $row->isImageAttachment());

            if ($isStaffPriced) {
                return true;
            }

            if (! $isAutoPriced) {
                continue;
            }

            $flaggedId = (int) ($payload[self::RAW_PRICED_PRODUCT_ID] ?? 0);
            if ($flaggedId === $productId) {
                return true;
            }

            if ($flaggedId > 0) {
                continue;
            }

            $replyToId = (int) ($row->reply_to_message_id ?? 0);
            if ($replyToId <= 0) {
                continue;
            }

            $photo = $conversation->messages->firstWhere('id', $replyToId)
                ?? ChannelMessage::query()->find($replyToId);
            if ($photo && $this->matches->topMatchProductId($photo) === $productId) {
                return true;
            }
        }

        return false;
    }

    private function hasEarlierPricedImageInSession(ChannelConversation $conversation, ChannelMessage $inbound): bool
    {
        $threshold = ($inbound->sent_at ?? now())->copy()->subMinutes(2);
        $hasEarlier = false;

        foreach ($this->sessionOutbounds($conversation) as $row) {
            $payload = is_array($row->raw_payload) ? $row->raw_payload : [];
            $isPriced = ($payload[self::RAW_PRICED_IMAGE] ?? false) === true
                || ! empty($payload['priced_image_product_id']);

            if (! $isPriced || $row->sent_at === null) {
                continue;
            }

            if ($row->sent_at->gt($threshold)) {
                return false;
            }

            $hasEarlier = true;
        }

        return $hasEarlier;
    }

    private function alreadySentPricedReminder(ChannelConversation $conversation): bool
    {
        foreach ($this->sessionOutbounds($conversation) as $row) {
            $payload = is_array($row->raw_payload) ? $row->raw_payload : [];
            if (($payload[self::RAW_PRICED_REMINDER] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    private function sendPricedReminder(ChannelConversation $conversation, ChannelMessage $inbound): ?ChannelMessage
    {
        return self::withConversationLock((int) $conversation->id, function () use ($conversation, $inbound): ?ChannelMessage {
            if ($this->alreadySentPricedReminder($conversation) || $this->alreadyAutoRepliedTo($conversation, $inbound)) {
                return null;
            }

            $recentCutoff = now()->subMinutes(30);
            $hasRecentPricedImage = ChannelMessage::query()
                ->where('channel_conversation_id', $conversation->id)
                ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
                ->where('sent_at', '>=', $recentCutoff)
                ->get(['raw_payload'])
                ->contains(fn (ChannelMessage $row): bool => (bool) (is_array($row->raw_payload) ? ($row->raw_payload[self::RAW_PRICED_IMAGE] ?? false) : false));

            if (! $hasRecentPricedImage) {
                return null;
            }

            if (! app(InboxAutoReplyContextGate::class)->approveOrHold($conversation, $inbound, self::PRICED_REMINDER_BODY, 'price_query_reminder')) {
                return null;
            }

            $result = $this->replies->sendText(
                $conversation,
                self::PRICED_REMINDER_BODY,
                false,
                $inbound,
            );

            $stored = $result['message'] ?? null;
            if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
                return null;
            }

            return $this->flagOutbound($stored, self::RAW_PRICED_REMINDER);
        });
    }

    private function alreadySentWaitText(ChannelConversation $conversation): bool
    {
        foreach ($this->sessionOutbounds($conversation) as $row) {
            $payload = is_array($row->raw_payload) ? $row->raw_payload : [];
            if (($payload[self::RAW_LOW_MATCH_WAIT] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<ChannelMessage>
     */
    private function sessionOutbounds(ChannelConversation $conversation): array
    {
        $cutoff = $this->sessionCutoff();
        $out = [];

        foreach (ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('direction', ChannelMessage::DIRECTION_OUTBOUND)
            ->get() as $row) {
            if ($this->isInSession($row, $cutoff)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    public static function sessionMinutes(): int
    {
        return max(1, (int) config('channels.inbox.auto_session_minutes', self::SESSION_MINUTES));
    }

    public static function sessionCutoff(): Carbon
    {
        return now()->subMinutes(self::sessionMinutes());
    }

    private function isInSession(ChannelMessage $message, Carbon $cutoff): bool
    {
        if ($message->sent_at === null) {
            return true;
        }

        return $message->sent_at->greaterThanOrEqualTo($cutoff);
    }

    private static function resetScheduledOnTerminate(): void
    {
        if (self::$terminatingRegistered) {
            return;
        }

        self::$terminatingRegistered = true;
        app()->terminating(static function (): void {
            self::$scheduledPriceAsks = [];
            self::$scheduledPhotos = [];
            self::$terminatingRegistered = false;
        });
    }
}
