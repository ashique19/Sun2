<?php

namespace App\Services\Sms;

use App\Contracts\Sms\SmsSender;
use App\Services\Admin\AdminAttentionService;

/**
 * Sends transactional SMS synchronously so OTP delivery does not depend on a queue worker.
 */
class SmsDispatchService
{
    public function __construct(private SmsSender $sms) {}

    public function sendTransactional(string $phone, string $message): void
    {
        try {
            $this->sms->send($phone, $message);
        } catch (\Throwable $e) {
            app(AdminAttentionService::class)->recordSystemAlert(
                fingerprint: 'sms_gateway_error:'.get_class($this->sms),
                title: 'SMS gateway error',
                description: mb_strimwidth($e->getMessage() ?: 'SMS provider failed to send message.', 0, 260, '…'),
                data: [
                    'source' => 'sms_gateway',
                    'provider' => class_basename($this->sms),
                    'phone' => $phone,
                    'exception' => $e::class,
                ],
            );

            throw $e;
        }
    }
}
