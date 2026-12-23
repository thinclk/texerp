<?php

namespace App\Modules\Organisation\Masters;

/** Registry of the masters the generic list/record pages can render. */
final class Masters
{
    /** @var list<class-string<Master>> */
    private const ALL = [
        LocationMaster::class, DivisionMaster::class, SectionMaster::class, DepartmentMaster::class,
        DesignationMaster::class, CostCentreMaster::class, FinancialYearMaster::class,
    ];

    /** @return array<string, class-string<Master>> key => class */
    public static function all(): array
    {
        $out = [];
        foreach (self::ALL as $class) {
            $out[$class::key()] = $class;
        }

        return $out;
    }

    /** @return class-string<Master> */
    public static function get(string $key): string
    {
        return self::all()[$key] ?? abort(404);
    }
}
