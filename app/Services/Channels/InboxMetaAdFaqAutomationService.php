<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use Illuminate\Support\Facades\Log;
use Throwable;

class InboxMetaAdFaqAutomationService
{
    public const RAW_FLAG = 'auto_meta_ad_faq';

    /** @var array<int, true> */
    private static array $scheduled = [];

    public function __construct(private ChannelReplyService $replies) {}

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
        if ($text === '' || self::matchReply($text) === null) {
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
                Log::warning('Inbox Meta Ad FAQ automation failed.', [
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

    /**
     * Match Meta Messenger Ad conversation template FAQ questions (e.g. পিতলের নূপুর).
     *
     * @return array{key: string, body: string}|null
     */
    public static function matchReply(string $text): ?array
    {
        $normalized = mb_strtolower(trim($text), 'UTF-8');
        if ($normalized === '') {
            return null;
        }

        $compact = preg_replace('/[\s\p{P}]+/u', '', $normalized) ?? '';
        if ($compact === '') {
            return null;
        }

        // 1. পিতলের নুপুরের দাম ও চার্জ?
        if (
            (str_contains($compact, 'নুপুর') || str_contains($compact, 'নূপুর'))
            && str_contains($compact, 'দাম')
            && str_contains($compact, 'চার্জ')
        ) {
            return [
                'key' => 'nupur_price_and_charge',
                'body' => "নূপুরের দাম ও সব ডিজাইন পাবেন নিচের লিংকে:\nhttps://sundoritoma.com/category/nupur-collection\n\nডেলিভারি চার্জ ঢাকা শহরে ৮০ টাকা, ঢাকার বাইরে ১২০ টাকা।",
            ];
        }

        // 2. নুপুরের পরিষ্কার করব কিভাবে?
        if (
            (str_contains($compact, 'নুপুর') || str_contains($compact, 'নূপুর'))
            && (str_contains($compact, 'পরিষ্কার') || str_contains($compact, 'পরিস্কার') || str_contains($compact, 'পরিষ্কা'))
        ) {
            return [
                'key' => 'nupur_cleaning',
                'body' => 'পিতল কালার তেঁতুলের পানিতে কিছুক্ষণ ভিজিয়ে ধুয়ে ভালো করে শুকিয়ে নিলে একদম ঝকঝকে হয়ে যাবে। আর অক্সি কালার রূপার অথবা গহনা পলিশ/কালারের দোকান থেকে ঠিক করে নিতে হবে।',
            ];
        }

        // 3. কিভাবে অর্ডার করতে পারি?
        if (in_array($compact, [
            'কিভাবেঅর্ডারকরতেপারি',
            'কীভাবেঅর্ডারকরতেপারি',
            'কিভাবেআর্ডারকরতেপারি',
            'কীভাবেআর্ডারকরতেপারি',
        ], true)) {
            return [
                'key' => 'nupur_how_to_order',
                'body' => "ওয়েবসাইটে অর্ডার করুন, দ্রুত পৌঁছে যাবে আপনার ঠিকানায়:\nhttps://sundoritoma.com/category/nupur-collection\n\nসাহায্যের দরকার হলে এখানেই মেসেজ করুন অথবা হোয়াটসঅ্যাপ করুন: 01880001255",
            ];
        }

        // 4. নুপুরের সাইজ কত?
        if (
            (str_contains($compact, 'নুপুর') || str_contains($compact, 'নূপুর'))
            && (str_contains($compact, 'সাইজ') || str_contains($compact, 'মাপ') || str_contains($compact, 'size'))
        ) {
            return [
                'key' => 'nupur_size',
                'body' => 'সাড়ে ১০ ইঞ্চি (রেগুলার বড়দের সাইজ) + দেড় ইঞ্চি রিং লাগানো থাকবে সাইজ এডজাস্ট করার জন্য — মোট ১২ ইঞ্চি।',
            ];
        }

        // 5. নুপুর / পায়েল কালেকশন, ডিজাইন বা আরো ছবি দেখতে চাইলে
        $mentionsNupurOrPayel = (bool) preg_match(
            '/(নুপুর|নূপুর|পায়েল|পায়েল|\bnupur\b|\bpayel\b|\bpayal\b|\banklets?\b)/iu',
            $normalized
        );
        $asksCollectionOrPhotos = (bool) preg_match(
            '/(কালেকশন|ডিজাইন|ছবি|পিক|ফটো|দেখান|দেখতে|আরো|আরও|কিকি|কি\s*কি|সব|\bcollections?\b|\bdesigns?\b|\bphotos?\b|\bpics?\b|\bpictures?\b|\bimages?\b|\bmore\b|\baro\b|\bki\s*ki\b|\bshow\b)/iu',
            $normalized
        );

        if ($mentionsNupurOrPayel && $asksCollectionOrPhotos) {
            return [
                'key' => 'nupur_collection_link',
                'body' => "আমাদের সব নূপুরের ছবি ও দাম পাবেন নিচের লিংকে:\nhttps://sundoritoma.com/category/nupur-collection",
            ];
        }

        // 6. ছবির মতো / হুবহু / same to same প্রোডাক্ট পাবো তো?
        $asksSameAsPhoto = (bool) preg_match(
            '/(same\s*to\s*same|same\s+as\s+(photo|pic|picture|image)|exact\s+same|chobir\s*moto|ছবির\s*মত|ছবির\s*মতো|হুবহু|\bhub[ou]hu\b|same\s+product\s+pab[eo]|same\s+ashbe|একই\s*রকম\s*পাব)/iu',
            $normalized
        );

        if ($asksSameAsPhoto) {
            return [
                'key' => 'same_as_photo_assurance',
                'body' => 'জি, হুবহু ছবির মতো প্রোডাক্টই পাবেন।',
            ];
        }

        // 7. সিলভার / অক্সি কালার কিসের তৈরি?
        $mentionsSilverOrOxy = (bool) preg_match(
            '/(সিলভার|অক্সি|\bsilver\b|\boxy\b|\boxidized\b)/iu',
            $normalized
        );
        $asksMaterial = (bool) preg_match(
            '/(কিসের\s*তৈরি|কি\s*দিয়ে\s*তৈরি|কি\s*দিয়ে\s*তৈরি|কিসের|ম্যাটেরিয়াল|ম্যাটেরিয়াল|মেটেরিয়াল|মেটেরিয়াল|\bkiser\s*toiri\b|\bki\s*diye\s*toiri\b|\bmaterial\b)/iu',
            $normalized
        );

        if ($mentionsSilverOrOxy && $asksMaterial) {
            return [
                'key' => 'silver_material',
                'body' => 'অরিজিনাল পিতলের উপর অক্সি সিলভার ফিনিশিং দেয়া।',
            ];
        }

        // 8. পোস্ট-ডেলিভারি সমস্যা / সাইজ ছোট-বড় / ভাঙা / ভুল প্রোডাক্ট
        $looksLikeIssue = (bool) preg_match(
            '/(ছোট\s*হয়েছে|ছোট\s*হয়েছে|বড়\s*হয়েছে|বড়\s*হয়েছে|ভেঙে\s*গেছে|ভাঙা\s*এসেছে|ভাঙ্গা\s*এসেছে|নষ্ট\s*এসেছে|ভুল\s*(প্রোডাক্ট|প্রডাক্ট|জিনিস|পাঠিয়েছেন|পাঠিয়েছেন|এসেছে)|ছেঁড়া\s*এসেছে|ছিঁড়ে\s*গেছে|too\s*small|too\s*big|doesn\'?t\s*fit|wrong\s*(item|product)|broken\s*(item|product))/iu',
            $normalized
        );

        if ($looksLikeIssue) {
            return [
                'key' => 'post_delivery_issue_hold',
                'body' => 'দুঃখিত আপনার অসুবিধার জন্য। একটু সময় দিবেন প্লিজ, আমরা বিষয়টি চেক করে শীঘ্রই জানাচ্ছি।',
            ];
        }

        return null;
    }

    public function reply(ChannelConversation $conversation, ChannelMessage $message): ?ChannelMessage
    {
        $match = self::matchReply((string) ($message->body ?? ''));
        if ($match === null) {
            return null;
        }

        if (! $conversation->isWithinMessagingWindow()) {
            return null;
        }

        return InboxPriceQueryAutomationService::withConversationLock(
            (int) $conversation->id,
            function () use ($conversation, $message, $match): ?ChannelMessage {
                if (InboxAutoReplyContextGate::isHumanActive((int) $conversation->id)) {
                    return null;
                }

                if (! InboxAutoReplyContextGate::claimInboundMessage((int) $message->id)) {
                    return null;
                }

                $result = $this->replies->sendText(
                    $conversation,
                    $match['body'],
                    false,
                    $message,
                );

                $stored = $result['message'] ?? null;
                if (! ($result['ok'] ?? false) || ! $stored instanceof ChannelMessage) {
                    return null;
                }

                $payload = is_array($stored->raw_payload) ? $stored->raw_payload : [];
                $payload[self::RAW_FLAG] = true;
                $payload['auto_meta_ad_faq_key'] = $match['key'];
                $stored->forceFill(['raw_payload' => $payload])->save();

                return $stored->fresh();
            },
        );
    }
}
