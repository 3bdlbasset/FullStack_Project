<?php

namespace App\Console\Commands;

use App\Services\AttemptFinalizer;
use Illuminate\Console\Command;

class ExpireAttempts extends Command
{
    protected $signature = 'attempts:expire';

    protected $description = 'Finalize overdue quiz attempts';

    public function handle(AttemptFinalizer $finalizer): int
    {
        $count = $finalizer->expireOverdue();
        $this->info("Finalized {$count} overdue attempt(s).");

        return self::SUCCESS;
    }
}
