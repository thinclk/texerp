<x-layouts::guest title="Reset password">
    <h1 class="mb-4 text-base font-semibold">Choose a new password</h1>

    <form method="POST" action="{{ route('core.auth.reset-password.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.field label="Email address" name="email" required>
            <x-form.input name="email" type="email" :value="old('email', $email)" autocomplete="email" required />
        </x-form.field>
        <x-form.field label="New password" name="password" required hint="At least 10 characters with upper and lower case letters and a number.">
            <x-form.password name="password" autocomplete="new-password" required />
        </x-form.field>
        <x-form.field label="Confirm new password" name="password_confirmation" required>
            <x-form.password name="password_confirmation" autocomplete="new-password" required />
        </x-form.field>
        <x-ui.button type="submit" variant="primary" class="w-full">Reset password</x-ui.button>
    </form>
</x-layouts::guest>
