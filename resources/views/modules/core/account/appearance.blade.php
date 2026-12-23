<div>
    <x-ui.page-header title="Appearance" :breadcrumbs="['Home' => route('core.home'), 'Account' => null, 'Appearance' => null]" />
    @include('modules.core.account._tabs', ['active' => 'core.account.appearance'])

    <x-ui.card class="max-w-md">
        <form wire:submit="save" class="space-y-5">
            <fieldset>
                <legend class="mb-2 text-sm font-medium">Theme</legend>
                <div class="grid grid-cols-3 gap-2">
                    @foreach ($themes as $t)
                        <label class="flex cursor-pointer flex-col items-center gap-1 rounded border px-2 py-3 text-sm has-[:checked]:border-brand has-[:checked]:bg-brand/10 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-brand border-line">
                            <input type="radio" wire:model="theme" value="{{ $t->value }}" class="sr-only">
                            <x-ui.icon :name="['light' => 'sun', 'dark' => 'moon', 'system' => 'monitor'][$t->value]" class="size-5" />
                            {{ $t->label() }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <x-form.field label="Language" name="locale" hint="Only English is available at present.">
                <x-form.select name="locale" wire:model="locale">
                    @foreach ($locales as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                </x-form.select>
            </x-form.field>

            <x-ui.button type="submit" variant="primary" loading="save">Save preferences</x-ui.button>
        </form>
    </x-ui.card>
</div>
