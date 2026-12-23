<?php

use App\Services\Seo\GoogleSearchConsoleService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('facebook:refresh-page-token')
    ->daily()
    ->withoutOverlapping();

Schedule::command('messenger:sync-conversations')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('facebook.messenger.auto_sync_enabled', false));

Schedule::command('channels:purge-inbox')
    ->daily()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('channels.inbox.purge_schedule_enabled', true));

Schedule::command('db:backup')
    ->dailyAt((string) config('backup.schedule_time', '03:00'))
    ->withoutOverlapping()
    ->when(fn () => (bool) config('backup.enabled', false));

Schedule::command('social:cleanup-orphan-videos')
    ->daily()
    ->withoutOverlapping();

Schedule::command('inbox:poll-delivery-failures')
    ->everyFifteenMinutes()
    ->timezone('Asia/Dhaka')
    ->between('11:00', '23:00')
    ->withoutOverlapping();

Schedule::command('products:generate-seo --limit=5')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::call(function (): void {
    $gsc = app(GoogleSearchConsoleService::class);
    if ($gsc->isConfigured()) {
        $gsc->sync(28);
    }
})->dailyAt('04:15')->name('seo:sync-search-console')->withoutOverlapping();

Schedule::call(function (): void {
    if (config('cache.default') === 'database') {
        $table = (string) config('cache.stores.database.table', 'cache');
        DB::table($table)
            ->where('expiration', '<', time())
            ->delete();
    }
})->dailyAt('03:30')->name('cache:prune-expired-db')->withoutOverlapping();
