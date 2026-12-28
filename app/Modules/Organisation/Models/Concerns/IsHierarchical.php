<?php

namespace App\Modules\Organisation\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Adjacency-list hierarchy (parent_id) with cycle detection and ordered tree output. */
trait IsHierarchical
{
    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    /** @return list<int> ids of every record below this one */
    public function descendantIds(): array
    {
        $found = [];
        $frontier = [$this->getKey()];
        while ($frontier !== []) {
            $frontier = static::query()->whereIn('parent_id', $frontier)->pluck('id')->diff($found)->all();
            $found = array_merge($found, $frontier);
        }

        return array_map('intval', $found);
    }

    /** True if making $parentId the parent of this record would create a loop (or self-parenting). */
    public function wouldCreateCycle(?int $parentId): bool
    {
        if ($parentId === null) {
            return false;
        }

        return $parentId === (int) $this->getKey() || in_array($parentId, $this->descendantIds(), true);
    }

    /**
     * Depth-first ordering for tree views.
     *
     * @param  Collection<int, static>  $rows  every row to show (parents outside the set become roots)
     * @return list<array{row: static, depth: int}>
     */
    public static function asTree(Collection $rows): array
    {
        $ids = $rows->pluck('id')->all();
        $byParent = $rows->sortBy('code')->groupBy(fn ($r) => in_array($r->parent_id, $ids, true) ? $r->parent_id : 0);
        $out = [];
        $walk = function ($parent, int $depth) use (&$walk, $byParent, &$out) {
            foreach ($byParent[$parent] ?? [] as $row) {
                $out[] = ['row' => $row, 'depth' => $depth];
                $walk($row->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }
}
