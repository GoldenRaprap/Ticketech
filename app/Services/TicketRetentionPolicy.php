<?php

namespace App\Services;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TicketRetentionPolicy
{
    public const ENABLED_SETTING = 'ticket.retention.enabled';

    public const DAYS_SETTING = 'ticket.retention.days';

    public const LAST_RUN_SETTING = 'ticket.retention.last_run';

    public const LAST_REMOVED_SETTING = 'ticket.retention.last_removed';

    public const DEFAULT_DAYS = 365;

    public function isEnabled(): bool
    {
        return $this->setting(self::ENABLED_SETTING, '0') === '1';
    }

    public function days(): int
    {
        $days = (int) $this->setting(self::DAYS_SETTING, (string) self::DEFAULT_DAYS);

        return max(30, min(3650, $days));
    }

    public function cutoff(): Carbon
    {
        return now()->subDays($this->days());
    }

    public function eligibleQuery(): Builder
    {
        $cutoff = $this->cutoff();

        return Ticket::query()
            ->whereIn('status', ['Resolved', 'Closed'])
            ->where(function (Builder $query) use ($cutoff): void {
                $query
                    ->where('resolved_at', '<=', $cutoff)
                    ->orWhere(function (Builder $fallbackQuery) use ($cutoff): void {
                        $fallbackQuery
                            ->whereNull('resolved_at')
                            ->where('updated_at', '<=', $cutoff);
                    });
            });
    }

    public function eligibleCount(): int
    {
        return $this->eligibleQuery()->count();
    }

    public function apply(): int
    {
        if (! $this->isEnabled()) {
            $this->recordRun(0);

            return 0;
        }

        $removed = 0;

        $this->eligibleQuery()
            ->chunkById(100, function ($tickets) use (&$removed): void {
                foreach ($tickets as $ticket) {
                    $ticket->delete();
                    $removed++;
                }
            });

        $this->recordRun($removed);

        return $removed;
    }

    public function lastRun(): ?string
    {
        return $this->setting(self::LAST_RUN_SETTING);
    }

    public function lastRemoved(): int
    {
        return (int) $this->setting(self::LAST_REMOVED_SETTING, '0');
    }

    private function setting(string $key, ?string $default = null): ?string
    {
        return DB::table('system_settings')->where('setting', $key)->value('value') ?? $default;
    }

    private function recordRun(int $removed): void
    {
        $settings = [
            self::LAST_RUN_SETTING => now()->toIso8601String(),
            self::LAST_REMOVED_SETTING => (string) $removed,
        ];

        DB::transaction(function () use ($settings): void {
            foreach ($settings as $setting => $value) {
                DB::table('system_settings')->updateOrInsert(
                    ['setting' => $setting],
                    ['value' => $value, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        });
    }
}
