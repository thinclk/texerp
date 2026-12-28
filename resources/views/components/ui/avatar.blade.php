@props(['user'])
@if ($user->hasAvatar())
    <img src="{{ route('core.avatars.show', ['user' => $user, 'v' => substr(md5($user->avatar_path), 0, 8)]) }}" alt="" {{ $attributes->class(['size-8 shrink-0 rounded-full object-cover']) }}>
@else
    <span {{ $attributes->class(['grid size-8 shrink-0 place-items-center rounded-full bg-brand/15 text-xs font-semibold text-brand']) }} aria-hidden="true">{{ $user->initials() }}</span>
@endif
