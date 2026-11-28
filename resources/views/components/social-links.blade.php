@props(['user', 'size' => 'sm'])
{{-- A member's profile links (LinkedIn, GitHub, ...) as icon buttons. Shown with their bio. --}}
@php($profiles = $user->socialProfiles())

@if ($profiles !== [])
    <ul {{ $attributes->class('social-links list-unstyled d-flex flex-wrap gap-2 mb-0') }} aria-label="{{ $user->name }} elsewhere">
        @foreach ($profiles as $profile)
            <li>
                <a href="{{ $profile['url'] }}" target="_blank" rel="me noopener nofollow ugc"
                   class="social-link social-link-{{ $size }}" title="{{ $profile['platform']->label() }}"
                   aria-label="{{ $user->name }} on {{ $profile['platform']->label() }}">
                    <i class="bi {{ $profile['platform']->icon() }}" aria-hidden="true"></i>
                </a>
            </li>
        @endforeach
    </ul>
@endif
