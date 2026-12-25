@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-eye me-1"></i>Course page</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    <p class="text-secondary mb-4">
        Tell students what's new: lessons you added, mistakes you fixed, or an announcement. Updates are shown under
        "What's new" on the course page and in the classroom.
        @if ($course->content_updated_at)
            The syllabus was last changed <x-local-time :at="$course->content_updated_at" format="date" />.
        @endif
    </p>

    @if ($canEdit)
        <div class="card mb-4" id="update-form">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h3 class="card-title mb-0">{{ $editing ? 'Edit the update' : 'Post an update' }}</h3>
                @if ($editing)
                    <a href="{{ route('instructor.courses.updates.index', $course) }}" class="small">Cancel</a>
                @endif
            </div>
            <div class="card-body">
                <form method="POST" action="{{ $editing ? route('instructor.courses.updates.update', [$course, $editing]) : route('instructor.courses.updates.store', $course) }}">
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @endif
                    <div class="mb-3">
                        <label for="update-title" class="form-label fw-semibold">Title</label>
                        <input type="text" id="update-title" name="title" maxlength="{{ \App\Http\Requests\Course\SaveCourseUpdateRequest::TITLE_MAX }}" required
                               value="{{ old('title', $editing?->title) }}" placeholder="e.g. Two new lessons on joins"
                               @class(['form-control', 'is-invalid' => $errors->has('title')])>
                        <div class="field-error">{{ $errors->first('title') }}</div>
                    </div>
                    <div class="mb-3">
                        <label for="update-body" class="form-label fw-semibold">What's new</label>
                        <textarea id="update-body" name="body" rows="5" maxlength="{{ \App\Http\Requests\Course\SaveCourseUpdateRequest::BODY_MAX }}" required
                                  @class(['form-control', 'is-invalid' => $errors->has('body')])>{{ old('body', $editing?->body) }}</textarea>
                        <div class="field-error">{{ $errors->first('body') }}</div>
                    </div>
                    @unless ($editing)
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="notify_students" name="notify_students" value="1" @checked(old('notify_students', true))>
                            <label class="form-check-label" for="notify_students">Notify my enrolled students</label>
                        </div>
                    @endunless
                    <button type="submit" class="btn btn-accent"><i class="bi {{ $editing ? 'bi-check-lg' : 'bi-megaphone' }} me-1"></i>{{ $editing ? 'Save' : 'Post the update' }}</button>
                </form>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0">Posted updates <span class="badge bg-label-secondary ms-1">{{ $updates->count() }}</span></h3></div>
        @if ($updates->isEmpty())
            <div class="card-body text-secondary small">No updates yet.</div>
        @else
            <div class="list-group list-group-flush">
                @foreach ($updates as $item)
                    <div @class(['list-group-item px-4 py-3', 'bg-body-tertiary' => $editing?->is($item)]) data-course-update="{{ $item->id }}">
                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div class="me-auto" style="min-width: 0;">
                                <div class="fw-semibold">{{ $item->title }}</div>
                                <div class="small text-secondary"><x-local-time :at="$item->created_at" format="date" />@if ($item->updated_at->gt($item->created_at->copy()->addMinute())) &middot; edited @endif</div>
                            </div>
                            @if ($canEdit)
                                <a href="{{ route('instructor.courses.updates.index', [$course, 'edit' => $item->id]) }}#update-form" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i><span class="visually-hidden">Edit {{ $item->title }}</span></a>
                                <form method="POST" action="{{ route('instructor.courses.updates.destroy', [$course, $item]) }}" data-confirm="Delete this update?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i><span class="visually-hidden">Delete {{ $item->title }}</span></button>
                                </form>
                            @endif
                        </div>
                        <div class="small mt-2">{!! nl2br(e($item->body)) !!}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
