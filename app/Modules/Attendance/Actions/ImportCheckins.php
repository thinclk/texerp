<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Import;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Services\AttendanceAccess;
use App\Modules\Attendance\Services\CsvImportService;
use App\Modules\Attendance\Services\DeviceMappings;
use App\Modules\Attendance\Services\PunchIngestor;
use App\Modules\Core\Services\AuditLogger;
use Throwable;

/** CSV check-in upload: preview() writes nothing; execute() stores new events and reports what happened to each row. */
class ImportCheckins
{
    public function __construct(
        private readonly AttendanceAccess $access,
        private readonly CsvImportService $csv,
        private readonly PunchIngestor $ingestor,
        private readonly DeviceMappings $mappings,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{totals: array<string, int>, sample: list<array<string, mixed>>} */
    public function preview(User $actor, string $path, array $options): array
    {
        $this->access->ensureImport($actor);
        $options = $this->csv->validateOptions($options);
        $this->mappings->forget();

        $totals = ['total' => 0, 'new' => 0, 'duplicate' => 0, 'unmatched' => 0, 'invalid' => 0];
        $sample = $problems = [];
        $seen = [];
        foreach ($this->csv->batches($path, $options) as $batch) {
            foreach ($this->ingestor->classify($batch, $seen) as $c) {
                $this->count($totals, $c);
                $row = ['row' => $c['punch']->rowNumber, 'identifier' => $c['punch']->identifier, 'at' => $c['punch']->occurredAt?->format('Y-m-d H:i:s') ?? $c['punch']->originalTimestamp,
                    'type' => $c['punch']->type, 'result' => $c['duplicate'] ? 'duplicate' : $c['status'], 'reason' => $c['reason'], 'employee_id' => $c['employee_id']];
                if (count($sample) < 20) {
                    $sample[] = $row;
                } elseif ($row['result'] !== 'matched' && count($problems) < 20) {
                    $problems[] = $row;
                }
            }
        }

        return ['totals' => $totals, 'sample' => [...$sample, ...$problems]];
    }

    public function execute(User $actor, string $path, array $options, string $filename): Import
    {
        $this->access->ensureImport($actor);
        $options = $this->csv->validateOptions($options);
        $this->mappings->forget();
        (int) ini_get('max_execution_time') > 0 && @set_time_limit(300); // never impose a limit on CLI runs

        $import = Import::query()->create([
            'attendance_device_id' => $options['device_id'], 'filename' => mb_substr($filename, 0, 255), 'file_sha256' => hash_file('sha256', $path),
            'timezone' => $options['timezone'], 'options' => $options, 'created_by' => $actor->id,
        ]);

        $totals = ['total' => 0, 'new' => 0, 'duplicate' => 0, 'unmatched' => 0, 'invalid' => 0];
        $seen = [];
        try {
            foreach ($this->csv->batches($path, $options) as $batch) {
                $classified = $this->ingestor->classify($batch, $seen);
                foreach ($classified as $c) {
                    $this->count($totals, $c);
                }
                $this->ingestor->store($classified, 'csv', $import->id, $actor->id);
                $this->ingestor->flagUnknown($classified);
            }
            $status = 'completed';
        } catch (Throwable $e) {
            $status = 'failed'; // rows already stored stay; uploading the file again adds only the rest
            throw $e;
        } finally {
            $import->update([
                'total_rows' => $totals['total'], 'imported_rows' => Punch::query()->where('import_id', $import->id)->count(),
                'duplicate_rows' => $totals['duplicate'], 'unmatched_rows' => $totals['unmatched'], 'invalid_rows' => $totals['invalid'],
                'status' => $status ?? 'failed',
            ]);
            $this->audit->record('attendance.checkins.imported', $import, null, [
                'file' => $import->filename, 'status' => $import->status, 'rows' => $totals['total'], 'stored' => $import->imported_rows, 'duplicates' => $totals['duplicate'],
            ], $actor, $import->filename);
        }

        return $import;
    }

    private function count(array &$totals, array $c): void
    {
        $totals['total']++;
        if ($c['duplicate']) {
            $totals['duplicate']++;

            return;
        }
        $totals['new']++;
        $c['status'] !== 'matched' && $totals[$c['status']]++;
    }
}
