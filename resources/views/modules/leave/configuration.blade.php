<div>
    <x-ui.page-header title="Leave Configuration" subtitle="Entitlements and pay treatment stay empty until the company confirms them." :breadcrumbs="$breadcrumbs" />
    <div class="grid gap-4 lg:grid-cols-3 *:min-w-0">
        @if ($types !== null)
            <x-ui.card :padding="false" class="lg:col-span-2">
                <div class="flex items-center justify-between border-b border-line p-3"><h2 class="font-semibold">Leave types</h2><x-ui.button size="sm" :href="route('leave.leave-types.index')">Manage</x-ui.button></div>
                <x-ui.table>
                    <thead><tr><x-ui.th>Name</x-ui.th><x-ui.th>Pay</x-ui.th><x-ui.th>Days a year</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($types as $t)
                            <tr wire:key="type-{{ $t->id }}"><td class="px-3 py-2"><a class="font-medium hover:underline" href="{{ route('leave.leave-types.show', $t->id) }}">{{ $t->name }}</a></td><td class="px-3 py-2">{{ $t::PAY_TYPES[$t->pay_type] ?? 'Not confirmed' }}</td><td class="px-3 py-2">{{ $t->annual_entitlement === null ? 'Not confirmed' : (float) $t->annual_entitlement }}</td><td class="px-3 py-2">{{ $t->is_active ? 'Active' : 'Inactive' }}</td></tr>
                        @empty
                            <tr><td colspan="4"><x-ui.empty-state title="No leave types yet" /></td></tr>
                        @endforelse
                    </tbody>
                </x-ui.table>
            </x-ui.card>
        @endif
        <x-ui.card>
            <h2 class="mb-3 font-semibold">General rules</h2>
            <div class="space-y-3">
                <x-form.field label="Leave year starts on (month-day)" name="yearStart" hint="01-01 is a system default, not a confirmed policy."><x-form.input name="yearStart" wire:model="yearStart" :disabled="! $canUpdate" /></x-form.field>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="selfApproval" @disabled(! $canUpdate)> People may approve their own leave</label>
                @if ($canUpdate)<x-ui.button variant="primary" wire:click="save">Save</x-ui.button>@endif
            </div>
        </x-ui.card>
    </div>
</div>
