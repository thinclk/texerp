<?php

namespace App\Modules\Organisation\Livewire;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Organisation\Actions\StoreCompanyLogo;
use App\Modules\Organisation\Actions\UpdateCompany;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Services\CompanySettings;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/** The company record page (one legal company for now). Same layout as every other record. */
#[Title('Company')]
class CompanyRecord extends Component
{
    use InteractsWithActions, WithFileUploads;

    /** @var array<string, mixed> */
    public array $form = [];

    public $logo = null;

    public int $activityLimit = 10;

    public bool $missing = false;

    public string $tab = 'details';

    public function mount(CompanySettings $settings): void
    {
        $company = $settings->current();
        if ($company === null) {
            $this->missing = true; // not seeded yet: show guidance instead of an error page

            return;
        }
        $this->authorize('view', $company);
        $this->fill_form($company);
    }

    private function company(): Company
    {
        return app(CompanySettings::class)->requireCurrent();
    }

    private function fill_form(Company $company): void
    {
        $this->form = [];
        foreach ([
            'name', 'code', 'registration_number', 'tax_references', 'address', 'phone', 'email', 'website', 'country',
            'currency_code', 'timezone', 'fy_start_month', 'fy_start_day',
        ] as $field) {
            $this->form[$field] = (string) ($company->{$field} ?? '');
        }
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['details', 'contact', 'finance'], true)) {
            $this->tab = 'details';
        }
    }

    /** The tab that holds a given field, so an error is never hidden on another tab. */
    private const TABS = [
        'contact' => ['address', 'phone', 'email', 'website', 'country'],
        'finance' => ['currency_code', 'timezone', 'fy_start_month', 'fy_start_day'],
    ];

    public function showMoreActivity(): void
    {
        $this->activityLimit = min($this->activityLimit + 10, 100);
    }

    public function save(UpdateCompany $action): void
    {
        $this->resetErrorBag();
        try {
            $company = $action->execute(auth()->user(), $this->company(), $this->form);
        } catch (ValidationException $e) {
            $first = array_key_first($e->errors());
            $this->tab = collect(self::TABS)->search(fn ($fields) => in_array($first, $fields, true)) ?: 'details';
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

        $this->fill_form($company->refresh());
        $this->toast('success', 'Company saved.');
    }

    public function updatedLogo(StoreCompanyLogo $action): void
    {
        try {
            $action->execute(auth()->user(), $this->company(), $this->logo);
            $this->toast('success', 'Logo updated.');
        } catch (ValidationException $e) {
            $this->addError('logo', $e->validator->errors()->first());
        } catch (AuthorizationException $e) {
            $this->toast('error', $e->getMessage() ?: 'You are not allowed to do that.');
        }
        $this->logo = null;
    }

    public function removeLogo(StoreCompanyLogo $action): void
    {
        $this->attempt(fn () => $action->remove(auth()->user(), $this->company()), 'Logo removed.');
    }

    public function render(): View
    {
        if ($this->missing) {
            return view('modules.organisation.company-missing');
        }

        $company = $this->company();
        $user = auth()->user();

        $entries = $user->can('core.audit.view')
            ? AuditLog::query()->with('user:id,name,username')->where('entity_type', 'Company')->where('entity_id', $company->id)->latest('id')->limit($this->activityLimit + 1)->get()
            : null;

        $months = [];
        foreach (range(1, 12) as $m) {
            $months[$m] = CarbonImmutable::create(2001, $m, 1)->format('F');
        }

        return view('modules.organisation.company', [
            'company' => $company,
            'canUpdate' => $user->can('update', $company),
            'timezones' => DateTimeZone::listIdentifiers(),
            'months' => $months,
            'activity' => $entries?->take($this->activityLimit),
            'hasMoreActivity' => $entries !== null && $entries->count() > $this->activityLimit,
        ]);
    }
}
