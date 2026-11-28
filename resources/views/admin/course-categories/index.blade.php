@extends('admin.layouts.app')

@section('title', 'Course categories')

@section('page_actions')
    <a href="{{ route('admin.course-categories.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i>Add course category</a>
@endsection

@section('content')
    @if ($suggestions->isNotEmpty())
        <div class="card mb-4" data-suggestions>
            <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0">Suggested by members <span class="badge bg-label-warning ms-1">{{ $suggestions->count() }}</span></h5>
                <small class="text-muted">Instructors can't use a suggestion until it is approved.</small>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Suggestion</th>
                            <th>Suggested by</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($suggestions as $suggestion)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $suggestion->name }}</div>
                                    @if ($suggestion->description)
                                        <div class="small text-muted">{{ $suggestion->description }}</div>
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($suggestion->suggestedBy)
                                        <a href="{{ route('users.posts', $suggestion->suggestedBy->slug) }}" target="_blank">{{ $suggestion->suggestedBy->name }}</a>
                                    @endif
                                    <div class="text-muted"><x-local-time :at="$suggestion->created_at" relative /></div>
                                </td>
                                <td class="text-end text-nowrap">
                                    <form method="POST" action="{{ route('admin.course-categories.approve', $suggestion) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success"><i class="bx bx-check me-1"></i>Approve</button>
                                    </form>
                                    <a href="{{ route('admin.course-categories.edit', $suggestion) }}" class="btn btn-sm btn-outline-primary" title="Edit before approving"><i class="bx bx-edit-alt"></i></a>
                                    <form method="POST" action="{{ route('admin.course-categories.destroy', $suggestion) }}" class="d-inline"
                                          onsubmit="return confirm(@js('Reject the suggestion "'.$suggestion->name.'"?'))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bx bx-x me-1"></i>Reject</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 90px;">Order</th>
                        <th>Course category</th>
                        <th class="text-end">Courses</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($categories as $category)
                        <tr>
                            <td class="text-nowrap">
                                @foreach (['up' => 'bx-chevron-up', 'down' => 'bx-chevron-down'] as $direction => $icon)
                                    <form method="POST" action="{{ route('admin.course-categories.move', $category) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="direction" value="{{ $direction }}">
                                        <button type="submit" class="btn btn-sm btn-icon btn-outline-secondary"
                                                @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))
                                                aria-label="Move {{ $category->name }} {{ $direction }}"><i class="bx {{ $icon }}"></i></button>
                                    </form>
                                @endforeach
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $category->name }}</div>
                                <div class="small text-muted">
                                    {{ $category->slug }}
                                    @if ($category->description)
                                        &middot; {{ \Illuminate\Support\Str::limit($category->description, 70) }}
                                    @endif
                                </div>
                            </td>
                            <td class="text-end">{{ $category->courses_count }}</td>
                            <td>
                                <span @class(['badge', 'bg-label-success' => $category->is_active, 'bg-label-secondary' => ! $category->is_active])>
                                    {{ $category->is_active ? 'Active' : 'Hidden' }}
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.course-categories.edit', $category) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-edit-alt me-1"></i>Edit</a>
                                @if ($category->courses_count === 0)
                                    <form method="POST" action="{{ route('admin.course-categories.destroy', $category) }}" class="d-inline"
                                          onsubmit="return confirm(@js('Delete the course category "'.$category->name.'"?'))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $category->name }}"><i class="bx bx-trash"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No course categories yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="small text-muted mt-2 mb-0">
        Course categories are separate from blog categories. "Hidden" ones can't be chosen for new courses.
        A category that has courses can't be deleted; hide it instead.
    </p>
@endsection
