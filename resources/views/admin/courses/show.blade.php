@extends('admin.layouts.app')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('admin.courses.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1"></i>All courses</a>
@endsection

@section('content')
    @php
        $status = $course->status;
        $canApprove = in_array($status, [\App\Enums\Course\CourseStatus::PendingReview, \App\Enums\Course\CourseStatus::Draft], true);
    @endphp

    @if ($pendingChange)
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" data-pending-change>
            <span><i class="bx bx-edit-alt me-1"></i>The instructor asked to change this course's details.</span>
            <a href="{{ route('admin.course-changes.index') }}" class="btn btn-sm btn-warning">Review the request</a>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card mb-4">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <x-course-status-badge :course="$course" />
                        @if ($course->code)
                            <span class="badge bg-label-secondary">{{ $course->code }}</span>
                        @endif
                        <span class="badge bg-label-primary">{{ $course->category?->name ?? 'No category' }}</span>
                        @if ($course->is_featured)
                            <span class="badge bg-label-warning"><i class="bx bxs-star me-1"></i>Featured</span>
                        @endif
                    </div>

                    @if ($course->thumbnailUrl())
                        <img src="{{ $course->thumbnailUrl() }}" alt="" class="img-fluid rounded mb-3" style="max-height: 260px; object-fit: cover; width: 100%;">
                    @endif

                    <h5 class="mb-1">Summary</h5>
                    <p class="mb-4">{{ $course->summary ?: '—' }}</p>

                    @unless ($course->is_free)
                        <h5 class="mb-1">How students pay</h5>
                        <div class="mb-4">{!! $course->payment_instructions ? nl2br(e($course->payment_instructions)) : '—' !!}</div>
                    @endunless

                    <h5 class="mb-1">Description</h5>
                    <div class="mb-0" style="white-space: normal;">{!! $course->description ? nl2br(e($course->description)) : '—' !!}</div>
                </div>
            </div>

            @if ($course->review_note)
                <div class="alert alert-warning">
                    <div class="fw-semibold mb-1">Last note sent to the instructor</div>
                    {!! nl2br(e($course->review_note)) !!}
                </div>
            @endif
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-body small">
                    <div class="d-flex justify-content-between py-1"><span>Instructor</span><strong>{{ $course->instructor->name }}</strong></div>
                    <div class="d-flex justify-content-between py-1"><span>Price</span><strong>{{ $course->priceLabel() }}</strong></div>
                    <div class="d-flex justify-content-between py-1"><span>Format</span><strong>{{ $course->delivery_mode->label() }}</strong></div>
                    @unless ($course->isSelfPaced())
                        <div class="d-flex justify-content-between py-1"><span>Starts</span><strong>{{ $course->start_date?->format('j M Y') ?? 'Not set' }}</strong></div>
                    @endunless
                    @if ($course->end_date)
                        <div class="d-flex justify-content-between py-1"><span>Ends</span><strong>{{ $course->end_date->format('j M Y') }}</strong></div>
                    @endif
                    <div class="d-flex justify-content-between py-1"><span>Joining</span><strong>{{ $course->isInviteOnly() ? 'Invite only (join code)' : 'Open' }}{{ $course->allows_late_joining ? ', also after the start' : '' }}</strong></div>
                    @if ($course->classDetailsLabel())
                        <div class="d-flex justify-content-between gap-3 py-1"><span>Class</span><strong class="text-end">{{ $course->classDetailsLabel() }}</strong></div>
                    @endif
                    @if ($course->duplicatedFrom)
                        <div class="d-flex justify-content-between gap-3 py-1"><span>Copied from</span><a class="text-end" href="{{ route('admin.courses.show', $course->duplicatedFrom) }}">{{ $course->duplicatedFrom->title }}</a></div>
                    @endif
                    <div class="d-flex justify-content-between py-1"><span>Students</span><strong>{{ $course->students_count }}@unless ($course->isSelfPaced()) (min {{ $course->min_students }}{{ $course->max_students ? ', max '.$course->max_students : '' }})@endunless</strong></div>
                    @if ($course->students_count > 0)
                        <div class="text-end pb-1"><a href="{{ route('admin.users.index', ['course' => $course->id, 'sort' => 'email']) }}">List the students</a></div>
                    @endif
                    <div class="d-flex justify-content-between py-1"><span>Created</span><strong><x-local-time :at="$course->created_at" format="date" /></strong></div>
                    @if ($course->approved_at)
                        <div class="d-flex justify-content-between py-1"><span>Approved</span><strong><x-local-time :at="$course->approved_at" format="date" />{{ $course->approvedBy ? ' by '.$course->approvedBy->name : '' }}</strong></div>
                    @endif
                    <div class="mt-3 d-flex flex-wrap gap-2">
                        <a href="{{ route('courses.show', $course) }}" class="btn btn-sm btn-outline-secondary" target="_blank"><i class="bx bx-show me-1"></i>Course page</a>
                        @unless ($course->isTaughtBy(auth()->user()))
                            <a href="{{ route('admin.courses.feedback', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-comment-detail me-1"></i>Feedback</a>
                        @endunless
                        @can('update', $course)
                            <a href="{{ route('instructor.courses.edit', $course) }}" class="btn btn-sm btn-outline-primary"><i class="bx bx-edit-alt me-1"></i>Edit</a>
                        @endcan
                    </div>
                </div>
            </div>

            @unless ($course->isSelfPaced())
                <div class="card mb-4" data-class-schedule>
                    <div class="card-header"><h5 class="mb-0">Class schedule</h5></div>
                    <div class="card-body small">
                        @if ($schedule['classes'] === 0 && $course->timetableSlots->isEmpty())
                            <div class="text-muted">No timetable yet.</div>
                        @else
                            @if ($course->academicTerm)
                                <div class="d-flex justify-content-between gap-3 py-1"><span>Term</span><strong class="text-end">{{ $course->academicTerm->name }}<div class="fw-normal text-muted">{{ $course->academicTerm->datesLabel() }}</div></strong></div>
                            @endif
                            @if ($course->timetableSlots->isNotEmpty())
                                <div class="d-flex justify-content-between gap-3 py-1"><span>Weekly</span><strong class="text-end">{!! $course->timetableSlots->map(fn ($slot) => e($slot->label()))->implode('<br>') !!}</strong></div>
                            @endif
                            <div class="d-flex justify-content-between py-1"><span>Classes</span><strong>{{ $schedule['classes'] }}{{ $schedule['cancelled'] ? ' ('.$schedule['cancelled'].' called off)' : '' }}</strong></div>
                            <a href="{{ route('classroom.schedule', $course) }}" class="btn btn-sm btn-outline-secondary mt-2" target="_blank"><i class="bx bx-calendar me-1"></i>Full schedule</a>
                        @endif
                    </div>
                </div>
            @endunless

            @if ($canApprove)
                <div class="card mb-4" data-review-actions>
                    <div class="card-header"><h5 class="mb-0">Review</h5></div>
                    <div class="card-body">
                        @if ($missing !== [])
                            <div class="alert alert-light border small">
                                <div class="fw-semibold mb-1">Still missing:</div>
                                <ul class="mb-0">
                                    @foreach ($missing as $item)
                                        <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('admin.courses.approve', $course) }}" class="mb-3">
                            @csrf
                            <button type="submit" class="btn btn-success w-100"><i class="bx bx-check me-1"></i>Approve and list it</button>
                        </form>

                        @if ($status === \App\Enums\Course\CourseStatus::PendingReview)
                            <form method="POST" action="{{ route('admin.courses.send-back', $course) }}">
                                @csrf
                                <label for="review_note" class="form-label small">Or send it back with a note</label>
                                <textarea id="review_note" name="review_note" rows="4" maxlength="2000"
                                          @class(['form-control', 'is-invalid' => $errors->has('review_note')])
                                          placeholder="What should the instructor change?">{{ old('review_note') }}</textarea>
                                <div class="invalid-feedback">{{ $errors->first('review_note') }}</div>
                                <button type="submit" class="btn btn-outline-warning w-100 mt-2"><i class="bx bx-undo me-1"></i>Send back to the instructor</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card">
                <div class="card-body d-grid gap-2">
                    @if ($course->isListed())
                        <form method="POST" action="{{ route('admin.courses.feature', $course) }}" class="d-grid">
                            @csrf
                            <input type="hidden" name="is_featured" value="{{ $course->is_featured ? 0 : 1 }}">
                            <button type="submit" class="btn btn-outline-warning"><i class="bx {{ $course->is_featured ? 'bx-star' : 'bxs-star' }} me-1"></i>{{ $course->is_featured ? 'Stop featuring' : 'Feature it' }}</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.courses.archive', $course) }}" class="d-grid"
                          @if ($status !== \App\Enums\Course\CourseStatus::Archived) data-confirm="Archive this course? It will be hidden from the site and frozen for its instructor." @endif>
                        @csrf
                        <input type="hidden" name="archived" value="{{ $status === \App\Enums\Course\CourseStatus::Archived ? 0 : 1 }}">
                        <button type="submit" class="btn btn-outline-secondary">
                            <i class="bx {{ $status === \App\Enums\Course\CourseStatus::Archived ? 'bx-reset' : 'bx-archive-in' }} me-1"></i>{{ $status === \App\Enums\Course\CourseStatus::Archived ? 'Restore' : 'Archive' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
