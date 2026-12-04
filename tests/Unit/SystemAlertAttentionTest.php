<?php

namespace Tests\Unit;

use App\Contracts\Sms\SmsSender;
use App\Models\AdminAttentionItem;
use App\Services\Admin\AdminAttentionService;
use App\Services\Sms\SmsDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class SystemAlertAttentionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function deduplicates_repeated_system_alerts_by_fingerprint(): void
    {
        $service = app(AdminAttentionService::class);

        $first = $service->recordSystemAlert('site_error:abc', 'Site error: RuntimeException', 'Boom 1');
        $second = $service->recordSystemAlert('site_error:abc', 'Site error: RuntimeException', 'Boom 2');

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AdminAttentionItem::query()->count());
        $this->assertSame(2, $second->data['occurrences']);
        $this->assertSame('Boom 2', $second->description);
    }

    #[Test]
    public function sms_dispatch_records_system_alert_when_provider_throws(): void
    {
        $sender = Mockery::mock(SmsSender::class);
        $sender->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Insufficient SMS balance'));

        $dispatcher = new SmsDispatchService($sender);

        try {
            $dispatcher->sendTransactional('01700000000', 'OTP 1234');
            $this->fail('Expected RuntimeException to be rethrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Insufficient SMS balance', $e->getMessage());
        }

        $alert = AdminAttentionItem::query()
            ->unresolved()
            ->byIssueType(AdminAttentionItem::ISSUE_TYPE_SYSTEM_ALERT)
            ->first();

        $this->assertNotNull($alert);
        $this->assertSame('SMS gateway error', $alert->title);
        $this->assertStringContainsString('Insufficient SMS balance', $alert->description);
        $this->assertSame('sms_gateway', $alert->data['source']);
    }
}
