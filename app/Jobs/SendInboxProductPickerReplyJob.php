<?php

namespace App\Jobs;

use App\Models\Category;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\Product;
use App\Services\Admin\InboxProductReplyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SendInboxProductPickerReplyJob implements ShouldQueue
{
    use Queueable;

    public const ACTION_ALBUM = 'album';

    public const ACTION_LINK = 'link';

    public const ACTION_PRICE = 'price';

    public const ACTION_CATEGORY_LINK = 'category_link';

    private const PENDING_TTL_SECONDS = 180;

    public string $dispatchKey;

    public function __construct(
        public string $action,
        public int $conversationId,
        public int $targetId,
        public ?int $replyToMessageId = null,
    ) {
        $this->dispatchKey = (string) Str::uuid();
    }

    public static function pendingCacheKey(int $conversationId): string
    {
        return 'inbox:pending-picker-sends:'.$conversationId;
    }

    public static function pendingCount(int $conversationId): int
    {
        return max(0, (int) Cache::get(self::pendingCacheKey($conversationId), 0));
    }

    public static function incrementPending(int $conversationId): int
    {
        $next = self::pendingCount($conversationId) + 1;
        Cache::put(self::pendingCacheKey($conversationId), $next, self::PENDING_TTL_SECONDS);

        return $next;
    }

    public static function decrementPending(int $conversationId): void
    {
        $key = self::pendingCacheKey($conversationId);
        $next = self::pendingCount($conversationId) - 1;

        if ($next <= 0) {
            Cache::forget($key);

            return;
        }

        Cache::put($key, $next, self::PENDING_TTL_SECONDS);
    }

    public static function dispatchNowAfterResponse(
        string $action,
        int $conversationId,
        int $targetId,
        ?int $replyToMessageId = null,
    ): void {
        self::incrementPending($conversationId);
        self::dispatchAfterResponse($action, $conversationId, $targetId, $replyToMessageId);
    }

    public function handle(InboxProductReplyService $productReplies): void
    {
        if (! Cache::add('inbox-picker-job:'.$this->dispatchKey, true, 60)) {
            return;
        }

        try {
            $conversation = ChannelConversation::query()->find($this->conversationId);
            if (! $conversation) {
                return;
            }

            $replyTo = $this->replyToMessageId !== null
                ? ChannelMessage::query()
                    ->where('channel_conversation_id', $conversation->id)
                    ->find($this->replyToMessageId)
                : null;

            if ($this->action === self::ACTION_CATEGORY_LINK) {
                $category = Category::query()
                    ->whereKey($this->targetId)
                    ->where('is_active', true)
                    ->first();

                if (! $category) {
                    return;
                }

                $productReplies->sendCategoryLink($conversation, $category, $replyTo);

                return;
            }

            $productQuery = Product::query()->whereKey($this->targetId);
            if ($this->action === self::ACTION_ALBUM) {
                $productQuery->with(['images' => fn ($q) => $q->orderBy('sort_order')]);
            }

            $product = $productQuery->first();
            if (! $product) {
                return;
            }

            match ($this->action) {
                self::ACTION_ALBUM => $productReplies->sendAlbum($conversation, $product, $replyTo),
                self::ACTION_LINK => $productReplies->sendLink($conversation, $product, $replyTo),
                self::ACTION_PRICE => $productReplies->sendPrice($conversation, $product, $replyTo),
                default => null,
            };
        } catch (Throwable $e) {
            Log::warning('SendInboxProductPickerReplyJob failed', [
                'action' => $this->action,
                'conversation_id' => $this->conversationId,
                'target_id' => $this->targetId,
                'error' => $e->getMessage(),
            ]);
        } finally {
            self::decrementPending($this->conversationId);
        }
    }
}
