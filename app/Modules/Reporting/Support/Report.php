<?php

namespace App\Modules\Reporting\Support;

use App\Models\User;
use Closure;

/** One report. The owning module supplies the query (`build`); Reporting supplies discovery, filters, paging and export. */
final readonly class Report
{
    /**
     * @param  list<string>  $permissions  ALL are needed to see the report
     * @param  list<string>  $filters  of: dates, division, department, employee, status, search
     * @param  Closure(User, array<string, mixed>): array{headers: list<string>, rows: list<list<mixed>>, totals?: array<string, mixed>, legend?: ?string}  $build
     *                                                                                                                                                              must apply the viewer's access scope
     * @param  array<string, string>  $statuses  options of the status filter
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $category,
        public string $section,
        public string $module,
        public array $permissions,
        public string $exportPermission,
        public Closure $build,
        public array $filters = ['dates', 'division', 'department', 'search'],
        public array $statuses = [],
        public string $description = '',
        public int $maxDays = 92,
        public int $order = 100,
    ) {}

    public function route(): string
    {
        return 'reports.'.$this->key;
    }

    public function allows(User $user): bool
    {
        foreach ($this->permissions as $permission) {
            if (! $user->can($permission)) {
                return false;
            }
        }

        return true;
    }
}
