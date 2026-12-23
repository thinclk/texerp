<x-layouts::guest title="Forgot password">
    <h1 class="mb-3 text-base font-semibold">Forgot your password?</h1>

    <x-ui.flash />

    @if ($emailRecovery)
        <p class="mb-4 text-sm text-muted">Enter the email address on your account and we will send you a reset link.</p>
        <form method="POST" action="{{ route('core.auth.forgot-password.store') }}" class="space-y-4">
            @csrf
            <x-form.field label="Email address" name="email" required>
                <x-form.input name="email" type="email" :value="old('email')" autocomplete="email" autofocus required />
            </x-form.field>
            <x-ui.button type="submit" variant="primary" class="w-full">Send reset link</x-ui.button>
        </form>
        <p class="mt-4 text-xs text-muted">No email on your account, or no message arrives? Ask an administrator to reset your password.</p>
    @else
        <x-ui.alert type="info">
            Password reset by email is not enabled. Ask a system administrator to reset your password; you will be given a temporary password and asked to choose a new one when you sign in.
        </x-ui.alert>
    @endif

    <p class="mt-4 text-center text-sm"><a href="{{ route('core.auth.login') }}" class="text-brand hover:underline">Back to sign in</a></p>
</x-layouts::guest>
