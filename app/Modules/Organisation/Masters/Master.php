<?php

namespace App\Modules\Organisation\Masters;

use App\Models\User;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\OrgModel;
use App\Modules\Organisation\Services\AccessScope;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Database\Eloquent\Builder;

/**
 * UI description of one Organisation master (columns, filters, form fields). It holds NO business
 * rules: those live in the Save* / SetMasterActive Actions. The generic MasterIndex and
 * MasterRecord Livewire components render any Master, so a new master needs one small class here
 * plus its model, policy and Save action.
 */
abstract class Master
{
    /** URL segment and registry key, e.g. "departments". */
    abstract public static function key(): string;

    /** @return class-string<OrgModel> */
    abstract public static function model(): string;

    /** Permission prefix, e.g. "org.departments". */
    abstract public static function permission(): string;

    abstract public static function title(): string;

    abstract public static function noun(): string;

    /** @return class-string the Save action */
    abstract public static function saveAction(): string;

    /** @return array<string, array{label: string, sort?: string}> */
    abstract public static function columns(): array;

    /** Text shown in a list cell. */
    abstract public static function cell(OrgModel $record, string $column): string;

    /**
     * type: text | textarea | select | checkbox | date
     *
     * @return list<array{name: string, label: string, type: string, required?: bool, hint?: ?string, wide?: bool}>
     */
    abstract public static function fields(): array;

    /** Livewire component shown under a saved record (child rows such as breaks or holidays). */
    public static function panel(): ?string
    {
        return null;
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['code', 'name'];
    }

    /** @return list<string> eager-loaded relations */
    public static function with(): array
    {
        return [];
    }

    public static function hierarchical(): bool
    {
        return false;
    }

    /** Masters without an active flag (financial years) override this. */
    public static function hasActiveFlag(): bool
    {
        return true;
    }

    /** @return array{0: string, 1: string} [label, badge variant] */
    public static function status(OrgModel $record): array
    {
        return $record->is_active ? ['Active', 'success'] : ['Inactive', 'neutral'];
    }

    /** @return array<string, array{label: string, options: array<string, string>, column: string}> */
    public static function filters(): array
    {
        return [];
    }

    /** Default values of a new record's form. @return array<string, mixed> */
    public static function defaults(): array
    {
        return [];
    }

    /** Values for select fields. @return array<string, string> value => label */
    public static function options(string $field, ?OrgModel $record = null): array
    {
        return [];
    }

    /** Route-name prefix of the generic pages: "org" => org.<key>.index. */
    public static function routePrefix(): string
    {
        return 'org';
    }

    public static function route(string $action, mixed ...$params): string
    {
        return route(static::routePrefix().'.'.static::key().'.'.$action, $params);
    }

    /** @return array{0: string, 1: string} [label, workspace key] used in breadcrumbs */
    public static function workspace(): array
    {
        return ['Administration', 'administration'];
    }

    public static function permissionFor(string $ability): string
    {
        return static::permission().'.'.$ability;
    }

    /** Apply the viewer's access scope to a list query. */
    public static function scoped(Builder $query, User $user): Builder
    {
        return app(AccessScope::class)->restrictMaster($query, $user);
    }

    public static function companyId(): ?int
    {
        return app(CompanySettings::class)->current()?->id;
    }

    /** Pick lists only offer what the signed-in user may see. */
    protected static function inScope(Builder $query): Builder
    {
        $user = auth()->user();

        return $user ? app(AccessScope::class)->restrictMaster($query, $user) : $query;
    }

    /** @return array<string, string> the active business divisions, for pick lists */
    protected static function divisionOptions(): array
    {
        return static::inScope(BusinessDivision::query()->active())->orderBy('name')->pluck('name', 'id')->all();
    }
}
