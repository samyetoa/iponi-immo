<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

class PruneNotificationsCommand extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Delete in-app notifications (the bell) that are more than one month old, read or not';

    public function handle(): int
    {
        $deleted = DatabaseNotification::query()->where('created_at', '<', now()->subMonth())->delete();

        $this->info("{$deleted} notification(s) older than one month deleted.");

        return self::SUCCESS;
    }
}
