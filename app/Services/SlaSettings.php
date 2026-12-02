<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class SlaSettings
{
    private const BUSINESS_HOURS_OPENING_SETTING = 'sla.business_hours.opening_time';

    private const BUSINESS_HOURS_CLOSING_SETTING = 'sla.business_hours.closing_time';

    private const HOLIDAYS_SETTING = 'sla.business_holidays';

    private const RESCUE_POLICY_SETTING = 'sla.rescue_policy';

    private const DEFAULT_BUSINESS_HOURS = [
        'opening_time' => '09:00',
        'closing_time' => '17:00',
    ];

    private const DEFAULT_RESCUE_POLICY = [
        'minimum_risk_score' => 60,
        'deadline_window_minutes' => 120,
        'staff_inactivity_minutes' => 60,
        'high_workload_ticket_count' => 5,
        'escalation_minutes' => 30,
    ];

    /**
     * @var array<string, array{
     *     priority: string,
     *     class: string,
     *     description: string,
     *     first_response: array{value: int, unit: string},
     *     resolution: array{value: int, unit: string}
     * }>
     */
    private const DEFAULT_TARGETS = [
        'urgent' => [
            'priority' => 'Urgent',
            'class' => 'admin-sla-card--urgent',
            'description' => 'Immediate attention',
            'first_response' => ['value' => 1, 'unit' => 'business_hour'],
            'resolution' => ['value' => 4, 'unit' => 'business_hour'],
        ],
        'high' => [
            'priority' => 'High',
            'class' => 'admin-sla-card--high',
            'description' => 'Expedited response',
            'first_response' => ['value' => 4, 'unit' => 'business_hour'],
            'resolution' => ['value' => 1, 'unit' => 'business_day'],
        ],
        'medium' => [
            'priority' => 'Normal',
            'class' => 'admin-sla-card--medium',
            'description' => 'Standard response',
            'first_response' => ['value' => 1, 'unit' => 'business_day'],
            'resolution' => ['value' => 3, 'unit' => 'business_day'],
        ],
        'low' => [
            'priority' => 'Low',
            'class' => 'admin-sla-card--low',
            'description' => 'General queue',
            'first_response' => ['value' => 2, 'unit' => 'business_day'],
            'resolution' => ['value' => 5, 'unit' => 'business_day'],
        ],
    ];

    /**
     * @return array<string, array{
     *     priority: string,
     *     class: string,
     *     description: string,
     *     first_response: array{value: int, unit: string},
     *     resolution: array{value: int, unit: string}
     * }>
     */
    public function targets(): array
    {
        $settingKeys = [];

        foreach (array_keys(self::DEFAULT_TARGETS) as $priority) {
            foreach (['first_response', 'resolution'] as $target) {
                foreach (['value', 'unit'] as $property) {
                    $settingKeys[] = "sla.{$priority}.{$target}.{$property}";
                }
            }
        }

        $storedSettings = DB::table('system_settings')
            ->whereIn('setting', $settingKeys)
            ->pluck('value', 'setting');
        $targets = self::DEFAULT_TARGETS;

        foreach ($targets as $priority => &$targetSettings) {
            foreach (['first_response', 'resolution'] as $target) {
                $valueKey = "sla.{$priority}.{$target}.value";
                $unitKey = "sla.{$priority}.{$target}.unit";

                if ($storedSettings->has($valueKey)) {
                    $targetSettings[$target]['value'] = (int) $storedSettings->get($valueKey);
                }

                if ($storedSettings->has($unitKey)) {
                    $targetSettings[$target]['unit'] = $storedSettings->get($unitKey);
                }
            }
        }

        return $targets;
    }

    /**
     * @return array{opening_time: string, closing_time: string, minutes_per_day: int}
     */
    public function businessHours(): array
    {
        $storedSettings = DB::table('system_settings')
            ->whereIn('setting', [
                self::BUSINESS_HOURS_OPENING_SETTING,
                self::BUSINESS_HOURS_CLOSING_SETTING,
            ])
            ->pluck('value', 'setting');
        $openingTime = $storedSettings->get(
            self::BUSINESS_HOURS_OPENING_SETTING,
            self::DEFAULT_BUSINESS_HOURS['opening_time'],
        );
        $closingTime = $storedSettings->get(
            self::BUSINESS_HOURS_CLOSING_SETTING,
            self::DEFAULT_BUSINESS_HOURS['closing_time'],
        );
        $minutesPerDay = $this->minutesAfterMidnight($closingTime)
            - $this->minutesAfterMidnight($openingTime);

        if ($minutesPerDay <= 0) {
            throw new UnexpectedValueException('Configured business closing time must be later than its opening time.');
        }

        return [
            'opening_time' => $openingTime,
            'closing_time' => $closingTime,
            'minutes_per_day' => $minutesPerDay,
        ];
    }

    /**
     * @param  array{opening_time: string, closing_time: string}  $businessHours
     */
    public function updateBusinessHours(array $businessHours): void
    {
        $minutesPerDay = $this->minutesAfterMidnight($businessHours['closing_time'])
            - $this->minutesAfterMidnight($businessHours['opening_time']);

        if ($minutesPerDay <= 0) {
            throw new UnexpectedValueException('Configured business closing time must be later than its opening time.');
        }

        DB::transaction(function () use ($businessHours): void {
            foreach ([
                self::BUSINESS_HOURS_OPENING_SETTING => $businessHours['opening_time'],
                self::BUSINESS_HOURS_CLOSING_SETTING => $businessHours['closing_time'],
            ] as $setting => $value) {
                DB::table('system_settings')->updateOrInsert(
                    ['setting' => $setting],
                    ['value' => $value, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        });
    }

    /**
     * @return list<string>
     */
    public function holidays(): array
    {
        $stored = DB::table('system_settings')
            ->where('setting', self::HOLIDAYS_SETTING)
            ->value('value');

        if (! is_string($stored) || trim($stored) === '') {
            return [];
        }

        $decoded = json_decode($stored, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(
            array_map(
                fn (mixed $date): ?string => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1
                    ? $date
                    : null,
                $decoded,
            ),
        ));
    }

    /**
     * @param  list<string>  $holidays
     */
    public function updateHolidays(array $holidays): void
    {
        $normalized = array_values(array_unique(array_filter(
            $holidays,
            fn (string $date): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1,
        )));
        sort($normalized);

        DB::table('system_settings')->updateOrInsert(
            ['setting' => self::HOLIDAYS_SETTING],
            ['value' => json_encode($normalized, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * @return array{
     *     minimum_risk_score: int,
     *     deadline_window_minutes: int,
     *     staff_inactivity_minutes: int,
     *     high_workload_ticket_count: int,
     *     escalation_minutes: int
     * }
     */
    public function rescuePolicy(): array
    {
        $stored = DB::table('system_settings')
            ->where('setting', self::RESCUE_POLICY_SETTING)
            ->value('value');
        $policy = self::DEFAULT_RESCUE_POLICY;

        if (is_string($stored) && trim($stored) !== '') {
            $decoded = json_decode($stored, true);

            if (is_array($decoded)) {
                foreach ($policy as $key => $default) {
                    if (isset($decoded[$key]) && is_numeric($decoded[$key])) {
                        $policy[$key] = (int) $decoded[$key];
                    }
                }
            }
        }

        return $policy;
    }

    /**
     * @param  array{
     *     minimum_risk_score: int,
     *     deadline_window_minutes: int,
     *     staff_inactivity_minutes: int,
     *     high_workload_ticket_count: int,
     *     escalation_minutes: int
     * }  $policy
     */
    public function updateRescuePolicy(array $policy): void
    {
        DB::table('system_settings')->updateOrInsert(
            ['setting' => self::RESCUE_POLICY_SETTING],
            ['value' => json_encode($policy, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * @param  array<string, array{
     *     first_response: array{value: int, unit: string},
     *     resolution: array{value: int, unit: string}
     * }>  $targets
     */
    public function update(array $targets): void
    {
        DB::transaction(function () use ($targets): void {
            foreach ($targets as $priority => $priorityTargets) {
                foreach (['first_response', 'resolution'] as $target) {
                    foreach ($priorityTargets[$target] as $property => $value) {
                        DB::table('system_settings')->updateOrInsert(
                            ['setting' => "sla.{$priority}.{$target}.{$property}"],
                            ['value' => (string) $value, 'created_at' => now(), 'updated_at' => now()],
                        );
                    }
                }
            }
        });
    }

    private function minutesAfterMidnight(string $time): int
    {
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time) !== 1) {
            throw new UnexpectedValueException('Configured business hours must use a valid 24-hour time.');
        }

        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return ($hours * 60) + $minutes;
    }
}
