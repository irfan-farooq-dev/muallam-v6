<footer class="content-footer footer bg-footer-theme">
    {{-- Centred, so the back-to-top button never covers the text. --}}
    <div class="container-xxl d-flex flex-wrap justify-content-center align-items-center py-2 small text-muted" style="column-gap: 3rem; row-gap: 0.25rem;">
        <div>&copy; {{ now()->year }} {{ config('app.name') }} admin</div>
        <div>Signed in as {{ auth()->user()->name }}</div>
    </div>
</footer>
