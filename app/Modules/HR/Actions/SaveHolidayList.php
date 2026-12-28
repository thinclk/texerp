<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\HolidayList;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Validator;

class SaveHolidayList extends SaveHrMaster
{
    protected function model(): string
    {
        return HolidayList::class;
    }

    protected function table(): string
    {
        return 'hr_holiday_lists';
    }

    protected function ids(): array
    {
        return [];
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return parent::rules($existing, $company) + [
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ];
    }

    protected function check(Validator $v, array $data, ?OrgModel $existing, Company $company): void
    {
        if ($existing && $existing->holidays()->where(fn ($q) => $q->whereDate('date', '<', $data['starts_on'])->orWhereDate('date', '>', $data['ends_on']))->exists()) {
            $v->errors()->add('ends_on', 'Some holidays of this list would fall outside these dates.');
        }
    }
}
