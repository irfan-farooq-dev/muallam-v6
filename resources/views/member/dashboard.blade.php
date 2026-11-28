@extends('layouts.member')

@section('title', 'Dashboard')

@section('page_actions')
    @if (Route::has('posts.create'))
        <a href="{{ route('posts.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>New post</a>
    @endif
@endsection

@section('member_content')
    <p class="text-secondary mb-4">Hi {{ auth()->user()->name }}, here's how your writing is doing.</p>

    @if ($adminEditedPosts->isNotEmpty())
        <div class="alert alert-info" data-admin-edit-notice>
            <i class="bi bi-person-gear me-1"></i>
            An admin edited {{ trans_choice('{1} one of your posts|[2,*] :count of your posts', $adminEditedPosts->count()) }}. See what changed:
            <ul class="mb-0 mt-1">
                @foreach ($adminEditedPosts as $editedPost)
                    <li><a href="{{ route('posts.changes', $editedPost) }}">{{ $editedPost->title }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $tiles = [
            ['label' => 'Published', 'value' => $stats['published'], 'icon' => 'bi-globe2', 'tone' => 'success', 'note' => number_format($stats['total']).' posts in total'],
            ['label' => 'Scheduled', 'value' => $stats['scheduled'], 'icon' => 'bi-clock', 'tone' => 'info', 'note' => 'Go live by themselves'],
            ['label' => 'Drafts', 'value' => $stats['drafts'], 'icon' => 'bi-pencil', 'tone' => 'secondary', 'note' => 'Only you can see them'],
            ['label' => 'Private & restricted', 'value' => $stats['private'], 'icon' => 'bi-lock', 'tone' => 'warning', 'note' => 'Only you or invited readers'],
            ['label' => 'Views', 'value' => $stats['views'], 'icon' => 'bi-eye', 'tone' => 'primary', 'note' => 'On all your posts'],
            ['label' => 'Likes', 'value' => $stats['likes'], 'icon' => 'bi-hand-thumbs-up', 'tone' => 'danger', 'note' => 'From readers'],
            ['label' => 'Comments', 'value' => $stats['comments'], 'icon' => 'bi-chat', 'tone' => 'info', 'note' => 'On your posts'],
        ];
    @endphp

    <div class="row g-4 mb-4">
        @foreach ($tiles as $tile)
            <div class="col-sm-6 col-xl-3">
                <div class="card stat-tile h-100">
                    <div class="card-body d-flex align-items-start justify-content-between">
                        <div>
                            <span class="d-block text-secondary small mb-1">{{ $tile['label'] }}</span>
                            <div class="stat-value" data-stat="{{ str($tile['label'])->slug() }}">{{ number_format($tile['value']) }}</div>
                            <small class="text-secondary">{{ $tile['note'] }}</small>
                        </div>
                        <span class="stat-icon bg-label-{{ $tile['tone'] }}"><i class="bi {{ $tile['icon'] }}"></i></span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h3 class="card-title mb-0">Recently updated</h3>
            @if (Route::has('posts.mine') && $recentPosts->isNotEmpty())
                <a href="{{ route('posts.mine') }}" class="small">All my posts</a>
            @endif
        </div>
        @if ($recentPosts->isEmpty())
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-journal-plus display-6 d-block mb-3"></i>
                You haven't written anything yet.
                @if (Route::has('posts.create'))
                    <div class="mt-3"><a href="{{ route('posts.create') }}" class="btn btn-accent">Write your first post</a></div>
                @endif
            </div>
        @else
            <div class="list-group list-group-flush recent-posts">
                @foreach ($recentPosts as $post)
                    <div class="list-group-item d-flex flex-wrap align-items-center gap-2 py-3 px-4">
                        <div class="me-auto text-truncate" style="min-width: 0; max-width: 100%;">
                            @if (Route::has('posts.edit'))
                                <a href="{{ route('posts.edit', $post) }}" class="fw-semibold text-truncate d-block">{{ $post->title }}</a>
                            @else
                                <span class="fw-semibold text-truncate d-block">{{ $post->title }}</span>
                            @endif
                            <small class="text-secondary">
                                {{ $post->category?->name ?? 'Uncategorised' }} &middot; updated {{ $post->updated_at->diffForHumans() }}
                            </small>
                        </div>
                        <x-post-status-badge :post="$post" />
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
