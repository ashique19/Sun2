<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminInbox;
use App\Models\ChannelConversation;
use App\Models\ChannelMessage;
use App\Models\User;
use App\Services\Admin\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InboxVoiceTranscriptTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_admin_can_transcribe_bangla_voice_note_and_cache_it_on_message(): void
    {
        $admin = $this->adminUser();

        $conversation = ChannelConversation::query()->create([
            'channel' => 'messenger',
            'external_user_id' => 'user-voice-1',
            'customer_name' => 'Sumaiya',
        ]);

        $audioMessage = ChannelMessage::query()->create([
            'channel_conversation_id' => $conversation->id,
            'direction' => ChannelMessage::DIRECTION_INBOUND,
            'media_url' => 'https://cdn.fbsbx.com/v/t59.3654-21/voice-sample.mp4',
            'media_mime' => 'audio/mp4',
            'sent_at' => now(),
        ]);

        Http::fake([
            'https://cdn.fbsbx.com/*' => Http::response('fake-audio-bytes', 200, ['Content-Type' => 'audio/mp4']),
        ]);

        $mockGemini = Mockery::mock(GeminiClient::class);
        $mockGemini->shouldReceive('isConfigured')->andReturn(true);
        $mockGemini->shouldReceive('generateJsonFromParts')
            ->once()
            ->andReturn(['transcript' => 'এই পিতলের নূপুরটার দাম কত?']);

        $this->app->instance(GeminiClient::class, $mockGemini);

        Livewire::actingAs($admin)
            ->test(AdminInbox::class)
            ->set('selectedConversationId', $conversation->id)
            ->call('transcribeVoiceMessage', $audioMessage->id)
            ->assertSet('error', null)
            ->assertSee('এই পিতলের নূপুরটার দাম কত?');

        $fresh = $audioMessage->fresh();
        $this->assertSame('এই পিতলের নূপুরটার দাম কত?', $fresh->raw_payload['voice_transcript'] ?? null);

        // Second call uses cached transcript without calling Gemini again (mock expects once()).
        Livewire::actingAs($admin)
            ->test(AdminInbox::class)
            ->set('selectedConversationId', $conversation->id)
            ->call('transcribeVoiceMessage', $audioMessage->id)
            ->assertSee('এই পিতলের নূপুরটার দাম কত?');
    }
}
