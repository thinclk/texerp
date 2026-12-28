<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" wire:model.live="history" class="size-4 accent-[var(--tx-brand)]"> Include replaced versions</label>
        @if ($canUpload && ! $showForm)<x-ui.button variant="primary" icon="plus" wire:click="openForm()">Upload document</x-ui.button>@endif
    </div>

    @if ($showForm)
        <x-ui.card :title="$replacesId ? 'Replace document' : 'Upload document'">
            <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                @include('modules.hr._f', ['label' => 'Document type', 'path' => 'form.document_type_id', 'type' => 'select', 'options' => $types, 'required' => true])
                @include('modules.hr._f', ['label' => 'Title', 'path' => 'form.title', 'required' => true])
                @include('modules.hr._f', ['label' => 'Issue date (optional)', 'path' => 'form.issue_date', 'type' => 'date'])
                @include('modules.hr._f', ['label' => 'Expiry date (optional)', 'path' => 'form.expiry_date', 'type' => 'date'])
                <x-form.field label="File" name="file" :required="true" hint="Up to {{ $maxMb }} MB: {{ $extensions }}. Stored privately.">
                    <input type="file" wire:model="file" id="file" class="block w-full text-sm">
                </x-form.field>
                @include('modules.hr._f', ['label' => 'Notes (optional)', 'path' => 'form.notes', 'type' => 'textarea'])
            </div>
            <div class="mt-4 flex justify-end gap-2"><x-ui.button wire:click="closeForm">Cancel</x-ui.button><x-ui.button variant="primary" icon="check" wire:click="upload" loading="upload">{{ $replacesId ? 'Replace' : 'Upload' }}</x-ui.button></div>
        </x-ui.card>
    @endif

    <x-ui.card :padding="false">
        <x-ui.table>
            <thead><tr><x-ui.th>Title</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Issued</x-ui.th><x-ui.th>Expiry</x-ui.th><x-ui.th>Uploaded</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($documents as $d)
                    @php $state = $d->expiryState(); @endphp
                    <tr wire:key="doc-{{ $d->id }}" class="{{ $d->is_current ? '' : 'text-muted' }}">
                        <td class="px-3 py-2"><a href="{{ route('hr.documents.download', $d) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $d->title }}</a><span class="block text-xs text-muted">{{ $d->original_name }} · {{ number_format($d->size_bytes / 1024) }} KB @unless ($d->is_current) · replaced @endunless</span></td>
                        <td class="px-3 py-2">{{ $d->type?->name }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $d->issue_date?->format('j M Y') ?? '—' }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $d->expiry_date?->format('j M Y') ?? '—' }} @if ($state === 'expired')<x-ui.badge variant="danger">Expired</x-ui.badge>@elseif ($state === 'expiring')<x-ui.badge variant="warning">Expiring</x-ui.badge>@endif</td>
                        <td class="px-3 py-2 whitespace-nowrap text-xs text-muted">{{ $d->created_at->format('j M Y') }}@if ($d->uploader) · {{ $d->uploader->name }}@endif</td>
                        <td class="px-3 py-2 text-right">@if ($canUpload && $d->is_current)<x-ui.button size="sm" variant="ghost" wire:click="openForm({{ $d->id }})">Replace</x-ui.button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="clipboard" title="No documents" description="Upload NIC copies, contracts, certificates and more." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
    </x-ui.card>
</div>
