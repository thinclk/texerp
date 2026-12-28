@props(['active'])
<nav class="mb-4 flex gap-1 border-b border-line" aria-label="Account sections">
    @foreach (['core.account.profile' => 'Profile', 'core.account.password' => 'Password', 'core.account.appearance' => 'Appearance'] as $route => $label)
        <a href="{{ route($route) }}" @if ($active === $route) aria-current="page" @endif
           class="border-b-2 px-3 py-2 text-sm {{ $active === $route ? 'border-brand font-medium text-brand' : 'border-transparent text-muted hover:text-ink' }}">{{ $label }}</a>
    @endforeach
</nav>
