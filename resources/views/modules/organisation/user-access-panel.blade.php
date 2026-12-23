<div>
    @if ($superAdmin)
        <x-ui.alert type="info">Super Administrators are always unrestricted. Their organisation access cannot be limited.</x-ui.alert>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Business divisions">
                <fieldset class="space-y-2 text-sm">
                    <legend class="sr-only">Division access</legend>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="divisionMode" value="all" @disabled($actorDivisionsRestricted) class="accent-[var(--tx-brand)]"> Unrestricted — all divisions, including ones added later</label>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="divisionMode" value="restricted" class="accent-[var(--tx-brand)]"> Only the divisions ticked below</label>
                </fieldset>
                @if ($divisionMode === 'restricted')
                    <div class="mt-3 grid gap-2">
                        @foreach ($divisions as $division)
                            <x-form.checkbox wire:model="divisionIds" value="{{ $division->id }}" :label="$division->name" />
                        @endforeach
                    </div>
                    @if (count($divisionIds) === 0)
                        <x-ui.alert type="warning" class="mt-3">Nothing ticked: this user will see <strong>no</strong> division-specific records. An empty restricted list never means "everything".</x-ui.alert>
                    @endif
                @endif
                @if ($actorDivisionsRestricted)<p class="mt-3 text-xs text-muted">You can only offer divisions within your own access.</p>@endif
            </x-ui.card>

            <x-ui.card title="Departments">
                <fieldset class="space-y-2 text-sm">
                    <legend class="sr-only">Department access</legend>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="departmentMode" value="all" @disabled($actorDepartmentsRestricted) class="accent-[var(--tx-brand)]"> Unrestricted — all departments</label>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="departmentMode" value="restricted" class="accent-[var(--tx-brand)]"> Only the departments ticked below</label>
                </fieldset>
                @if ($departmentMode === 'restricted')
                    <div class="mt-3 max-h-72 space-y-1 overflow-y-auto">
                        @foreach ($departments as $entry)
                            <div style="padding-left: {{ $entry['depth'] * 1.25 }}rem">
                                <x-form.checkbox wire:model="departmentIds" value="{{ $entry['row']->id }}" :label="$entry['row']->name" />
                            </div>
                        @endforeach
                    </div>
                    @if (count($departmentIds) === 0)
                        <x-ui.alert type="warning" class="mt-3">Nothing ticked: this user will see <strong>no</strong> departments.</x-ui.alert>
                    @endif
                @endif
                @if ($actorDepartmentsRestricted)<p class="mt-3 text-xs text-muted">You can only offer departments within your own access.</p>@endif
            </x-ui.card>
        </div>

        <x-form.error name="scope" />
        <p class="mt-3 text-xs text-muted">When both a division and a department restriction apply, both must allow a record. Records with no division (company-wide structure, shared departments) are not hidden by a division restriction.</p>
        <div class="mt-3"><x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save organisation access</x-ui.button></div>
    @endif
</div>
