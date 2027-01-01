<?php

namespace App\Modules\Organisation\Livewire;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Organisation\Actions\SetFinancialYearState;
use App\Modules\Organisation\Actions\SetMasterActive;
use App\Modules\Organisation\Masters\Master;
use App\Modules\Organisation\Masters\Masters;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Generic record page for any Organisation master: the same layout as a user record
 * (header with status and Save, inline editable fields, Record card, activity timeline).
 * "New" and "existing" are the same page; only the Save action differs.
 */
class MasterRecord extends Component
{
    use InteractsWithActions;

    #[Locked]
    public string $master = '';

    #[Locked]
    public ?int $recordId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $tab = 'details';

    public int $activityLimit = 10;

    public function mount(string $master, ?int $record = null): void
    {
        $this->master = $master;
        $definition = $this->definition();

        if ($record !== null) {
            $model = $this->record($record);
            $this->authorize('view', $model);
            $this->recordId = $model->id;
            $this->fill_form($model);
        } else {
            $this->authorize('create', $definition::model());
            $this->form = array_merge($this->blank(), $definition::defaults());
        }
    }

    /** @return class-string<Master> */
    private function definition(): string
    {
        return Masters::get($this->master);
    }

    private function record(?int $id = null): OrgModel
    {
        return $this->definition()::model()::query()->findOrFail($id ?? $this->recordId);
    }

    /** @return array<string, mixed> */
    private function blank(): array
    {
        $out = [];
        foreach ($this->definition()::fields() as $field) {
            $out[$field['name']] = $field['default'] ?? ($field['type'] === 'checkbox' ? false : '');
        }

        return $out;
    }

    private function fill_form(OrgModel $model): void
    {
        $this->form = [];
        foreach ($this->definition()::fields() as $field) {
            $value = $model->getAttribute($field['name']);
            $this->form[$field['name']] = match (true) {
                $field['type'] === 'checkbox' => (bool) $value,
                $field['type'] === 'date' => $value?->format('Y-m-d') ?? '',
                $field['type'] === 'time' => substr((string) $value, 0, 5),
                $field['type'] === 'select' => $value === null ? '' : (string) $value,
                default => (string) ($value ?? ''),
            };
        }
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['details', 'children'], true)) {
            $this->tab = 'details';
        }
    }

    public function showMoreActivity(): void
    {
        $this->activityLimit = min($this->activityLimit + 10, 100);
    }

    public function save(): void
    {
        $definition = $this->definition();
        $action = app($definition::saveAction());
        $existing = $this->recordId ? $this->record() : null;

        $this->resetErrorBag();
        try {
            $saved = $action->execute(auth()->user(), $this->form, $existing);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
            $this->warnInvalid($e->errors());

            return;
        } catch (DomainException|AuthorizationException $e) {
            $this->toast('error', $e->getMessage() ?: 'You are not allowed to do that.');

            return;
        }

        if ($existing === null) {
            session()->flash('success', Str::ucfirst($definition::noun()).' created.');
            $this->redirect($definition::route('show', $saved->id));

            return;
        }
        $this->fill_form($saved->refresh());
        $this->toast('success', Str::ucfirst($definition::noun()).' saved.');
    }

    public function setActive(bool $active, SetMasterActive $action): void
    {
        [$ok] = $this->attempt(fn () => $action->execute(auth()->user(), $this->record(), $active), $active ? 'Activated.' : 'Deactivated.');
        if ($ok) {
            $this->fill_form($this->record());
        }
    }

    public function yearAction(string $what, SetFinancialYearState $years): void
    {
        $record = $this->record();
        [$ok] = $this->attempt(fn () => match ($what) {
            'close' => $years->close(auth()->user(), $record),
            'reopen' => $years->reopen(auth()->user(), $record),
            'current' => $years->makeCurrent(auth()->user(), $record),
        }, 'Financial year updated.');
        if ($ok) {
            $this->fill_form($this->record());
        }
    }

    public function render(): View
    {
        $definition = $this->definition();
        $user = auth()->user();
        $record = $this->recordId ? $this->record() : null;

        $options = [];
        foreach ($definition::fields() as $field) {
            if ($field['type'] === 'select') {
                $options[$field['name']] = $definition::options($field['name'], $record);
            }
        }

        $activity = null;
        $hasMore = false;
        if ($record && $user->can('core.audit.view')) {
            $entries = AuditLog::query()->with('user:id,name,username')
                ->where('entity_type', class_basename($record))->where('entity_id', $record->id)
                ->latest('id')->limit($this->activityLimit + 1)->get();
            $hasMore = $entries->count() > $this->activityLimit;
            $activity = $entries->take($this->activityLimit);
        }

        $model = $definition::model();
        $previous = $record ? $definition::scoped($model::query(), $user)->where('id', '>', $record->id)->orderBy('id')->first(['id']) : null;
        $next = $record ? $definition::scoped($model::query(), $user)->where('id', '<', $record->id)->orderByDesc('id')->first(['id']) : null;

        $children = $record && $definition::hierarchical()
            ? $model::query()->where('parent_id', $record->id)->orderBy('code')->get()
            : collect();

        return view('modules.organisation.master-record', [
            'm' => $definition,
            'record' => $record,
            'options' => $options,
            'canUpdate' => $record ? $user->can('update', $record) : $user->can('create', $model),
            'canToggle' => $record && $definition::hasActiveFlag() && $user->can('deactivate', $record),
            'canClose' => $record && ! $definition::hasActiveFlag() && $user->can('close', $record),
            'activity' => $activity,
            'hasMoreActivity' => $hasMore,
            'previous' => $previous,
            'next' => $next,
            'children' => $children,
            'status' => $record ? $definition::status($record) : ['New', 'warning'],
            'title' => $record ? $record->label() : 'New '.Str::title($definition::noun()),
            'dateFields' => Arr::pluck(array_filter($definition::fields(), fn ($f) => $f['type'] === 'date'), 'name'),
        ])->title($definition::title());
    }
}
