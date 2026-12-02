<?php

namespace App\Console\Commands;

use App\Services\TicketRetentionPolicy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tickets:apply-retention-policy')]
#[Description('Soft-delete resolved tickets that exceed the configured retention period')]
class ApplyTicketRetentionPolicy extends Command
{
    public function handle(TicketRetentionPolicy $retentionPolicy): int
    {
        $removed = $retentionPolicy->apply();
        $this->info("Soft-deleted {$removed} ticket(s) under the retention policy.");

        return self::SUCCESS;
    }
}
