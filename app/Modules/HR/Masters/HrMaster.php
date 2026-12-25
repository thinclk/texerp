<?php

namespace App\Modules\HR\Masters;

use App\Models\User;
use App\Modules\Organisation\Masters\Master;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** UI description shared by the simple HR masters (rendered by the generic MasterIndex / MasterRecord pages). */
abstract class HrMaster extends Master
{
    public static function routePrefix(): string
    {
        return 'hr';
    }

    public static function workspace(): array
    {
        return ['HR Configuration', 'hr-config'];
    }

    public static function permission(): string
    {
        return 'hr.masters';
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'description' => ['label' => 'Description']];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return Str::limit((string) $record->{$column}, 80) ?: '—';
    }

    /** HR masters are company-wide configuration, not limited by division scope. */
    public static function scoped(Builder $query, User $user): Builder
    {
        return $query;
    }

    public static function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true],
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
            ['name' => 'description', 'label' => 'Description (optional)', 'type' => 'textarea', 'wide' => true],
        ];
    }
}
