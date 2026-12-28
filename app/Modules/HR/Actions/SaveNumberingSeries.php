<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Models\NumberingSeries;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\NumberingService;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Configures prefix, width and next number of a series. Numbers already used are skipped automatically, so lowering the counter is safe. */
class SaveNumberingSeries
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettings $companies,
        private readonly NumberingService $numbering,
        private readonly EmployeeAccess $access,
    ) {}

    public function execute(User $actor, SeriesKey $key, array $input): NumberingSeries
    {
        $this->access->ensure($actor, 'hr.numbering.update');
        $v = Validator::make(array_map(fn ($x) => is_string($x) ? trim($x) : $x, $input), [
            'prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9._\-\/]*$/'],
            'digits' => ['required', 'integer', 'between:1,12'],
            'next_number' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ])->validate();

        return DB::transaction(function () use ($actor, $key, $v) {
            $series = NumberingSeries::query()->lockForUpdate()->findOrFail($this->numbering->series($this->companies->requireCurrent(), $key)->id);
            $before = $series->only(['prefix', 'digits', 'next_number']);
            $series->fill(['prefix' => $v['prefix'] ?? '', 'digits' => $v['digits'], 'next_number' => $v['next_number']])->save();
            [$old, $new] = $this->audit->diff($before, $series->only(['prefix', 'digits', 'next_number']));
            if ($new !== []) {
                $this->audit->record('hr.numbering.updated', $series, $old, $new, $actor, $key->label());
            }

            return $series;
        });
    }
}
