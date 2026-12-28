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

    /** @var list<class-string<Master>> masters contributed by other modules (HR, ...) */
    private static array $registered = [];

    /** Other modules register the masters their own pages should render with the generic list / record pages. */
    public static function register(string $class): void
    {
        if (! in_array($class, self::$registered, true)) {
            self::$registered[] = $class;
        }
    }

    /** @return array<string, class-string<Master>> key => class */
    public static function all(): array
    {
        $out = [];
        foreach ([...self::ALL, ...self::$registered] as $class) {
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
