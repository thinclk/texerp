<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Reporting\Support\ReportRegistry;
use Illuminate\Auth\Access\AuthorizationException;

/** CSV of a report as the actor sees it, with spreadsheet formulas neutralised. */
class ExportReport
{
    public function __construct(private readonly ReportRegistry $reports, private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $filters */
    public function execute(User $actor, string $key, array $filters): string
    {
        $report = $this->reports->get($key);
        if (! $report || ! $report->allows($actor) || ! $actor->can($report->exportPermission)) {
            throw new AuthorizationException('You are not allowed to export this report.');
        }
        $data = ($report->build)($actor, $filters);
        $out = fopen('php://temp', 'r+');
        foreach ([$data['headers'], ...$data['rows']] as $row) {
            fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && ! is_numeric($v) && $v !== '-' ? "'".$v : $v, $row), ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        $this->audit->record('report.exported', null, null, ['report' => $key, 'from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null, 'rows' => count($data['rows'])], $actor, $report->name);

        return $csv;
    }
}
