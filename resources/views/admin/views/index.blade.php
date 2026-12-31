@extends('admin.layouts.app')

@section('title', 'Views')

@section('content')
    <div class="card mb-4">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h5 class="mb-1">Log the country of views</h5>
                <p class="text-muted small mb-0">
                    Each counted post view is saved with the visitor's country and the site they came from (the IP address is only used for the lookup, never stored).
                    Turn it off if the site gets busy; the view counts on posts keep working either way.
                </p>
            </div>
            <form method="POST" action="{{ route('admin.views.settings') }}" class="d-flex align-items-center gap-2">
                @csrf
                @method('PUT')
                <input type="hidden" name="log_view_countries" value="{{ $isLogging ? 0 : 1 }}">
                <span @class(['badge', 'bg-label-success' => $isLogging, 'bg-label-secondary' => ! $isLogging]) data-logging-state>{{ $isLogging ? 'On' : 'Off' }}</span>
                <button type="submit" @class(['btn btn-sm', 'btn-outline-secondary' => $isLogging, 'btn-primary' => ! $isLogging])>
                    {{ $isLogging ? 'Turn off' : 'Turn on' }}
                </button>
            </form>
        </div>
    </div>

    @if ($post)
        <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span>Showing views of <strong>{{ $post->title }}</strong> only.</span>
            <a href="{{ route('admin.views.index', array_filter(['country' => $country])) }}" class="btn btn-sm btn-outline-primary">All posts</a>
        </div>
    @endif

    @if ($country)
        <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2" data-country-filter>
            <span>Showing views from <strong>{{ $countryName }}</strong> only.</span>
            <a href="{{ route('admin.views.index', array_filter(['post' => $post?->slug])) }}" class="btn btn-sm btn-outline-primary">All countries</a>
        </div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Logged views per day</h5>
                    <small class="text-muted">Last {{ \App\Http\Controllers\Admin\PostViewController::DAYS }} days &middot; {{ number_format($total) }} in total</small>
                </div>
                <div class="card-body">
                    <div id="viewsChart"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center"><h5 class="mb-0">Top countries</h5><small class="text-muted">click one for its views</small></div>
                <ul class="list-group list-group-flush">
                    @forelse ($countries as $row)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>
                                <a href="{{ route('admin.views.index', array_filter(['post' => $post?->slug, 'country' => $row['key']])) }}">{{ $row['name'] }}</a> @if ($row['code'])<small class="text-muted">{{ $row['code'] }}</small>@endif
                                @if ($row['last_day'] > 0)<small class="d-block text-muted">{{ number_format($row['last_day']) }} in the last 24 hours</small>@endif
                            </span>
                            <span class="fw-semibold">{{ number_format($row['total']) }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No views logged in this period yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card h-100" id="shares" data-shares>
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Shares</h5>
                    <small class="text-muted">Last {{ \App\Http\Controllers\Admin\PostViewController::DAYS }} days &middot; {{ number_format($shares->sum()) }} in total</small>
                </div>
                <div class="card-body">
                    @if ($shares->isEmpty())
                        <p class="text-muted mb-2">No share button has been used in this period yet.</p>
                    @else
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            @foreach ($shares as $channel => $count)
                                <span class="badge bg-label-primary">{{ \App\Models\PostShareClick::CHANNELS[$channel] ?? $channel }}: {{ number_format($count) }}</span>
                            @endforeach
                        </div>
                    @endif
                    @foreach ($sharedPosts as $row)
                        <div class="d-flex justify-content-between gap-3 py-1 small">
                            <a href="{{ route('admin.views.index', ['post' => $row->post->slug]) }}#shares">{{ $row->post->title }}</a>
                            <span class="text-nowrap"><strong>{{ number_format($row->getAttribute('total')) }}</strong> <span class="text-muted">last <x-local-time :at="$row->shared_at" relative /></span></span>
                        </div>
                    @endforeach
                    <p class="small text-muted mb-0 mt-2">
                        Counts the share buttons under public posts, once per button and visit. It shows that someone opened Facebook, WhatsApp and so on to share,
                        not whether they sent it. A link copied from the address bar can't be counted; those show up only as visits, under “Came from”.
                    </p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100" data-sources>
                <div class="card-header"><h5 class="mb-0">Came from</h5></div>
                <ul class="list-group list-group-flush">
                    @forelse ($sources as $source => $count)
                        <li class="list-group-item d-flex justify-content-between"><span class="text-break">{{ $source }}</span><span class="fw-semibold">{{ number_format($count) }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">No visits from other sites logged yet.</li>
                    @endforelse
                    <li class="list-group-item small text-muted">Links opened from WhatsApp or an email usually don't say where they came from.</li>
                </ul>
            </div>
        </div>
    </div>

    @unless ($post)
        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0">Most viewed posts</h5></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Post</th>
                            <th class="text-end">Logged views</th>
                            <th class="text-end">By country</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($topPosts as $row)
                            <tr>
                                <td><a href="{{ route('posts.show', $row->post) }}" target="_blank">{{ $row->post->title }}</a></td>
                                <td class="text-end">{{ number_format($row->getAttribute('total')) }}</td>
                                <td class="text-end"><a href="{{ route('admin.views.index', ['post' => $row->post->slug]) }}" class="btn btn-sm btn-outline-primary">Countries</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">No views logged in this period yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endunless

    <div class="card" data-latest-views>
        <div class="card-header">
            <h5 class="mb-0">Latest views</h5>
            <small class="text-muted">Many guest views a few seconds or minutes apart, across unrelated posts and from one country, are usually a scraper and not readers.</small>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Time</th><th>Post</th><th>Country</th><th>Came from</th><th>Reader</th></tr></thead>
                <tbody>
                    @forelse ($latest as $view)
                        <tr>
                            <td class="text-nowrap small"><x-local-time :at="$view->viewed_at" /></td>
                            <td>{{ $view->post->title }}</td>
                            <td class="text-nowrap">{{ \App\Services\CountryLookup::countryName($view->country_code) }}</td>
                            <td>{{ $view->source ?? '–' }}</td>
                            <td>{{ $view->user?->name ?? 'Guest' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-muted">No views logged in this period yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('admin-theme/vendor/libs/apex-charts/apexcharts.js') }}"></script>
    <script>
        (() => {
            const chart = @js($chart);
            new ApexCharts(document.querySelector('#viewsChart'), {
                chart: { type: 'bar', height: 260, toolbar: { show: false }, fontFamily: 'Poppins, sans-serif' },
                series: [{ name: 'Views', data: chart.views }],
                xaxis: { categories: chart.labels, tickAmount: 10, labels: { rotate: 0, style: { colors: '#8592a3' } } },
                yaxis: { min: 0, max: Math.max(...chart.views) < 4 ? 4 : undefined, forceNiceScale: true, labels: { formatter: (value) => Math.round(value), style: { colors: '#8592a3' } } },
                colors: ['#0d6efd'],
                dataLabels: { enabled: false },
                grid: { borderColor: '#eceef1' },
                plotOptions: { bar: { borderRadius: 3, columnWidth: '60%' } },
            }).render();
        })();
    </script>
@endpush
