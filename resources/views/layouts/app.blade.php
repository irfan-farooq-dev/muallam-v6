<!DOCTYPE html>
@php
    // Members' saved theme, or for guests this browser's last choice (cookie), else the device setting.
    // The admin panel has its own layout. "system" is resolved by js/theme.js before the page is drawn.
    $themeChoice = \App\Enums\ThemePreference::forRequest(request());
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme-choice="{{ $themeChoice->value }}"
      @if ($themeChoice !== \App\Enums\ThemePreference::System) data-bs-theme="{{ $themeChoice->value }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('partials.meta')

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('img/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('img/favicon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('frontend/vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend/vendor/bootstrap-icons/bootstrap-icons.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend/vendor/aos/aos.css') }}">
    <link rel="stylesheet" href="{{ asset('frontend/css/main.css') }}">
    <link rel="stylesheet" href="@versionedAsset('css/app.css')">
    @auth
        <link rel="stylesheet" href="@versionedAsset('css/notifications.css')">
    @endauth
    <link rel="stylesheet" href="@versionedAsset('css/theme-dark.css')">
    <script src="@versionedAsset('js/theme.js')"></script>
    @stack('styles')

    <script defer src="{{ asset('vendor/alpinejs/alpine.min.js') }}"></script>
</head>
<body class="@yield('body_class')">
    <div class="page-loading" id="page-loading" aria-hidden="true"></div>

    @include('partials.header')
    @include('partials.verify-email-banner')

    <main class="main">
        @sectionMissing('own_flash')
            <div class="container-fluid site-container">
                <x-flash />
            </div>
        @endif

        @yield('content')
    </main>

    @hasSection('footer')
        @yield('footer')
    @else
        @include('partials.footer')
    @endif

    @include('partials.view-as-bar')

    <a href="#" id="scroll-top" class="scroll-top d-flex align-items-center justify-content-center" aria-label="Back to top">
        <i class="bi bi-arrow-up-short"></i>
    </a>

    <script src="{{ asset('frontend/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('frontend/vendor/aos/aos.js') }}"></script>
    <script src="{{ asset('frontend/js/main.js') }}"></script>
    <script src="@versionedAsset('js/local-time.js')"></script>
    <script src="@versionedAsset('js/copy-text.js')"></script>
    <script src="{{ asset('vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
    <script src="@versionedAsset('js/dialogs.js')"></script>
    <script>
        // "?" help tips (x-help-tip) and the page-loading bar shown while a form is being sent.
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => bootstrap.Tooltip.getOrCreateInstance(element));

        document.addEventListener('submit', (event) => {
            const target = event.submitter?.getAttribute('formtarget') || event.target.getAttribute('target');
            if (!event.defaultPrevented && target !== '_blank') {
                document.getElementById('page-loading')?.classList.add('active');
            }
        });
        // Coming back with the browser's Back button must not show a stuck bar.
        window.addEventListener('pageshow', () => document.getElementById('page-loading')?.classList.remove('active'));
    </script>
    @stack('scripts')
</body>
</html>
