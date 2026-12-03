<header id="header" class="header d-flex align-items-center sticky-top">
    <div class="container-fluid site-container position-relative d-flex align-items-center justify-content-between">

        <a href="{{ route('home') }}" class="logo d-flex align-items-center me-auto me-xl-0">
            <h1 class="sitename">{{ config('app.name') }}</h1>
        </a>

        <nav id="navmenu" class="navmenu">
            <ul>
                <li><a href="{{ route('home') }}" @class(['active' => request()->routeIs('home')])>Home</a></li>

                @if ($navCategories !== [])
                    <li class="dropdown">
                        <a href="{{ route('categories.index') }}" @class(['active' => request()->routeIs('categories.*')])>
                            <span>Categories</span> <i class="bi bi-chevron-down toggle-dropdown"></i>
                        </a>
                        <ul>
                            @foreach ($navCategories as $navCategory)
                                <li><a href="{{ route('categories.show', $navCategory['slug']) }}">{{ $navCategory['name'] }}</a></li>
                            @endforeach
                            <li><a href="{{ route('categories.index') }}" class="fw-semibold">All categories</a></li>
                        </ul>
                    </li>
                @endif

                @if (Route::has('courses.index'))
                    <li><a href="{{ route('courses.index') }}" @class(['active' => request()->routeIs('courses.*')])>Courses</a></li>
                @endif

                @auth
                    <li><a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Dashboard</a></li>
                @endauth

                @guest
                    {{-- On small screens the account links live inside the menu. --}}
                    <li class="d-sm-none"><a href="{{ Route::has('login') ? route('login') : '#' }}">Sign in</a></li>
                    <li class="d-sm-none"><a href="{{ Route::has('register') ? route('register') : '#' }}">Sign up</a></li>
                @endguest
            </ul>
            <i class="mobile-nav-toggle d-xl-none bi bi-list" role="button" aria-label="Toggle navigation"></i>
        </nav>

        <div class="header-account d-flex align-items-center gap-2 ms-3">
            <form method="GET" action="{{ route('search') }}" class="header-search d-none d-lg-flex" role="search">
                <input type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" class="form-control form-control-sm" placeholder="Search" aria-label="Search articles">
            </form>
            <a href="{{ route('search') }}" class="btn btn-link text-secondary d-lg-none px-1" aria-label="Search"><i class="bi bi-search"></i></a>
            @guest
                {{-- Guests: the choice is kept in this browser only (cookie). Members choose in their account menu. --}}
                @php($themeChoice = \App\Enums\ThemePreference::forRequest(request()))
                <div class="dropdown">
                    <button class="btn btn-link text-secondary px-1 theme-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Theme" title="Theme">
                        <i class="bi {{ $themeChoice->icon() }}" data-theme-icon aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end account-menu">
                        <li class="dropdown-header">Theme</li>
                        @foreach (\App\Enums\ThemePreference::cases() as $themeOption)
                            <li>
                                <button type="button" data-theme-choice="{{ $themeOption->value }}"
                                        @class(['dropdown-item', 'active' => $themeChoice === $themeOption])
                                        aria-pressed="{{ $themeChoice === $themeOption ? 'true' : 'false' }}">
                                    <i class="bi {{ $themeOption->icon() }} me-2" aria-hidden="true"></i>{{ $themeOption->label() }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <a href="{{ Route::has('login') ? route('login') : '#' }}" class="btn btn-outline-accent btn-sm d-none d-sm-inline-block">Sign in</a>
                <a href="{{ Route::has('register') ? route('register') : '#' }}" class="btn btn-accent btn-sm d-none d-sm-inline-block">Sign up</a>
            @endguest

            @auth
                <x-notification-bell />

                <div class="dropdown">
                    <button class="btn btn-link header-account-toggle d-flex align-items-center gap-2 p-0" type="button"
                            data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                        <x-user-avatar :user="auth()->user()" :size="36" />
                        <span class="d-none d-md-inline">{{ auth()->user()->name }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end account-menu">
                        <li class="dropdown-header">{{ auth()->user()->email }}</li>
                        @if (auth()->user()->isAdmin() && Route::has('admin.dashboard'))
                            <li><a class="dropdown-item" href="{{ route('admin.dashboard') }}"><i class="bi bi-shield-lock me-2"></i>Admin panel</a></li>
                        @endif
                        @if (Route::has('dashboard'))
                            <li><a class="dropdown-item" href="{{ route('dashboard') }}"><i class="bi bi-person-circle me-2"></i>Dashboard</a></li>
                        @endif
                        @if (Route::has('profile.edit'))
                            <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-gear me-2"></i>Profile</a></li>
                        @endif
                        <li><div class="dropdown-divider"></div></li>
                        <li class="dropdown-header">Theme</li>
                        <li><x-theme-choices /></li>
                        @if (Route::has('logout'))
                            <li><div class="dropdown-divider"></div></li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item"><i class="bi bi-power me-2"></i>Log out</button>
                                </form>
                            </li>
                        @endif
                    </ul>
                </div>
            @endauth
        </div>

    </div>
</header>
