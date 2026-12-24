<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Models\AuditLog;
use App\Modules\HR\Actions\SaveBanking;
use App\Modules\HR\Livewire\Employees\BankingPanel;
use App\Modules\HR\Models\EmployeeBanking;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class BankingTest extends HrTestCase
{
    private function details(array $over = []): array
    {
        return $over + ['payment_method' => 'bank_transfer', 'bank_name' => 'People\'s Bank', 'bank_branch' => 'Kandy', 'account_holder_name' => 'N Perera',
            'account_number' => '123456789012', 'iban' => 'GB82WEST12345698765432', 'etf_reference' => 'ETF-998877', 'tax_id' => 'TIN-5551212'];
    }

    public function test_secret_values_are_encrypted_at_rest(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveBanking::class)->execute($admin, $e, $this->details());

        $raw = (array) \DB::table('hr_employee_banking')->first();
        foreach (['123456789012', 'GB82WEST', 'ETF-998877', 'TIN-5551212'] as $plain) {
            $this->assertStringNotContainsString($plain, json_encode($raw));
        }
        $this->assertSame('123456789012', EmployeeBanking::first()->account_number); // decrypts for the application
        $this->assertSame('People\'s Bank', $raw['bank_name']);
    }

    public function test_a_blank_secret_keeps_the_stored_value_and_clear_erases_it(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveBanking::class)->execute($admin, $e, $this->details());
        app(SaveBanking::class)->execute($admin, $e, ['bank_name' => 'Commercial Bank', 'account_number' => '', 'iban' => '']);
        $b = EmployeeBanking::first();
        $this->assertSame('Commercial Bank', $b->bank_name);
        $this->assertSame('123456789012', $b->account_number);

        app(SaveBanking::class)->execute($admin, $e, ['clear' => ['iban']]);
        $this->assertNull(EmployeeBanking::first()->iban);
    }

    public function test_input_is_validated(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $this->expectException(ValidationException::class);
        app(SaveBanking::class)->execute($admin, $e, $this->details(['iban' => 'not an iban', 'payment_method' => 'bitcoin']));
    }

    public function test_the_audit_log_records_only_which_fields_changed(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveBanking::class)->execute($admin, $e, $this->details());
        $json = json_encode(AuditLog::where('event', 'hr.banking.updated')->get()->toArray());
        foreach (['123456789012', 'GB82WEST', 'ETF-998877', 'TIN-5551212', 'People'] as $plain) {
            $this->assertStringNotContainsString($plain, $json);
        }
        $this->assertStringContainsString('account_number', $json);
    }

    public function test_banking_needs_permission_and_scope_to_change(): void
    {
        $e = $this->makeEmployee();
        try {
            app(SaveBanking::class)->execute($this->hrUser('hr.banking.update'), $e, $this->details());
            $this->fail('allowed without permission');
        } catch (AuthorizationException) {
        }
        $this->expectException(AuthorizationException::class);
        app(SaveBanking::class)->execute($this->restrictToDivisions($this->hrUser(), 'GARMENT'), $e, $this->details());
    }

    public function test_values_are_masked_in_the_view_and_never_reach_the_browser_state(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveBanking::class)->execute($admin, $e, $this->details());
        $this->actingAs($admin);

        $component = Livewire::test(BankingPanel::class, ['employeeId' => $e->id]);
        $component->assertSee('••••••••9012')->assertDontSee('123456789012')->assertDontSee('GB82WEST12345698765432');
        $component->call('edit');
        $this->assertSame('', $component->get('form.account_number'));
        $this->assertSame('', $component->get('form.iban'));
        $this->assertStringNotContainsString('123456789012', json_encode($component->get('form')));
    }

    public function test_users_without_banking_permission_cannot_open_the_panel_or_see_values_anywhere(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveBanking::class)->execute($admin, $e, $this->details());

        $limited = $this->hrUser('hr.banking.view', 'hr.epf.view');
        $this->actingAs($limited);
        $this->get(route('hr.employees.show', $e))->assertOk()->assertDontSee('9012')->assertDontSee('Banking');
        Livewire::test(BankingPanel::class, ['employeeId' => $e->id])->assertForbidden();
    }

    public function test_the_model_does_not_serialise_secrets(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveBanking::class)->execute($admin, $e, $this->details());
        $json = EmployeeBanking::first()->toJson();
        $this->assertStringNotContainsString('123456789012', $json);
        $this->assertStringNotContainsString('account_number', $json);
    }
}
