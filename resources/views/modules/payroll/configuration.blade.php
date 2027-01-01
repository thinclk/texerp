<div>
    <x-ui.page-header title="Payroll Configuration" subtitle="Leave a rule empty until the company has decided it; payroll then stops where it matters instead of guessing." :breadcrumbs="$breadcrumbs" />
    <div class="grid gap-4 lg:grid-cols-2 *:min-w-0">
        <x-ui.card>
            <h2 class="mb-3 font-semibold">Calculation rules</h2>
            <div class="space-y-3">
                @foreach ($fields as $name => [$label, $hint, $options])
                    <x-form.field :label="$label" :name="'settings.'.$name" :hint="$hint ?: null">
                        @if ($options)
                            <x-form.select :name="'settings.'.$name" wire:model="settings.{{ $name }}" :disabled="! $canUpdate"><option value="">Not decided</option>@foreach ($options as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select>
                        @else
                            <x-form.input :name="'settings.'.$name" type="number" step="0.01" wire:model="settings.{{ $name }}" :disabled="! $canUpdate" />
                        @endif
                    </x-form.field>
                @endforeach
                @if ($canUpdate)<x-ui.button variant="primary" wire:click="saveSettings">Save</x-ui.button>@endif
            </div>
        </x-ui.card>
        <x-ui.card :padding="false">
            <div class="flex items-center justify-between border-b border-line p-3"><h2 class="font-semibold">Statutory contributions and tax</h2>@if ($canUpdate)<x-ui.button size="sm" icon="plus" wire:click="editRule">New rule</x-ui.button>@endif </div>
            <x-ui.table>
                <thead><tr><x-ui.th>Rule</x-ui.th><x-ui.th>From</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Employer</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($rules as $r)
                        <tr wire:key="rule-{{ $r->id }}">
                            <td class="px-3 py-2">@if ($canUpdate)<button type="button" wire:click="editRule({{ $r->id }})" class="font-medium hover:underline">{{ $r->name }}</button>@else{{ $r->name }}@endif <span class="block font-mono text-xs text-muted">{{ $r->code }}</span></td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $r->effective_from->format('j M Y') }}</td>
                            <td class="px-3 py-2">{{ $r->employee_rate === null ? '—' : (float) $r->employee_rate.'%' }}</td>
                            <td class="px-3 py-2">{{ $r->employer_rate === null ? '—' : (float) $r->employer_rate.'%' }}</td>
                            <td class="px-3 py-2"><x-ui.badge :variant="$r->is_active ? 'success' : 'neutral'">{{ $r->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state title="No rules" description="Add rates only after checking them against the official source." /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    </div>

    <x-ui.modal :show="$editing" title="Statutory rule" max-width="max-w-lg">
        @if ($editing)
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.field label="Code" name="form.code" required><x-form.input name="form.code" wire:model="form.code" /></x-form.field>
                <x-form.field label="Name" name="form.name" required><x-form.input name="form.name" wire:model="form.name" /></x-form.field>
                <x-form.field label="Kind" name="form.kind" required><x-form.select name="form.kind" wire:model.live="form.kind">@foreach (App\Modules\Payroll\Models\StatutoryRule::KINDS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</x-form.select></x-form.field>
                <x-form.field label="Effective from" name="form.effective_from" required><x-form.input name="form.effective_from" type="date" wire:model="form.effective_from" /></x-form.field>
                @if (($form['kind'] ?? '') === 'tax')
                    <x-form.field label="Monthly slabs" name="form.slabs" class="sm:col-span-2" hint="One per line: upper limit = rate %, ending with: above = rate."><textarea wire:model="form.slabs" rows="5" class="block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm"></textarea></x-form.field>
                @else
                    <x-form.field label="Employee rate %" name="form.employee_rate"><x-form.input name="form.employee_rate" wire:model="form.employee_rate" /></x-form.field>
                    <x-form.field label="Employer rate %" name="form.employer_rate"><x-form.input name="form.employer_rate" wire:model="form.employer_rate" /></x-form.field>
                @endif
                <x-form.field label="Calculated on codes" name="form.base_codes" required class="sm:col-span-2" hint="Comma separated, for example BASIC, TRAVEL."><x-form.input name="form.base_codes" wire:model="form.base_codes" /></x-form.field>
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" wire:model="form.requires_epf_registration"> Only for EPF-registered employees</label>
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" wire:model="form.is_active"> Active (used by payroll)</label>
                <x-form.field label="Where the rate was verified" name="form.verification_note" class="sm:col-span-2" hint="Required to activate."><x-form.input name="form.verification_note" wire:model="form.verification_note" /></x-form.field>
            </div>
        @endif
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="saveRule">Save</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
