<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'group',
        'type',
        'label',
        'description',
    ];

    /**
     * Canonical DPM-USTP-ICT-001 settings and classification defaults.
     *
     * @return array<string, array{key: string, value: string, group: string, type: string, label: string, description: string}>
     */
    public static function defaults(): array
    {
        return [
            'dpm.doc_code' => [
                'key' => 'dpm.doc_code',
                'value' => 'FM-USTP-ICT-001',
                'group' => 'dpm',
                'type' => 'string',
                'label' => 'Document Code No.',
                'description' => 'Official ICT Job Request Form code printed on FM-USTP-ICT-001.',
            ],
            'dpm.revision_no' => [
                'key' => 'dpm.revision_no',
                'value' => '00',
                'group' => 'dpm',
                'type' => 'string',
                'label' => 'Revision No.',
                'description' => 'Revision number printed in the document control header.',
            ],
            'dpm.effective_date' => [
                'key' => 'dpm.effective_date',
                'value' => '03.17.25',
                'group' => 'dpm',
                'type' => 'string',
                'label' => 'Effective Date',
                'description' => 'Effective date printed in the document control header.',
            ],
            'sla.response_hours' => [
                'key' => 'sla.response_hours',
                'value' => '24',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'Initial Response SLA (Working Hours)',
                'description' => 'Maximum working hours before an approved request must receive an initial response.',
            ],
            'sla.work_start_hour' => [
                'key' => 'sla.work_start_hour',
                'value' => '8',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'Workday Start Hour (24h)',
                'description' => 'Hour of day (0-23) when official ICT working hours begin.',
            ],
            'sla.work_end_hour' => [
                'key' => 'sla.work_end_hour',
                'value' => '17',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'Workday End Hour (24h)',
                'description' => 'Hour of day (1-24) when official ICT working hours end.',
            ],
            'sla.working_days' => [
                'key' => 'sla.working_days',
                'value' => '[1,2,3,4,5]',
                'group' => 'sla',
                'type' => 'json',
                'label' => 'Working Days (ISO 1=Mon..7=Sun)',
                'description' => 'ISO weekday numbers included in working-hour SLA calculations.',
            ],
            'sla.resolution_hours_urgent' => [
                'key' => 'sla.resolution_hours_urgent',
                'value' => '24',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'Urgent Resolution Target (Hours)',
                'description' => 'Target resolution window in hours for Urgent job orders.',
            ],
            'sla.resolution_hours_high' => [
                'key' => 'sla.resolution_hours_high',
                'value' => '48',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'High Resolution Target (Hours)',
                'description' => 'Target resolution window in hours for High priority job orders.',
            ],
            'sla.resolution_hours_medium' => [
                'key' => 'sla.resolution_hours_medium',
                'value' => '72',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'Medium Resolution Target (Hours)',
                'description' => 'Target resolution window in hours for Medium priority job orders.',
            ],
            'sla.resolution_hours_low' => [
                'key' => 'sla.resolution_hours_low',
                'value' => '120',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'Low Resolution Target (Hours)',
                'description' => 'Target resolution window in hours for Low priority job orders.',
            ],
            'sla.replacement_threshold_days' => [
                'key' => 'sla.replacement_threshold_days',
                'value' => '5',
                'group' => 'sla',
                'type' => 'integer',
                'label' => 'Temporary Replacement Threshold (Days)',
                'description' => 'Number of days out of service before flagging equipment for temporary replacement.',
            ],
            'priority.high_virus_keywords' => [
                'key' => 'priority.high_virus_keywords',
                'value' => 'virus, malware, ransomware, trojan, infected, infection',
                'group' => 'priority',
                'type' => 'string',
                'label' => 'High Priority: Virus / Security Keywords',
                'description' => 'Comma-separated keywords that automatically classify a request as High priority.',
            ],
            'priority.high_non_operational_keywords' => [
                'key' => 'priority.high_non_operational_keywords',
                'value' => "not working, dead, broken, won't turn on, will not turn on, no power, black screen, blue screen",
                'group' => 'priority',
                'type' => 'string',
                'label' => 'High Priority: Non-Operational Keywords',
                'description' => 'Comma-separated keywords indicating completely inoperable hardware.',
            ],
            'priority.medium_intermittent_keywords' => [
                'key' => 'priority.medium_intermittent_keywords',
                'value' => 'intermittent, sometimes, occasional, slow, freezing, lagging',
                'group' => 'priority',
                'type' => 'string',
                'label' => 'Medium Priority: Intermittent Issue Keywords',
                'description' => 'Comma-separated keywords indicating degraded or intermittent performance.',
            ],
            'priority.low_routine_keywords' => [
                'key' => 'priority.low_routine_keywords',
                'value' => 'password reset, new account, email setup, access request, signature, license, inquiry, orientation, assistance, profile update',
                'group' => 'priority',
                'type' => 'string',
                'label' => 'Low Priority: Routine / Minor Inquiry Keywords',
                'description' => 'Comma-separated keywords for routine single-user requests or minor inquiries.',
            ],
        ];
    }

    /**
     * Read all stored setting values merged with defaults.
     *
     * @return array<string, string|null>
     */
    public static function allValues(): array
    {
        $defaults = [];
        foreach (self::defaults() as $key => $item) {
            $defaults[$key] = $item['value'];
        }

        try {
            if (! Schema::hasTable('system_settings')) {
                return $defaults;
            }

            $stored = static::query()->pluck('value', 'key')->all();

            return array_merge($defaults, $stored);
        } catch (Throwable) {
            return $defaults;
        }
    }

    public static function getString(string $key, ?string $default = null): string
    {
        $values = self::allValues();
        $value = $values[$key] ?? $default ?? '';

        return trim((string) $value);
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $values = self::allValues();
        $raw = $values[$key] ?? null;

        return is_numeric($raw) ? (int) $raw : $default;
    }

    /**
     * @param  list<int>  $default
     * @return list<int>
     */
    public static function getIntList(string $key, array $default = []): array
    {
        $values = self::allValues();
        $raw = $values[$key] ?? null;

        if (! is_string($raw) || trim($raw) === '') {
            return $default;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $default;
        }

        $ints = array_values(array_unique(array_filter(
            array_map(fn ($item) => is_numeric($item) ? (int) $item : null, $decoded),
            fn (?int $day) => $day !== null && $day >= 1 && $day <= 7,
        )));

        sort($ints);

        return $ints !== [] ? $ints : $default;
    }

    /**
     * Parse a comma- or newline-delimited keyword list into lowercase tokens.
     *
     * @return list<string>
     */
    public static function getKeywords(string $key): array
    {
        $raw = self::getString($key);

        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];

        return array_values(array_unique(array_filter(
            array_map(fn (string $item) => strtolower(trim($item)), $parts),
            fn (string $item) => $item !== '',
        )));
    }

    public static function setValue(string $key, mixed $value): void
    {
        $definition = self::defaults()[$key] ?? null;

        static::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value,
                'group' => $definition['group'] ?? 'general',
                'type' => $definition['type'] ?? 'string',
                'label' => $definition['label'] ?? $key,
                'description' => $definition['description'] ?? null,
            ],
        );
    }

    /**
     * @return array{doc_code: string, revision_no: string, effective_date: string}
     */
    public static function dpmFormMetadata(): array
    {
        return [
            'doc_code' => self::getString('dpm.doc_code', 'FM-USTP-ICT-001'),
            'revision_no' => self::getString('dpm.revision_no', '00'),
            'effective_date' => self::getString('dpm.effective_date', '03.17.25'),
        ];
    }

    /**
     * @return array{
     *   response_hours: int,
     *   work_start_hour: int,
     *   work_end_hour: int,
     *   working_days: list<int>,
     *   resolution_hours: array{urgent: int, high: int, medium: int, low: int},
     *   replacement_threshold_days: int
     * }
     */
    public static function slaReference(): array
    {
        return [
            'response_hours' => max(1, self::getInt('sla.response_hours', 24)),
            'work_start_hour' => self::getInt('sla.work_start_hour', 8),
            'work_end_hour' => self::getInt('sla.work_end_hour', 17),
            'working_days' => self::getIntList('sla.working_days', [1, 2, 3, 4, 5]),
            'resolution_hours' => [
                'urgent' => max(1, self::getInt('sla.resolution_hours_urgent', 24)),
                'high' => max(1, self::getInt('sla.resolution_hours_high', 48)),
                'medium' => max(1, self::getInt('sla.resolution_hours_medium', 72)),
                'low' => max(1, self::getInt('sla.resolution_hours_low', 120)),
            ],
            'replacement_threshold_days' => max(1, self::getInt('sla.replacement_threshold_days', 5)),
        ];
    }
}
