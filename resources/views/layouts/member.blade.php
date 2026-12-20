{{--
    Member area, styled like the admin panel (Sneat): the site header on top, a white menu on the left,
    a light grey page with white cards, and a slim footer.
    Pages set @section('title') and @section('member_content'); optional @section('page_actions') for buttons beside the heading.
    Menu items appear automatically once their route exists.
--}}
@extends('layouts.app')

@section('robots', 'noindex, nofollow')
@section('body_class', 'member-body')
{{-- Flash messages are shown inside the page column instead of above it. --}}
@section('own_flash', '1')

@php
    $memberMenu = [
        'Writing' => [
            ['route' => 'dashboard', 'active' => 'dashboard', 'icon' => 'bi-grid-1x2', 'label' => 'Dashboard'],
            ['route' => 'posts.mine', 'active' => 'posts.*', 'icon' => 'bi-journal-text', 'label' => 'My posts'],
        ],
        // Only for members who teach (Profile > Teaching); everyone else keeps a shorter menu.
        'Teaching' => auth()->user()->teachesCourses() ? [
            ['route' => 'instructor.courses.index', 'active' => 'instructor.courses.*', 'icon' => 'bi-mortarboard', 'label' => 'My courses'],
            ['route' => 'instructor.terms.index', 'active' => 'instructor.terms.*', 'icon' => 'bi-calendar3', 'label' => 'Academic terms'],
        ] : [],
        'Learning' => [
            ['route' => 'learning.index', 'active' => 'learning.*', 'icon' => 'bi-file-earmark-text', 'label' => 'My learning'],
        ],
        'Reading' => [
            ['route' => 'likes.index', 'active' => 'likes.*', 'icon' => 'bi-hand-thumbs-up', 'label' => 'Liked posts'],
        ],
        'Account' => [
            ['route' => 'notifications.index', 'active' => 'notifications.*', 'icon' => 'bi-bell', 'label' => 'Notifications'],
            ['route' => 'profile.edit', 'active' => 'profile.*', 'icon' => 'bi-person', 'label' => 'Profile'],
        ],
        'Site' => [
            ['route' => 'home', 'active' => 'home', 'icon' => 'bi-globe2', 'label' => 'View site'],
            ...(auth()->user()->isAdmin() ? [['route' => 'admin.dashboard', 'active' => 'admin.*', 'icon' => 'bi-shield-lock', 'label' => 'Admin panel']] : []),
        ],
    ];
    $memberMenu = array_filter(array_map(
        fn (array $links): array => array_filter($links, fn (array $link): bool => Route::has($link['route'])),
        $memberMenu,
    ));
@endphp

@section('content')
    <section class="member-area">
        <div class="member-layout">
            <aside class="member-sidebar" aria-label="Member area">
                <div class="member-sidebar-user d-none d-lg-flex align-items-center gap-2">
                    <x-user-avatar :user="auth()->user()" :size="40" />
                    <div class="text-truncate">
                        <div class="fw-semibold text-truncate">{{ auth()->user()->name }}</div>
                        <div class="small text-secondary text-truncate">{{ auth()->user()->email }}</div>
                    </div>
                </div>

                <nav>
                    <ul class="member-menu">
                        @foreach ($memberMenu as $group => $links)
                            <li class="member-menu-header">{{ $group }}</li>
                            @foreach ($links as $link)
                                <li @class(['member-menu-item', 'active' => request()->routeIs($link['active'])])>
                                    <a href="{{ route($link['route']) }}" class="member-menu-link"
                                       @if (request()->routeIs($link['active'])) aria-current="page" @endif>
                                        <i class="bi {{ $link['icon'] }}" aria-hidden="true"></i>
                                        <span>{{ $link['label'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        @endforeach
                    </ul>
                </nav>
            </aside>

            <div class="member-page">
                <x-flash />

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                    <h2 class="member-page-title mb-0">@yield('title')</h2>
                    @yield('page_actions')
                </div>

                @yield('member_content')
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        // The menu sticks just below the site header; its height depends on the screen width.
        document.documentElement.style.setProperty('--member-header-height', `${document.getElementById('header')?.offsetHeight ?? 82}px`);

        // After a form comes back with errors, bring the first wrong field into view (not the top of the page).
        // Waits for Alpine, because some fields (like the profile links) are drawn by it.
        document.addEventListener('alpine:initialized', () => setTimeout(() => {
            const field = document.querySelector('.member-page .is-invalid');

            if (field) {
                // "instant": the site's CSS asks for smooth scrolling, which some browsers skip while a page is still loading.
                field.scrollIntoView({ block: 'center', behavior: 'instant' });
                field.focus({ preventScroll: true });
            }
        }));
    </script>
@endpush

@section('footer')
    <footer class="member-footer">
        {{-- Centred (not spread to the edges), so the back-to-top button never covers the links. --}}
        <div class="d-flex flex-wrap justify-content-center align-items-center small text-secondary" style="column-gap: 3rem; row-gap: 0.5rem;">
            <div>&copy; {{ now()->year }} {{ config('app.name') }}</div>
            <div class="d-flex gap-3">
                @if (Route::has('contact'))<a href="{{ route('contact') }}">Contact</a>@endif
                @if (Route::has('privacy'))<a href="{{ route('privacy') }}">Privacy</a>@endif
                @if (Route::has('terms'))<a href="{{ route('terms') }}">Terms</a>@endif
            </div>
        </div>
    </footer>
@endsection
