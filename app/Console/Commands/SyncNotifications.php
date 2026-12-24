<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SyncNotifications extends Command
{
    protected $signature = 'notifications:sync';

    protected $description = 'Membuat peringatan PO & operasional, lalu membersihkan notifikasi lama';

    public function handle(NotificationService $notifications): int
    {
        $notifications->syncWarnings();
        AppNotification::where('created_at', '<', now()->subDays(60))->whereNotNull('read_at')->delete();
        $this->info('Notifikasi diperbarui.');

        return self::SUCCESS;
    }
}
