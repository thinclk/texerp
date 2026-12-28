<?php

namespace App\Modules\Organisation\Masters;

use App\Models\User;
use App\Modules\Organisation\Actions\SaveFinancialYear;
use App\Modules\Organisation\Models\FinancialYear;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Database\Eloquent\Builder;

class FinancialYearMaster extends Master
{
    public static function key(): string
    {
        return 'financial-years';
    }

    public static function model(): string
    {
        return FinancialYear::class;
    }

    public static function permission(): string
    {
        return 'org.financial-years';
    }

    public static function title(): string
    {
        return 'Financial Years';
    }

    public static function noun(): string
    {
        return 'financial year';
    }

    public static function saveAction(): string
    {
        return SaveFinancialYear::class;
    }

    public static function hasActiveFlag(): bool
    {
        return false;
    }

    public static function searchColumns(): array
    {
        return ['name'];
    }

    public static function columns(): array
    {
        return [
            'name' => ['label' => 'Name', 'sort' => 'name'],
            'start_date' => ['label' => 'Starts', 'sort' => 'start_date'],
            'end_date' => ['label' => 'Ends', 'sort' => 'end_date'],
        ];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return $column === 'name' ? $record->name : $record->{$column}->format('j M Y');
    }

    public static function status(OrgModel $record): array
    {
        return match (true) {
            $record->is_closed => ['Closed', 'neutral'],
            $record->is_current => ['Current', 'brand'],
            default => ['Open', 'success'],
        };
    }

    public static function filters(): array
    {
        return ['state' => ['label' => 'Open and closed', 'options' => ['0' => 'Open', '1' => 'Closed'], 'column' => 'is_closed']];
    }

    /** Financial years are company-wide and not limited by division or department scope. */
    public static function scoped(Builder $query, User $user): Builder
    {
        return $query;
    }

    public static function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Financial year name', 'type' => 'text', 'required' => true, 'hint' => 'e.g. 2026/2027'],
            ['name' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'required' => true, 'hint' => 'Must match the company\'s financial-year start (1 April).'],
            ['name' => 'end_date', 'label' => 'End date', 'type' => 'date', 'required' => true, 'hint' => 'Exactly one year after the start (31 March).'],
            ['name' => 'is_current', 'label' => 'This is the current financial year', 'type' => 'checkbox', 'wide' => true],
        ];
    }
}
