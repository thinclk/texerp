<?php

namespace App\Modules\Organisation\Livewire;

use App\Models\User;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Organisation\Actions\SetUserAccessScope;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\UserAccessScope;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The "Organisation Access" tab of a user record (embedded by the Core user page when this
 * module is installed). Thin: loads the current scope and calls SetUserAccessScope.
 */
class UserAccessPanel extends Component
{
    use InteractsWithActions;

    #[Locked]
    public int $userId;

    public string $divisionMode = UserAccessScope::ALL;

    /** @var array<int, string> */
    public array $divisionIds = [];

    public string $departmentMode = UserAccessScope::ALL;

    /** @var array<int, string> */
    public array $departmentIds = [];

    public function mount(int $userId, AccessScope $scope): void
    {
        $this->userId = $userId;
        $target = User::query()->findOrFail($userId);
        $this->authorize('manage', [UserAccessScope::class, $target]);
        $this->load($target);
    }

    private function target(): User
    {
        return User::query()->findOrFail($this->userId);
    }

    private function load(User $target): void
    {
        $row = UserAccessScope::query()->where('user_id', $target->id)->first();
        $this->divisionMode = $row?->division_mode ?? UserAccessScope::ALL;
        $this->departmentMode = $row?->department_mode ?? UserAccessScope::ALL;
        $this->divisionIds = \DB::table('user_divisions')->where('user_id', $target->id)->pluck('division_id')->map(fn ($i) => (string) $i)->all();
        $this->departmentIds = \DB::table('user_departments')->where('user_id', $target->id)->pluck('department_id')->map(fn ($i) => (string) $i)->all();
    }

    public function save(SetUserAccessScope $action): void
    {
        $this->resetErrorBag();
        try {
            [$ok] = $this->attempt(fn () => $action->execute(auth()->user(), $this->target(), [
                'division_mode' => $this->divisionMode,
                'division_ids' => $this->divisionIds,
                'department_mode' => $this->departmentMode,
                'department_ids' => $this->departmentIds,
            ]), 'Organisation access saved.');
        } catch (ValidationException $e) {
            $this->addError('scope', $e->validator->errors()->first());
            $this->warnInvalid($e->errors());

            return;
        }
        if ($ok) {
            $this->load($this->target());
        }
    }

    public function render(AccessScope $scope): View
    {
        $actor = auth()->user();
        $target = $this->target();

        // An administrator can only hand out what their own scope covers, so only offer that.
        $divisions = BusinessDivision::query()->active()->orderBy('name')->get()->filter(fn ($d) => $scope->allowsDivision($actor, $d->id) && ($scope->divisionIds($actor) === null || in_array($d->id, $scope->divisionIds($actor), true)));
        $departments = Department::asTree(Department::query()->active()->get()->filter(
            fn ($d) => $scope->departmentIds($actor) === null || in_array($d->id, $scope->departmentIds($actor), true),
        ));

        return view('modules.organisation.user-access-panel', [
            'target' => $target,
            'superAdmin' => $target->isSuperAdmin(),
            'divisions' => $divisions,
            'departments' => $departments,
            'actorDivisionsRestricted' => $scope->divisionIds($actor) !== null,
            'actorDepartmentsRestricted' => $scope->departmentIds($actor) !== null,
        ]);
    }
}
