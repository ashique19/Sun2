<?php

namespace App\Console\Commands;

use App\Services\Channels\DeliveryFailureFollowUpService;
use Illuminate\Console\Command;

class PollDeliveryFailureFollowUps extends Command
{
    protected $signature = 'inbox:poll-delivery-failures';

    protected $description = 'Poll courier tracking for dispatched orders and send Messenger delivery-failure notifications (8am-8pm BD time).';

    public function handle(DeliveryFailureFollowUpService $service): int
    {
        $stats = $service->pollDispatchedOrders();

        $this->info("Checked: {$stats['checked']}, Sent: {$stats['sent']}, Skipped: {$stats['skipped']}");

        return self::SUCCESS;
    }
}
