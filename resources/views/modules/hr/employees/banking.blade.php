<div class="grid gap-4 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        @if ($canBanking)
            <x-ui.card title="Payment and statutory">
                @if ($canEdit && ! $editing)<x-slot:actions><x-ui.button size="sm" icon="pencil" wire:click="edit">Edit</x-ui.button></x-slot:actions> @endif
                @if ($editing)
                    <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        @include('modules.hr._f', ['label' => 'Payment method', 'path' => 'form.payment_method', 'type' => 'select', 'options' => $methods])
                        @include('modules.hr._f', ['label' => 'Account holder name', 'path' => 'form.account_holder_name'])
                        @include('modules.hr._f', ['label' => 'Bank name', 'path' => 'form.bank_name'])
                        @include('modules.hr._f', ['label' => 'Bank branch', 'path' => 'form.bank_branch'])
                        @foreach (['account_number' => 'Bank account number', 'iban' => 'IBAN (where applicable)', 'etf_reference' => 'ETF reference (where applicable)', 'tax_id' => 'Tax identification number'] as $field => $label)
                            <div>
                                @include('modules.hr._f', ['label' => $label, 'path' => 'form.'.$field, 'hint' => 'Stored: '.($masked[$field] ?? '—').'. Leave blank to keep it.'])
                                @if (($masked[$field] ?? '—') !== '—')<label class="mt-1 flex items-center gap-2 text-xs text-muted"><input type="checkbox" wire:model="form.clear" value="{{ $field }}" class="size-4 accent-[var(--tx-brand)]"> Erase the stored value</label>@endif
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-4 flex justify-end gap-2"><x-ui.button wire:click="cancel">Cancel</x-ui.button><x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button></div>
                @else
                    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-muted">Payment method</dt><dd>{{ $bank?->payment_method?->label() ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">Account holder</dt><dd>{{ $bank?->account_holder_name ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">Bank</dt><dd>{{ $bank?->bank_name ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">Branch</dt><dd>{{ $bank?->bank_branch ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">Account number</dt><dd class="font-mono">{{ $masked['account_number'] ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">IBAN</dt><dd class="font-mono">{{ $masked['iban'] ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">ETF reference</dt><dd class="font-mono">{{ $masked['etf_reference'] ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-muted">Tax identification</dt><dd class="font-mono">{{ $masked['tax_id'] ?? '—' }}</dd></div>
                    </dl>
                    <p class="mt-3 text-xs text-muted">Sensitive values are encrypted when stored and shown masked.</p>
                @endif
            </x-ui.card>
        @endif
    </div>
    @if ($canEpf)
        <div class="space-y-4">
            <x-ui.card title="EPF registration">
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-xs text-muted">Status</dt><dd><x-ui.badge :variant="$epf === null ? 'warning' : ($epf->status->value === 'registered' ? 'brand' : 'neutral')">{{ $epf?->status->label() ?? 'EPF not recorded' }}</x-ui.badge></dd></div>
                    <div><dt class="text-xs text-muted">Membership number</dt><dd class="font-mono">{{ $epf?->membership_number ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-muted">Effective from</dt><dd>{{ $epf?->effective_date?->format('j M Y') ?? '—' }}</dd></div>
                    @if ($epf?->notes)<div><dt class="text-xs text-muted">Notes</dt><dd>{{ $epf->notes }}</dd></div>@endif
                </dl>
                <p class="mt-3 text-xs text-muted">Change it from the record’s Actions menu → Update EPF registration.</p>
            </x-ui.card>
            <x-ui.card title="EPF history" :padding="false">
                <ul class="divide-y divide-line text-sm">
                    @forelse ($epfHistory as $h)
                        <li class="px-4 py-2"><span class="font-medium">{{ $h->status->label() }}</span>@if ($h->membership_number) <span class="font-mono">{{ $h->membership_number }}</span>@endif
                            <span class="block text-xs text-muted">{{ $h->effective_date?->format('j M Y') ?? 'no date' }} · recorded {{ $h->created_at->format('j M Y') }}@if ($h->recorder) by {{ $h->recorder->name }}@endif</span></li>
                    @empty<li class="px-4 py-3 text-muted">No EPF history.</li>@endforelse
                </ul>
            </x-ui.card>
        </div>
    @endif
</div>
