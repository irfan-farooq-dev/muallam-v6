{{-- Shown on every page while an admin views the site as a member. --}}
@if (auth()->check() && \App\Services\ViewAs::isActive(request()))
    <div class="view-as-bar" role="status" data-view-as>
        <div class="container-fluid site-container d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
            <span>
                <i class="bi bi-eye me-1" aria-hidden="true"></i>
                Viewing as <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }}). Nothing can be changed.
            </span>
            <form method="POST" action="{{ route('view-as.stop') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-light">Back to my account</button>
            </form>
        </div>
    </div>
@endif
