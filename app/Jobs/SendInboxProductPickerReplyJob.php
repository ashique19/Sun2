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
use Illuminate\Support\Str;

class SendInboxProductPickerReplyJob implements ShouldQueue
{
    use Queueable;

    public const ACTION_ALBUM = 'album';

    public const ACTION_LINK = 'link';

    public const ACTION_PRICE = 'price';

    public const ACTION_CATEGORY_LINK = 'category_link';

    public string $dispatchKey;

    public function __construct(
        public string $action,
        public int $conversationId,
        public int $targetId,
        public ?int $replyToMessageId = null,
    ) {
        $this->dispatchKey = (string) Str::uuid();
    }

    public function handle(InboxProductReplyService $productReplies): void
    {
        if (! Cache::add('inbox-picker-job:'.$this->dispatchKey, true, 60)) {
            return;
        }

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
    }
}
