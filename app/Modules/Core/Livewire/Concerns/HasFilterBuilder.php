<?php

namespace App\Modules\Core\Livewire\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * "Filter" button next to the search box: the user picks a FIELD, a CONDITION (is / is not, on / before / after,
 * contains / equals) and a VALUE, adds it, and sees it as a removable chip. Any number of conditions combine with AND.
 *
 * The component only declares filterFields(); everything coming from the browser (the URL included) is re-validated
 * against that list on every request, so an unknown field, condition or value is ignored. Field lists must already be
 * limited to what the viewer may filter on (the query itself stays scoped by the component, as before).
 *
 * filterFields(): name => [label, type (select|date|text), options? (select), column? , apply? (select: fn(Builder, string $value) the "is" condition; text/date: fn(Builder, string $value, string $op) for non-column fields)]
 */
trait HasFilterBuilder
{
    /** @var list<array{field: string, op: string, value: string}> */
    #[Url(as: 'f')]
    public array $filters = [];

    public string $draftField = '';

    public string $draftOp = '';

    public string $draftValue = '';

    /** @return array<string, array<string, mixed>> */
    abstract protected function filterFields(): array;

    private const FILTER_OPS = [
        'select' => ['is' => 'is', 'not' => 'is not'],
        'date' => ['on' => 'on', 'before' => 'before', 'after' => 'after'],
        'text' => ['contains' => 'contains', 'equals' => 'equals'],
    ];

    public function updatedDraftField(): void
    {
        $type = $this->filterFields()[$this->draftField]['type'] ?? null;
        $this->draftOp = $type ? (string) array_key_first(self::FILTER_OPS[$type]) : '';
        $this->draftValue = '';
        $this->resetErrorBag('draftValue');
    }

    public function addFilter(): void
    {
        $fields = $this->filterFields();
        $field = $fields[$this->draftField] ?? null;
        $value = trim($this->draftValue);
        if (! $field || ! array_key_exists($this->draftOp, self::FILTER_OPS[$field['type']])) {
            return;
        }
        $valid = match ($field['type']) {
            'select' => $value !== '' && array_key_exists($value, $field['options'] ?? []),
            'date' => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false,
            default => $value !== '' && mb_strlen($value) <= 100,
        };
        if (! $valid) {
            $this->addError('draftValue', 'Choose a value for this filter.');

            return;
        }
        $this->filters[] = ['field' => $this->draftField, 'op' => $this->draftOp, 'value' => $value];
        $this->reset('draftField', 'draftOp', 'draftValue');
        $this->resetErrorBag('draftValue');
        $this->afterFilterChange();
    }

    public function removeFilter(int $index): void
    {
        unset($this->filters[$index]);
        $this->filters = array_values($this->filters);
        $this->afterFilterChange();
    }

    public function updatedFilters(): void
    {
        $this->afterFilterChange();
    }

    private function afterFilterChange(): void
    {
        method_exists($this, 'resetPage') && $this->resetPage();
        method_exists($this, 'clearSelection') && $this->clearSelection();
    }

    /** Only conditions that still match a declared field, condition and value. @return list<array{field: string, op: string, value: string, def: array<string, mixed>}> */
    protected function activeFilters(): array
    {
        $fields = $this->filterFields();
        $out = [];
        foreach ($this->filters as $f) {
            $def = is_array($f) ? ($fields[$f['field'] ?? ''] ?? null) : null;
            if (! $def) {
                continue;
            }
            $op = (string) ($f['op'] ?? '');
            $value = is_scalar($f['value'] ?? null) ? trim((string) $f['value']) : '';
            if (! array_key_exists($op, self::FILTER_OPS[$def['type']]) || $value === '' || ($def['type'] === 'select' && ! array_key_exists($value, $def['options'] ?? []))) {
                continue;
            }
            $out[] = ['field' => $f['field'], 'op' => $op, 'value' => $value, 'def' => $def];
        }

        return $out;
    }

    protected function applyFilterBuilder(Builder $query): Builder
    {
        foreach ($this->activeFilters() as ['op' => $op, 'value' => $value, 'def' => $def]) {
            $column = $def['column'] ?? null;
            $query->where(function (Builder $q) use ($op, $value, $def, $column) {
                if ($def['type'] !== 'select' && isset($def['apply']) && $def['apply'] instanceof Closure) {
                    $def['apply']($q, $value, $op);

                    return;
                }
                match ($def['type']) {
                    'date' => $q->whereDate($column, ['on' => '=', 'before' => '<', 'after' => '>'][$op], $value),
                    'text' => $op === 'equals' ? $q->where($column, $value) : $q->where($column, 'like', '%'.addcslashes($value, '%_\\').'%'),
                    default => $this->applySelect($q, $def, $column, $op, $value),
                };
            });
        }

        return $query;
    }

    private function applySelect(Builder $q, array $def, ?string $column, string $op, string $value): void
    {
        $is = isset($def['apply']) && $def['apply'] instanceof Closure
            ? fn (Builder $w) => $def['apply']($w, $value)
            : fn (Builder $w) => $w->where($column, $value);

        if ($op === 'is') {
            $is($q);

            return;
        }
        $q->whereNot($is);
        if ($column !== null && ! isset($def['apply'])) {
            $q->orWhereNull($column); // "is not X" includes rows with no value
        }
    }

    /** Data for the filter button and chips. @return array<string, mixed> */
    public function filterBuilderData(): array
    {
        $fields = $this->filterFields();
        $draft = $fields[$this->draftField] ?? null;
        $chips = [];
        foreach ($this->filters as $i => $f) {
            $def = is_array($f) ? ($fields[$f['field'] ?? ''] ?? null) : null;
            if (! $def || ! isset(self::FILTER_OPS[$def['type']][$f['op'] ?? ''])) {
                continue;
            }
            $value = (string) ($f['value'] ?? '');
            $chips[] = [
                'index' => $i, 'label' => $def['label'], 'op' => self::FILTER_OPS[$def['type']][$f['op']],
                'value' => $def['type'] === 'select' ? ($def['options'][$value] ?? $value) : ($def['type'] === 'date' ? date('j M Y', (int) strtotime($value)) : $value),
            ];
        }

        return [
            'fields' => array_map(fn ($d) => $d['label'], $fields),
            'draftType' => $draft['type'] ?? null,
            'ops' => $draft ? self::FILTER_OPS[$draft['type']] : [],
            'options' => $draft['options'] ?? [],
            'chips' => $chips,
        ];
    }
}
