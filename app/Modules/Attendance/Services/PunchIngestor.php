<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Support\RawPunch;

/**
 * The single way events from a file or device become stored check-ins: match, classify, de-duplicate, insert.
 * Existing rows are never updated here. Callers authorise.
 */
class PunchIngestor
{
    public function __construct(private readonly DeviceMappings $mappings) {}

    /**
     * Classifies a batch without writing. $seen carries fingerprints across batches of the same source.
     *
     * @param  list<RawPunch>  $punches
     * @param  array<string, true>  $seen
     * @return list<array{punch: RawPunch, status: string, duplicate: bool, employee_id: ?int, reason: ?string, fingerprint: string}>
     */
    public function classify(array $punches, array &$seen): array
    {
        $prints = array_map(fn (RawPunch $p) => $p->fingerprint(), $punches);
        $stored = array_flip(Punch::query()->whereIn('fingerprint', $prints)->pluck('fingerprint')->all());

        $out = [];
        foreach ($punches as $i => $p) {
            $print = $prints[$i];
            $duplicate = isset($stored[$print]) || isset($seen[$print]);
            $seen[$print] = true;

            $employee = null;
            if ($p->error !== null) {
                [$status, $reason] = ['invalid', $p->error];
            } else {
                $employee = $this->mappings->employeeFor($p->identifier, $p->deviceId, $p->occurredAt->toDateString());
                [$status, $reason] = $employee ? ['matched', null] : ['unmatched', 'No unambiguous employee mapping for this identifier.'];
            }
            $out[] = ['punch' => $p, 'status' => $status, 'duplicate' => $duplicate, 'employee_id' => $employee, 'reason' => $reason, 'fingerprint' => $print];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $classified  output of classify()
     * @return int rows actually inserted (the unique fingerprint protects against concurrent imports)
     */
    public function store(array $classified, string $sourceType, ?int $importId, ?int $userId): int
    {
        $now = now();
        $rows = [];
        foreach ($classified as $c) {
            if ($c['duplicate']) {
                continue;
            }
            /** @var RawPunch $p */
            $p = $c['punch'];
            $rows[] = [
                'source_type' => $sourceType, 'attendance_device_id' => $p->deviceId, 'external_event_id' => $p->eventId,
                'external_identifier' => $p->identifier, 'employee_id' => $c['employee_id'], 'original_timestamp' => mb_substr($p->originalTimestamp, 0, 100),
                'original_punch_type' => $p->originalType === null ? null : mb_substr($p->originalType, 0, 40),
                'occurred_at' => $p->occurredAt?->format('Y-m-d H:i:s'), 'timezone' => $p->timezone, 'punch_type' => $p->type,
                'import_id' => $importId, 'row_number' => $p->rowNumber, 'received_at' => $now, 'status' => $c['status'],
                'status_reason' => $c['reason'], 'fingerprint' => $c['fingerprint'], 'created_by' => $userId,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        return $rows === [] ? 0 : Punch::query()->insertOrIgnore($rows);
    }

    /** One open "unknown employee" exception per source, identifier and date. */
    public function flagUnknown(array $classified): void
    {
        foreach ($classified as $c) {
            if ($c['duplicate'] || $c['status'] !== 'unmatched') {
                continue;
            }
            /** @var RawPunch $p */
            $p = $c['punch'];
            $date = $p->occurredAt->toDateString();
            AttendanceException::query()->firstOrCreate(['dedupe_key' => self::unknownKey($p->deviceId, $p->identifier, $date)], [
                'date' => $date, 'type' => 'unknown_employee', 'severity' => 'critical', 'status' => 'open', 'signature' => $c['fingerprint'],
                'message' => 'Check-ins received for an identifier that is not mapped to any employee: '.$p->identifier,
            ]);
        }
    }

    public static function unknownKey(?int $deviceId, ?string $identifier, string $date): string
    {
        return 'unknown|'.($deviceId ?? 0).'|'.$identifier.'|'.$date;
    }
}
