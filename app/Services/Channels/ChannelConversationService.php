<?php

namespace App\Services\Channels;

use App\Events\InboxMessageStored;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ChannelConversationService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function findOrCreate(string $channel, string $externalUserId, array $attributes = []): ChannelConversation
    {
        $conversation = ChannelConversation::query()->firstOrCreate(
            [
                'channel' => $channel,
                'external_user_id' => $externalUserId,
            ],
            array_merge([
                'external_account_id' => $attributes['external_account_id'] ?? null,
                'customer_name' => $attributes['customer_name'] ?? null,
                'meta' => $attributes['meta'] ?? null,
            ], array_filter([
                'customer_phone' => $attributes['customer_phone'] ?? null,
            ], fn ($v) => $v !== null)),
        );

        $dirty = false;
        foreach (['external_account_id', 'customer_name', 'customer_phone'] as $field) {
            if (! empty($attributes[$field]) && $conversation->{$field} !== $attributes[$field]) {
                $conversation->{$field} = $attributes[$field];
                $dirty = true;
            }
        }
        if ($dirty) {
            $conversation->save();
        }

        return $conversation;
    }

    /**
     * @param  array{
     *     external_message_id?: ?string,
     *     direction: string,
     *     body?: ?string,
     *     media_url?: ?string,
     *     media_mime?: ?string,
     *     reply_to_message_id?: ?int,
     *     raw_payload?: ?array,
     *     sent_at?: ?\DateTimeInterface|string
     * }  $payload
     */
    public function storeMessage(ChannelConversation $conversation, array $payload): ChannelMessage
    {
        return DB::transaction(function () use ($conversation, $payload) {
            $externalId = $payload['external_message_id'] ?? null;

            if (is_string($externalId) && $externalId !== '') {
                $existing = ChannelMessage::query()
                    ->where('channel_conversation_id', $conversation->id)
                    ->where('external_message_id', $externalId)
                    ->first();

                if ($existing) {
                    $this->backfillReplyTo($existing, $payload['reply_to_message_id'] ?? null);

                    return $existing;
                }
            }

            $sentAt = isset($payload['sent_at'])
                ? Carbon::parse($payload['sent_at'])
                : now();

            $message = ChannelMessage::query()->create([
                'channel_conversation_id' => $conversation->id,
                'external_message_id' => $externalId,
                'reply_to_message_id' => $payload['reply_to_message_id'] ?? null,
                'direction' => $payload['direction'],
                'body' => $payload['body'] ?? null,
                'media_url' => $payload['media_url'] ?? null,
                'media_mime' => $payload['media_mime'] ?? null,
                'raw_payload' => $payload['raw_payload'] ?? null,
                'sent_at' => $sentAt,
            ]);

            if ($payload['direction'] === ChannelMessage::DIRECTION_INBOUND) {
                if ($conversation->last_inbound_at === null || $sentAt->greaterThan($conversation->last_inbound_at)) {
                    $conversation->forceFill(['last_inbound_at' => $sentAt])->save();
                }

                if ($message->hasMedia()) {
                    ChannelMessageImageMatchService::prewarmAfterResponse($message);
                }

                $isFreshInbound = $sentAt->greaterThanOrEqualTo(now()->subMinutes(10))
                    && ($conversation->last_outbound_at === null || $sentAt->greaterThanOrEqualTo($conversation->last_outbound_at));

                if ($isFreshInbound) {
                    ChannelOrderDraftCatcher::scheduleAfterInbound($conversation);
                    InboxMetaAdFaqAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxPriceQueryAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxHiReplyAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxProductQaAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxStockAvailabilityAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxPaymentNumberAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxMultiProductTotalAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxColorGuaranteeAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxDeliveryChargeAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxDeliveryReceiptAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxLocationAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxAdvanceAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxPriceNegotiateAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxOrderProcessAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxThanksAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxVideoRequestAutomationService::scheduleAfterInbound($conversation, $message);
                    InboxEarringIncludedAutomationService::scheduleAfterInbound($conversation, $message);
                }
            } elseif ($conversation->last_outbound_at === null || $sentAt->greaterThan($conversation->last_outbound_at)) {
                $conversation->forceFill(['last_outbound_at' => $sentAt])->save();
            }

            if (config('channels.inbox.realtime_enabled')) {
                $channel = (string) $conversation->channel;
                $dispatch = function () use ($message, $channel): void {
                    try {
                        broadcast(InboxMessageStored::fromMessage($message->fresh() ?? $message, $channel));
                    } catch (Throwable $e) {
                        // Missing Pusher SDK / Reverb misconfig must not fail message ingest or replies.
                        Log::warning('Inbox realtime broadcast failed.', [
                            'message_id' => $message->id,
                            'conversation_id' => $message->channel_conversation_id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                };

                // RefreshDatabase keeps an open transaction; afterCommit would never fire in tests.
                if (app()->runningUnitTests() || DB::transactionLevel() === 0) {
                    $dispatch();
                } else {
                    DB::afterCommit($dispatch);
                }
            }

            return $message;
        }, 3);
    }

    public function resolveReplyToId(ChannelConversation $conversation, mixed $replyToMid): ?int
    {
        if (! is_string($replyToMid)) {
            return null;
        }

        $mid = trim($replyToMid);
        if ($mid === '') {
            return null;
        }

        $id = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('external_message_id', $mid)
            ->value('id');

        if ($id) {
            return (int) $id;
        }

        $id = ChannelMessage::query()
            ->where('channel_conversation_id', $conversation->id)
            ->where('external_message_id', 'like', $mid.'#%')
            ->orderBy('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    private function backfillReplyTo(ChannelMessage $message, mixed $replyToId): void
    {
        if ($message->reply_to_message_id !== null || ! is_int($replyToId) || $replyToId <= 0) {
            return;
        }

        if ($replyToId === $message->id) {
            return;
        }

        $message->forceFill(['reply_to_message_id' => $replyToId])->save();
    }
}
