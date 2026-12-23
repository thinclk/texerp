<div>
    <x-ui.page-header :title="$m::title()" :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), $m::title() => null]">
        <x-slot:actions>
            @if ($canCreate)
                <x-ui.button variant="primary" icon="plus" :href="route('org.'.$m::key().'.create')">New {{ \Illuminate\Support\Str::title($m::noun()) }}</x-ui.button>
            @endif
            @if ($selected !== [])
                <x-ui.dropdown width="w-44">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions ({{ count($selected) }})</x-ui.button></x-slot:trigger>
                    @foreach ($bulkActions as $key => $label)
                        <x-ui.dropdown-item icon="{{ in_array($key, ['activate', 'reopen']) ? 'check' : 'ban' }}" wire:click="askBulk('{{ $key }}')">{{ $label }}</x-ui.dropdown-item>
                    @endforeach
                </x-ui.dropdown>
            @endif
            {{-- Module menu (the three dots): options specific to this list. --}}
            <x-ui.dropdown width="w-48">
                <x-slot:trigger><x-ui.button icon="dots" aria-label="More options" title="More options"><span class="sr-only">More options</span></x-ui.button></x-slot:trigger>
                @if ($m::hierarchical())
                    <x-ui.dropdown-item icon="list" wire:click="$set('view', '{{ $tree ? 'list' : 'tree' }}')">{{ $tree ? 'List view' : 'Tree view' }}</x-ui.dropdown-item>
                @endif
                <x-ui.dropdown-item icon="refresh" wire:click="$refresh">Refresh list</x-ui.dropdown-item>
            </x-ui.dropdown>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search {{ strtolower($m::title()) }}" /></div>
            @foreach ($m::filters() as $name => $f)
                <x-form.select name="filter-{{ $name }}" wire:model.live="filter.{{ $name }}" class="!w-auto" aria-label="{{ $f['label'] }}">
                    <option value="">{{ $f['label'] }}</option>
                    @foreach ($f['options'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </x-form.select>
            @endforeach
            @if ($m::hierarchical())
                <div class="inline-flex overflow-hidden rounded border border-line text-sm" role="group" aria-label="View">
                    <button type="button" wire:click="$set('view', 'list')" class="px-2.5 py-1.5 {{ ! $tree ? 'bg-brand/10 font-medium text-brand' : 'text-muted hover:bg-surface-muted' }}">List</button>
                    <button type="button" wire:click="$set('view', 'tree')" class="border-l border-line px-2.5 py-1.5 {{ $tree ? 'bg-brand/10 font-medium text-brand' : 'text-muted hover:bg-surface-muted' }}">Tree</button>
                </div>
            @endif
            @if ($search !== '' || array_filter($filter) !== [])
                <x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>
            @endif
            <p class="ml-auto text-sm text-muted" aria-live="polite">
                @if ($page && $page->total() > 0)Showing {{ $page->firstItem() }}–{{ $page->lastItem() }} of {{ $page->total() }} {{ \Illuminate\Support\Str::plural($m::noun(), $page->total()) }}
                @else{{ $total }} {{ \Illuminate\Support\Str::plural($m::noun(), $total) }}@endif
            </p>
        </div>

        <x-ui.table wire:loading.class="opacity-60">
            <thead>
                <tr>
                    <x-ui.th class="w-10"><input type="checkbox" wire:model.live="selectPage" @disabled($tree) aria-label="Select all on this page" class="size-4 accent-[var(--tx-brand)]"></x-ui.th>
                    @if ($selected !== [])
                        <x-ui.th colspan="{{ count($m::columns()) + 1 }}" class="normal-case tracking-normal">
                            <span class="flex items-center gap-3 text-xs font-semibold text-ink">
                                <span><strong>{{ count($selected) }}</strong> selected</span>
                                <button type="button" wire:click="clearSelection" class="text-brand hover:underline underline-offset-2">Clear</button>
                            </span>
                        </x-ui.th>
                    @else
                        @foreach ($m::columns() as $key => $col)
                            @if (isset($col['sort']))<x-ui.th field="{{ $col['sort'] }}" :sort="$sort ?: array_values(array_filter(array_column($m::columns(), 'sort')))[0]" :dir="$dir">{{ $col['label'] }}</x-ui.th>
                            @else<x-ui.th>{{ $col['label'] }}</x-ui.th>@endif
                        @endforeach
                        <x-ui.th>Status</x-ui.th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($rows as $entry)
                    @php $record = $entry['row']; [$statusLabel, $statusVariant] = $m::status($record); @endphp
                    <tr wire:key="row-{{ $record->id }}" class="hover:bg-surface-muted/60 {{ in_array((string) $record->id, $selected, true) ? 'bg-brand/5' : '' }} {{ $m::hasActiveFlag() && ! $record->is_active ? 'text-muted' : '' }}">
                        <td class="px-3 py-2"><input type="checkbox" wire:model.live="selected" value="{{ $record->id }}" aria-label="Select {{ $record->label() }}" class="size-4 accent-[var(--tx-brand)]"></td>
                        @foreach ($m::columns() as $key => $col)
                            <td class="px-3 py-2 {{ $key === 'name' ? 'font-medium' : '' }}">
                                @if ($key === 'name')
                                    <span style="padding-left: {{ $entry['depth'] * 1.25 }}rem" class="inline-flex items-center gap-1">
                                        @if ($entry['depth'] > 0)<span class="text-muted" aria-hidden="true">└</span>@endif
                                        <a href="{{ $showRoute($record) }}" class="hover:text-brand hover:underline underline-offset-2">{{ $m::cell($record, $key) }}</a>
                                    </span>
                                @else
                                    {{ $m::cell($record, $key) }}
                                @endif
                            </td>
                        @endforeach
                        <td class="px-3 py-2"><x-ui.badge :variant="$statusVariant">{{ $statusLabel }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($m::columns()) + 2 }}">
                        <x-ui.empty-state icon="clipboard" title="No {{ strtolower($m::title()) }} found" :description="($search || array_filter($filter)) ? 'Try changing or clearing the filters.' : 'Nothing has been created yet.'" />
                    </td></tr>
                @endforelse
            </tbody>
        </x-ui.table>

        @if ($page)
            <x-ui.pagination :paginator="$page" :noun="$m::noun()" :count="false" :per-page="true" />
        @endif
    </x-ui.card>

    <x-ui.confirm :show="$bulkLabel !== null" :title="($bulkLabel ?? 'Update').' selected records'" confirm="applyBulk" label="Confirm" cancel="clearBulk">
        <p><strong>{{ $bulkLabel }}</strong> {{ count($selected) }} selected {{ \Illuminate\Support\Str::plural($m::noun(), count($selected)) }}?</p>
        <p class="mt-2 text-muted">Records that cannot be changed (for example, ones that still have active children) are skipped and reported.</p>
    </x-ui.confirm>
</div>
