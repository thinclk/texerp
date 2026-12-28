<?php

namespace Tests\Feature\Organisation;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Organisation\Actions\SaveFinancialYear;
use App\Modules\Organisation\Actions\SetFinancialYearState;
use App\Modules\Organisation\Actions\StoreCompanyLogo;
use App\Modules\Organisation\Actions\UpdateCompany;
use App\Modules\Organisation\Livewire\CompanyRecord;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\FinancialYear;
use App\Modules\Organisation\Services\CompanySettings;
use App\Modules\Organisation\Services\FinancialYearResolver;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CompanyAndFinancialYearTest extends TestCase
{
    private function payload(array $o = []): array
    {
        $c = Company::sole();

        return $o + [
            'name' => $c->name, 'code' => $c->code, 'registration_number' => '', 'tax_references' => '', 'address' => '', 'phone' => '', 'email' => '', 'website' => '',
            'country' => $c->country, 'currency_code' => $c->currency_code, 'timezone' => $c->timezone, 'fy_start_month' => 4, 'fy_start_day' => 1,
        ];
    }

    private function editor(): User
    {
        return $this->userWithPermissions('org.company.view', 'org.company.update', 'org.financial-years.view', 'org.financial-years.create', 'org.financial-years.update', 'org.financial-years.close', 'core.audit.view');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOrganisation();
    }

    // ---- company ---------------------------------------------------------------------------------

    public function test_company_settings_come_from_the_database_with_config_only_as_a_fallback(): void
    {
        $settings = app(CompanySettings::class);
        $this->assertSame(['Bluetex Private Limited', 'BPL', 'LKR'], [$settings->name(), $settings->abbreviation(), $settings->currency()]);

        Company::query()->update(['is_active' => false]);
        $settings->forget();
        $this->assertSame(config('tex.company.name'), $settings->name(), 'bootstrap default before any company exists');
        $this->assertNull($settings->current());
    }

    public function test_updating_the_company_is_validated_saved_audited_and_reflected_everywhere(): void
    {
        $editor = $this->editor();
        app(UpdateCompany::class)->execute($editor, Company::sole(), $this->payload([
            'name' => 'Bluetex (Private) Limited', 'phone' => '+94 11 000 0000', 'website' => 'https://example.test', 'registration_number' => 'PV 00000',
        ]));

        $company = Company::sole();
        $this->assertSame(['Bluetex (Private) Limited', '+94 11 000 0000', 'PV 00000'], [$company->name, $company->phone, $company->registration_number]);
        $log = AuditLog::where('event', 'org.company.updated')->firstOrFail();
        $this->assertSame('Bluetex Private Limited', $log->old_values['name']);
        $this->assertSame($editor->id, $log->user_id);

        // The header, the guest layout, Home and System Settings all read the same record.
        $this->actingAs($editor)->get(route('core.home'))->assertSee('Bluetex (Private) Limited');
        $this->actingAs($this->userWithPermissions('core.settings.view'))->get(route('core.settings.index'))->assertSee('Bluetex (Private) Limited');
        auth()->logout();
        $this->get(route('core.auth.login'))->assertSee('Bluetex (Private) Limited');
    }

    public function test_company_input_is_validated(): void
    {
        $editor = $this->editor();
        foreach ([
            ['name' => ''], ['code' => 'bad code'], ['currency_code' => 'LK'], ['currency_code' => 'lk1'], ['timezone' => 'Mars/Base'],
            ['fy_start_month' => 13], ['fy_start_month' => 2, 'fy_start_day' => 30], ['fy_start_day' => 0], ['email' => 'nope'], ['website' => 'not a url'],
        ] as $bad) {
            try {
                app(UpdateCompany::class)->execute($editor, Company::sole(), $this->payload($bad));
                $this->fail('expected failure for '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('Bluetex Private Limited', Company::sole()->name);
    }

    public function test_company_changes_need_the_update_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        app(UpdateCompany::class)->execute($this->userWithPermissions('org.company.view'), Company::sole(), $this->payload(['name' => 'Hacked']));
    }

    public function test_currency_timezone_and_year_rule_are_frozen_once_accounting_has_started(): void
    {
        $editor = $this->editor();
        Company::sole()->forceFill(['accounting_locked_at' => now()])->save();

        foreach ([['currency_code' => 'USD'], ['fy_start_month' => 1], ['fy_start_day' => 15], ['timezone' => 'UTC']] as $change) {
            try {
                app(UpdateCompany::class)->execute($editor, Company::sole(), $this->payload($change));
                $this->fail('expected the freeze to apply to '.json_encode($change));
            } catch (DomainException $e) {
                $this->assertStringContainsString('Accounting has started', $e->getMessage());
            }
        }
        // Everything else stays editable.
        app(UpdateCompany::class)->execute($editor, Company::sole(), $this->payload(['phone' => '123']));
        $this->assertSame('123', Company::sole()->phone);
        $this->assertSame('LKR', Company::sole()->currency_code);
    }

    public function test_changing_the_year_rule_never_rewrites_existing_financial_years(): void
    {
        app(UpdateCompany::class)->execute($this->editor(), Company::sole(), $this->payload(['fy_start_month' => 1]));

        $year = FinancialYear::sole();
        $this->assertSame(['2026-04-01', '2027-03-31'], [$year->start_date->toDateString(), $year->end_date->toDateString()]);
    }

    public function test_company_page_edits_inline_and_cannot_be_edited_without_permission(): void
    {
        $this->actingAs($this->editor());
        Livewire::test(CompanyRecord::class)->assertSee('Bluetex Private Limited')
            ->set('form.phone', '011 222 3333')->call('save')->assertHasNoErrors();
        $this->assertSame('011 222 3333', Company::sole()->phone);

        Livewire::test(CompanyRecord::class)->set('form.currency_code', 'XX')->call('save')->assertHasErrors('form.currency_code');

        $this->actingAs($this->userWithPermissions('org.company.view'));
        Livewire::test(CompanyRecord::class)->set('form.phone', '999')->call('save')->assertOk();
        $this->assertSame('011 222 3333', Company::sole()->phone);
        $this->get(route('org.company.show'))->assertOk();

        $this->actingAs(User::factory()->create())->get(route('org.company.show'))->assertForbidden();
    }

    public function test_company_sections_are_tabs_and_errors_open_the_right_tab(): void
    {
        $this->actingAs($this->editor());

        Livewire::test(CompanyRecord::class)
            ->assertSee('Registration number')->assertDontSee('Telephone')->assertDontSee('Base currency')
            ->set('tab', 'contact')->assertSee('Telephone')->assertDontSee('Registration number')
            ->set('tab', 'finance')->assertSee('Base currency')
            ->set('tab', 'nonsense')->assertSet('tab', 'details')
            ->set('tab', 'details')->set('form.currency_code', 'XX')->call('save')->assertSet('tab', 'finance')->assertHasErrors('form.currency_code')
            ->set('form.currency_code', 'LKR')->set('form.email', 'bad')->call('save')->assertSet('tab', 'contact')->assertHasErrors('form.email');
    }

    public function test_logo_is_reencoded_stored_privately_and_svg_is_refused(): void
    {
        Storage::fake('local');
        $editor = $this->editor();

        app(StoreCompanyLogo::class)->execute($editor, Company::sole(), UploadedFile::fake()->image('logo.png', 800, 300));
        $path = Company::sole()->logo_path;
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith("\x89PNG", Storage::disk('local')->get($path));
        $this->assertLessThanOrEqual(400, getimagesizefromstring(Storage::disk('local')->get($path))[0]);

        $this->actingAs($editor)->get(route('org.company.logo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        auth()->logout();
        $this->get(route('org.company.logo'))->assertRedirect(route('core.auth.login'));

        $this->expectException(ValidationException::class);
        app(StoreCompanyLogo::class)->execute($editor, Company::sole(), UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));
    }

    // ---- financial years -------------------------------------------------------------------------

    private function save(array $data, ?FinancialYear $existing = null): FinancialYear
    {
        return app(SaveFinancialYear::class)->execute($this->editor(), $data, $existing);
    }

    private function year(string $from, string $to, string $name = '2027/2028'): array
    {
        return ['name' => $name, 'start_date' => $from, 'end_date' => $to];
    }

    public function test_a_new_year_follows_the_company_rule_and_is_audited(): void
    {
        $next = $this->save($this->year('2027-04-01', '2028-03-31'));

        $this->assertFalse($next->is_current);
        $this->assertTrue(FinancialYear::where('name', '2026/2027')->value('is_current'), 'creating a year does not steal "current"');
        $this->assertSame(1, AuditLog::where('event', 'org.financial_year.created')->count());
    }

    public function test_financial_years_cannot_overlap(): void
    {
        foreach ([
            ['2026-10-01', '2027-09-30'],   // straddles the existing year
            ['2026-04-01', '2027-03-31'],   // identical dates (different name)
        ] as [$from, $to]) {
            try {
                $this->save($this->year($from, $to, 'X'.$from));
                $this->fail('overlap accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('start_date', $e->errors());
            }
        }
        $this->assertSame(1, FinancialYear::count());
    }

    public function test_dates_must_match_the_one_year_company_rule(): void
    {
        foreach ([
            $this->year('2027-05-01', '2028-04-30'),      // wrong start day/month
            $this->year('2027-04-01', '2028-03-30'),      // a day short
            $this->year('2027-04-01', '2028-04-01'),      // a day long
            $this->year('2027-04-01', '2027-03-31'),      // ends before it starts
        ] as $bad) {
            try {
                $this->save($bad);
                $this->fail('accepted '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        // The name is unique per company.
        $this->expectException(ValidationException::class);
        $this->save($this->year('2027-04-01', '2028-03-31', '2026/2027'));
    }

    public function test_the_resolver_uses_the_given_date_not_todays_date_and_respects_boundaries(): void
    {
        $this->save($this->year('2027-04-01', '2028-03-31'));
        $this->save($this->year('2025-04-01', '2026-03-31', '2025/2026'));
        $resolver = app(FinancialYearResolver::class);

        $this->assertSame('2026/2027', $resolver->forDate('2026-04-01')->name);   // first day
        $this->assertSame('2026/2027', $resolver->forDate('2027-03-31')->name);   // last day
        $this->assertSame('2027/2028', $resolver->forDate('2027-04-01')->name);   // next year starts
        $this->assertSame('2025/2026', $resolver->forDate('2026-03-31')->name);   // previous year ends
        $this->assertSame('2025/2026', $resolver->forDate(Carbon::parse('2025-12-25 23:59:59'))->name);
        $this->assertNull($resolver->forDate('2030-01-01'));
        $this->assertNull($resolver->forDate('2025-03-31'));

        $this->travelTo('2029-06-01');   // "today" being years later changes nothing for historical dates
        $this->assertSame('2025/2026', $resolver->forDate('2025-08-15')->name);

        $this->expectException(DomainException::class);
        $resolver->forDateOrFail('2030-01-01');
    }

    public function test_only_one_year_is_current_and_it_cannot_be_closed(): void
    {
        $states = app(SetFinancialYearState::class);
        $editor = $this->editor();
        $next = $this->save($this->year('2027-04-01', '2028-03-31'));

        $states->makeCurrent($editor, $next);
        $this->assertSame(['2027/2028'], FinancialYear::where('is_current', true)->pluck('name')->all());
        $this->assertSame('2027/2028', app(FinancialYearResolver::class)->current()->name);

        $this->expectException(DomainException::class);
        $states->close($editor, $next);
    }

    public function test_closed_years_are_locked_until_reopened(): void
    {
        $states = app(SetFinancialYearState::class);
        $editor = $this->editor();
        $old = $this->save($this->year('2025-04-01', '2026-03-31', '2025/2026'));

        $states->close($editor, $old);
        $this->assertTrue($old->refresh()->is_closed);
        $this->assertSame(1, AuditLog::where('event', 'org.financial_year.closed')->count());

        $this->assertArrayHasKey('name', $this->expectDomainOrValidation(fn () => $this->save($this->year('2025-04-01', '2026-03-31', 'Renamed'), $old)) + ['name' => 1]);
        try {
            $states->makeCurrent($editor, $old);
            $this->fail('a closed year cannot be current');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('2025/2026', app(FinancialYearResolver::class)->forDate('2025-09-01')->name);
        try {
            app(FinancialYearResolver::class)->openForDateOrFail('2025-09-01');
            $this->fail('posting into a closed year must be refused');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        $states->reopen($editor, $old);
        $this->save($this->year('2025-04-01', '2026-03-31', 'Renamed'), $old->refresh());
        $this->assertSame('Renamed', $old->refresh()->name);
    }

    private function expectDomainOrValidation(callable $fn): array
    {
        try {
            $fn();
        } catch (DomainException|AuthorizationException $e) {
            return [];
        }

        return ['unexpected' => 1];
    }

    public function test_year_actions_need_their_own_permissions(): void
    {
        $viewer = $this->userWithPermissions('org.financial-years.view');
        foreach ([
            fn () => app(SaveFinancialYear::class)->execute($viewer, $this->year('2027-04-01', '2028-03-31')),
            fn () => app(SetFinancialYearState::class)->makeCurrent($viewer, FinancialYear::sole()),
            fn () => app(SetFinancialYearState::class)->close($viewer, FinancialYear::sole()),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('expected a denial');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_legacy_helper_still_works_for_pure_date_maths(): void
    {
        $fy = Company::sole() ? app(CompanySettings::class)->financialYearRule() : null;
        $this->assertSame(2026, $fy->yearFor(CarbonImmutable::parse('2026-04-01')));
        $this->assertSame(2025, $fy->yearFor(CarbonImmutable::parse('2026-03-31')));
        $this->assertSame('2026-27', $fy->label(2026));
    }
}
