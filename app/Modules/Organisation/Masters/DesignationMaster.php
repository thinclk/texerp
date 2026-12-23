<?php

namespace App\Modules\Organisation\Masters;

use App\Models\User;
use App\Modules\Organisation\Actions\SaveDesignation;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class DesignationMaster extends Master
{
    public static function key(): string
    {
        return 'designations';
    }

    public static function model(): string
    {
        return Designation::class;
    }

    public static function permission(): string
    {
        return 'org.designations';
    }

    public static function title(): string
    {
        return 'Designations';
    }

    public static function noun(): string
    {
        return 'designation';
    }

    public static function saveAction(): string
    {
        return SaveDesignation::class;
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'Code', 'sort' => 'code'],
            'name' => ['label' => 'Name', 'sort' => 'name'],
            'description' => ['label' => 'Description'],
        ];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return Str::limit((string) $record->{$column}, 80) ?: '—';
    }

    /** Designations are company-wide and not limited by division or department scope. */
    public static function scoped(Builder $query, User $user): Builder
    {
        return $query;
    }

    public static function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Designation code', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Designation name', 'type' => 'text', 'required' => true],
            ['name' => 'description', 'label' => 'Description (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }
}
