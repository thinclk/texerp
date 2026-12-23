<x-layouts::guest title="Sign in">
    <h1 class="mb-4 text-base font-semibold">Sign in</h1>

    <x-ui.flash />

    <form method="POST" action="{{ route('core.auth.login.store') }}" class="space-y-4" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        <x-form.field label="Username or email" name="identifier" required>
            <x-form.input name="identifier" :value="old('identifier')" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus required />
        </x-form.field>

        <x-form.field label="Password" name="password" required>
            <x-form.password name="password" required />
        </x-form.field>

        <div class="flex items-center justify-between">
            <x-form.checkbox name="remember" value="1" label="Remember me" />
            <a href="{{ route('core.auth.forgot-password') }}" class="text-sm text-brand hover:underline">Forgot password?</a>
        </div>

        <x-ui.button type="submit" variant="primary" class="w-full" x-bind:disabled="busy">Sign in</x-ui.button>
    </form>

    <p class="mt-4 text-center text-xs text-muted">Accounts are created by an administrator.</p>
</x-layouts::guest>
