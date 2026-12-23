<?php

namespace App\Services\Channels;

use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Setting;

class InboxAutoReplyMistakeLog
{
    public const SETTING_KEY = 'channels.inbox.auto_reply_mistakes';

    public const MAX_ENTRIES = 50;

    public static function isAutoReply(ChannelMessage $message): bool
    {
        if ($message->direction !== ChannelMessage::DIRECTION_OUTBOUND) {
            return false;
        }

        $payload = is_array($message->raw_payload) ? $message->raw_payload : [];
        foreach ($payload as $key => $val) {
            if (is_string($key) && str_starts_with($key, 'auto_') && $val) {
                return true;
            }
        }

        return false;
    }

    public static function detectAutomationName(ChannelMessage $message): string
    {
        $payload = is_array($message->raw_payload) ? $message->raw_payload : [];
        foreach ($payload as $key => $val) {
            if (is_string($key) && str_starts_with($key, 'auto_') && $val) {
                return substr($key, 5);
            }
        }

        return 'unknown';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        $raw = Setting::getValue(self::SETTING_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function record(
        ChannelConversation $conversation,
        ChannelMessage $outbound,
        ?ChannelMessage $replyTo = null,
        ?int $userId = null,
    ): array {
        $entries = self::all();
        $outboundId = (int) $outbound->id;

        foreach ($entries as $existing) {
            if ((int) ($existing['outbound_message_id'] ?? 0) === $outboundId) {
                return $existing;
            }
        }

        $entry = [
            'outbound_message_id' => $outboundId,
            'conversation_id' => (int) $conversation->id,
            'customer' => (string) ($conversation->customer_name ?: 'Customer #'.$conversation->id),
            'automation' => self::detectAutomationName($outbound),
            'customer_message' => trim((string) ($replyTo?->body ?? '')),
            'auto_reply' => trim((string) ($outbound->body ?? '')),
            'flagged_by' => $userId,
            'at' => now()->toIso8601String(),
        ];

        array_unshift($entries, $entry);
        $entries = array_slice($entries, 0, self::MAX_ENTRIES);

        Setting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['value' => json_encode($entries, JSON_UNESCAPED_UNICODE)],
        );

        return $entry;
    }

    public static function remove(int $outboundMessageId): void
    {
        $entries = array_values(array_filter(
            self::all(),
            static fn (array $e): bool => (int) ($e['outbound_message_id'] ?? 0) !== $outboundMessageId,
        ));

        Setting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['value' => json_encode($entries, JSON_UNESCAPED_UNICODE)],
        );
    }

    public static function clear(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['value' => json_encode([])],
        );
    }
}
