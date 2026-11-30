<?php

namespace Tests\Unit;

use App\Livewire\Admin\Concerns\ManagesInboxComposer;
use PHPUnit\Framework\TestCase;

class ManagesInboxComposerTest extends TestCase
{
    private function createHarness(): object
    {
        return new class
        {
            use ManagesInboxComposer;

            public ?int $selectedConversationId = null;

            public ?string $error = null;

            public ?string $statusMessage = null;

            public bool $suppressComposerImageEditAutoOpen = false;

            public function closeComposerImageEdit(): void {}
        };
    }

    public function test_composer_initial_state(): void
    {
        $harness = $this->createHarness();

        $this->assertSame('', $harness->replyText);
        $this->assertNull($harness->replyToMessageId);
        $this->assertSame([], $harness->replyImages);
        $this->assertFalse($harness->outboundSending);
        $this->assertFalse($harness->outboundFailed);
    }

    public function test_reset_composer_clears_reply_state(): void
    {
        $harness = $this->createHarness();
        $harness->replyText = 'Hello customer';
        $harness->replyToMessageId = 42;

        $ref = new \ReflectionMethod($harness, 'resetComposer');
        $ref->invoke($harness);

        $this->assertSame('', $harness->replyText);
        $this->assertNull($harness->replyToMessageId);
        $this->assertSame([], $harness->replyImages);
    }

    public function test_is_sending_in_open_thread(): void
    {
        $harness = $this->createHarness();
        $harness->selectedConversationId = 10;
        $harness->pendingOutboundConversationId = 10;
        $harness->outboundSending = true;

        $this->assertTrue($harness->isSendingInOpenThread());

        $harness->selectedConversationId = 20;
        $this->assertFalse($harness->isSendingInOpenThread());
    }
}
