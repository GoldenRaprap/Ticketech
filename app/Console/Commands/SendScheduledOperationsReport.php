<?php

namespace App\Console\Commands;

use App\Mail\OperationsReportMail;
use App\Services\SystemOperationsHealth;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

#[Signature('operations:send-scheduled-report')]
#[Description('Send the configured Ticketech operations health report')]
class SendScheduledOperationsReport extends Command
{
    public function handle(SystemOperationsHealth $health): int
    {
        $settings = DB::table('system_settings')
            ->whereIn('setting', [
                'operations.report.enabled',
                'operations.report.frequency',
                'operations.report.recipient',
                'operations.report.last_sent',
            ])
            ->pluck('value', 'setting');

        if ($settings->get('operations.report.enabled', '0') !== '1') {
            return self::SUCCESS;
        }

        $recipient = trim((string) $settings->get('operations.report.recipient', ''));
        if ($recipient === '') {
            $this->warn('Scheduled operations report recipient is not configured.');

            return self::FAILURE;
        }

        $frequency = (string) $settings->get('operations.report.frequency', 'weekly');
        $lastSent = $settings->get('operations.report.last_sent');
        $due = $lastSent === null
            || now()->gte(CarbonImmutable::parse($lastSent)->add(
                $frequency === 'daily' ? 'day' : ($frequency === 'monthly' ? 'month' : 'week'),
            ));

        if (! $due) {
            return self::SUCCESS;
        }

        Mail::to($recipient)->send(new OperationsReportMail($health->snapshot()));

        DB::table('system_settings')->updateOrInsert(
            ['setting' => 'operations.report.last_sent'],
            ['value' => now()->toIso8601String(), 'created_at' => now(), 'updated_at' => now()],
        );

        $this->info("Operations report sent to {$recipient}.");

        return self::SUCCESS;
    }
}
