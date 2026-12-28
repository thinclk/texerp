<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Services\AttendanceReports;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** CSV of a report, limited to the actor's scope, with spreadsheet formulas neutralised. */
class ExportAttendanceReport
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access, private readonly AttendanceReports $reports) {}

    /** @return string CSV content */
    public function execute(User $actor, string $type, array $filters): string
    {
        $this->access->ensure($actor, 'attendance.reports.export');
        Validator::make(['type' => $type] + $filters, [
            'type' => [Rule::in(array_keys(AttendanceReports::TYPES))],
            'from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from'],
        ])->validate();
        $report = $this->reports->build($actor, $type, $filters);

        $out = fopen('php://temp', 'r+');
        foreach ([$report['headers'], ...$report['rows']] as $row) {
            fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && ! is_numeric($v) && $v !== '-' ? "'".$v : $v, $row), ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        $this->audit->record('attendance.report.exported', null, null, ['report' => $type, 'from' => $filters['from'], 'to' => $filters['to'], 'rows' => count($report['rows'])], $actor, AttendanceReports::TYPES[$type]);

        return $csv;
    }
}
