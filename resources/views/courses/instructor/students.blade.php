@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('classroom.show', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-door-open me-1"></i>Classroom</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @php
        $status = $course->status;
        $minimumReached = $approvedCount >= $course->min_students;
        $startPassed = $course->start_date?->isPast() ?? false;
        $canChange = auth()->user()->can('update', $course);
    @endphp

    @include('courses.instructor.partials.tabs', ['course' => $course])

    {{-- Where the course is in its life, and the next step. --}}
    <div class="card mb-4" data-course-progress>
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="me-auto">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <x-course-status-badge :course="$course" />
                        <span class="fw-semibold">{{ $approvedCount }} {{ \Illuminate\Support\Str::plural('student', $approvedCount) }} enrolled</span>
                        @unless ($course->isSelfPaced())
                            <span class="text-secondary small">(classes start with {{ $course->min_students }}{{ $course->max_students ? ', at most '.$course->max_students : '' }})</span>
                        @endunless
                    </div>
                    @if ($course->isSelfPaced())
                        <div class="small text-secondary">
                            Self-paced: students join while the course is open and learn at their own pace.
                            @if ($status === \App\Enums\Course\CourseStatus::Completed)
                                It is closed to new students; enrolled students keep their access.
                            @endif
                        </div>
                    @else
                    <div class="small text-secondary">
                        {{ $startPassed ? 'Started' : 'Starts' }} {{ $course->start_date?->format('j M Y') ?? '(no date set)' }}{{ $course->end_date ? ', ends '.$course->end_date->format('j M Y') : '' }}.
                        @if ($course->allows_late_joining)
                            Students can join after classes start.
                        @endif
                        {{-- A course that began elsewhere (late joining on) just waits for its students; no warning. --}}
                        @if ($status === \App\Enums\Course\CourseStatus::Enrolling && ! $minimumReached && $startPassed && ! $course->allows_late_joining)
                            <span class="text-danger fw-semibold">The start date has passed without enough students: move the date (in Details), lower the minimum, or cancel the course.</span>
                        @elseif ($status === \App\Enums\Course\CourseStatus::Enrolling && ! $minimumReached)
                            {{ $course->min_students - $approvedCount }} more needed before classes can start.
                        @endif
                    </div>
                    @endif
                </div>

                @if ($canChange && $course->isSelfPaced())
                    @if (in_array($status, [\App\Enums\Course\CourseStatus::Enrolling, \App\Enums\Course\CourseStatus::InProgress], true))
                        <form method="POST" action="{{ route('instructor.courses.complete', $course) }}" data-confirm="Close the course to new students? Enrolled students keep their access.">
                            @csrf
                            <button type="submit" class="btn btn-outline-accent"><i class="bi bi-door-closed me-1"></i>Close to new students</button>
                        </form>
                    @endif
                @elseif ($canChange)
                    @if ($status === \App\Enums\Course\CourseStatus::Enrolling)
                        <form method="POST" action="{{ route('instructor.courses.start', $course) }}">
                            @csrf
                            <button type="submit" class="btn btn-accent" @disabled(! $minimumReached)
                                    title="{{ $minimumReached ? 'Tell your students classes have started' : 'Needs '.$course->min_students.' enrolled students' }}">
                                <i class="bi bi-play-circle me-1"></i>Start classes
                            </button>
                        </form>
                    @elseif ($status === \App\Enums\Course\CourseStatus::InProgress)
                        <form method="POST" action="{{ route('instructor.courses.complete', $course) }}" data-confirm="Mark the course as completed?{{ $course->gives_certificates ? ' Students who passed the required quizzes get their certificates.' : '' }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-accent"><i class="bi bi-flag me-1"></i>Mark as completed</button>
                        </form>
                    @endif
                @endif
            </div>

            @if ($canChange && in_array($status, [\App\Enums\Course\CourseStatus::Enrolling, \App\Enums\Course\CourseStatus::InProgress], true))
                <div x-data="{ cancelling: @js($errors->has('reason')) }" class="mt-3">
                    <button type="button" class="btn btn-sm btn-link text-danger px-0" x-show="!cancelling" @click="cancelling = true">
                        <i class="bi bi-x-circle me-1"></i>Cancel the course
                    </button>
                    <form method="POST" action="{{ route('instructor.courses.cancel', $course) }}" class="border border-danger-subtle rounded p-3 bg-light" x-show="cancelling" x-cloak
                          data-confirm="Cancel this course for everyone? This cannot be undone.">
                        @csrf
                        <label for="reason" class="form-label small fw-semibold">Why is it cancelled? Every enrolled student and pending request gets this message.</label>
                        <textarea id="reason" name="reason" rows="3" maxlength="1000" @class(['form-control', 'is-invalid' => $errors->has('reason')])
                                  placeholder="e.g. Not enough students enrolled this time. Anyone who paid will be refunded within a week.">{{ old('reason') }}</textarea>
                        <div class="field-error">{{ $errors->first('reason') }}</div>
                        <div class="mt-2 d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-danger">Cancel the course</button>
                            <button type="button" class="btn btn-sm btn-link text-secondary" @click="cancelling = false">Keep it</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>

    {{-- Invite-only: the link and code the instructor sends to their students. --}}
    @if ($course->isInviteOnly())
        <div class="card mb-4" id="join-link" x-data="{ copied: '' }">
            <div class="card-header"><h3 class="card-title mb-0"><i class="bi bi-key me-1"></i>Join link for your students</h3></div>
            <div class="card-body">
                <p class="small text-secondary">This course is invite only: it isn't in the public course list. Send your students this link (it fills in the code), or the code itself.</p>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <code class="text-break" data-join-url>{{ $course->joinUrl() }}</code>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="copyText(@js($course->joinUrl())); copied = 'link'; setTimeout(() => copied = '', 1500)">
                        <i class="bi" :class="copied === 'link' ? 'bi-check2' : 'bi-clipboard'"></i> <span x-text="copied === 'link' ? 'Copied' : 'Copy link'">Copy link</span>
                    </button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                    <span class="small text-secondary">Join code:</span>
                    <strong class="font-monospace" data-join-code>{{ $course->join_code }}</strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="copyText(@js($course->join_code)); copied = 'code'; setTimeout(() => copied = '', 1500)">
                        <i class="bi" :class="copied === 'code' ? 'bi-check2' : 'bi-clipboard'"></i> <span x-text="copied === 'code' ? 'Copied' : 'Copy code'">Copy code</span>
                    </button>
                    @if ($canChange)
                        <a href="{{ route('instructor.courses.edit', $course) }}#dates-and-joining" class="small ms-1">Change it</a>
                    @endif
                </div>
                @if (! $course->acceptsEnrollments())
                    <div class="small text-warning-emphasis mt-2"><i class="bi bi-exclamation-triangle me-1"></i>Students can't join right now: {{ $status === \App\Enums\Course\CourseStatus::InProgress ? 'classes have started and late joining is off.' : 'the course is not open for enrolment.' }}</div>
                @endif
            </div>
        </div>
    @endif

    <div class="card mb-4" id="pending">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h3 class="card-title mb-0">Waiting for approval <span class="badge bg-label-warning ms-1">{{ $pending->count() }}</span></h3>
            @unless ($course->is_free)
                <small class="text-secondary">Check each payment before approving. Price: {{ $course->priceLabel() }}</small>
            @endunless
        </div>
        @if ($pending->isEmpty())
            <div class="card-body text-secondary small">No requests waiting.</div>
        @else
            <div class="list-group list-group-flush">
                @foreach ($pending as $enrollment)
                    <div class="list-group-item px-4 py-3" x-data="{ rejecting: false }">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <x-user-avatar :user="$enrollment->user" :size="36" />
                            <div class="me-auto" style="min-width: 0;">
                                <div class="fw-semibold">{{ $enrollment->user->name }}</div>
                                <div class="small text-secondary">
                                    {{ $enrollment->user->email }} &middot; asked <x-local-time :at="$enrollment->created_at" relative />
                                </div>
                                @if ($enrollment->payment_reference)
                                    <div class="small mt-1"><span class="text-secondary">Payment reference:</span> <strong>{{ $enrollment->payment_reference }}</strong></div>
                                @endif
                                @if ($enrollment->payment_proof_path)
                                    <a href="{{ route('instructor.courses.students.proof', [$course, $enrollment]) }}" class="small"><i class="bi bi-receipt me-1"></i>Open the receipt</a>
                                @endif
                            </div>
                            @if ($canChange)
                                <form method="POST" action="{{ route('instructor.courses.students.approve', [$course, $enrollment]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i>Approve</button>
                                </form>
                                <button type="button" class="btn btn-sm btn-outline-danger" @click="rejecting = !rejecting">Turn down</button>
                            @endif
                        </div>
                        @if ($canChange)
                            {{-- x-show sits on the form, the flex layout on an inner div: d-flex's !important would beat x-show. --}}
                            <form method="POST" action="{{ route('instructor.courses.students.reject', [$course, $enrollment]) }}" class="mt-2" x-show="rejecting" x-cloak>
                                <div class="d-flex flex-wrap gap-2">
                                @csrf
                                <input type="text" name="note" maxlength="1000" class="form-control form-control-sm" style="flex: 1 1 260px;"
                                       placeholder="Note for the student (optional), e.g. payment not received" aria-label="Note for {{ $enrollment->user->name }}">
                                <button type="submit" class="btn btn-sm btn-danger">Turn down</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2" id="enrolled">
            <h3 class="card-title mb-0">Enrolled students <span class="badge bg-label-success ms-1">{{ $approved->count() }}</span></h3>
            @if ($approved->count() > 1)
                <div class="d-flex align-items-center gap-2 small" data-sort-students>
                    <span class="text-secondary">Sort by</span>
                    <div class="btn-group btn-group-sm">
                        @foreach ($sorts as $key => $label)
                            <a href="{{ route('instructor.courses.students', [$course, 'sort' => $key]) }}#enrolled" @class(['btn', 'btn-accent' => $sort === $key, 'btn-outline-accent' => $sort !== $key])
                               @if ($sort === $key) aria-current="true" @endif>{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
        @if ($approved->isEmpty())
            <div class="card-body text-secondary small">Nobody is enrolled yet. Share the course page: {{ route('courses.show', $course) }}</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Email</th>
                            <th>Enrolled</th>
                            <th>Progress</th>
                            <th>Finished</th>
                            @unless ($course->is_free)
                                <th class="text-end">Paid</th>
                            @endunless
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $droppedIds = $course->droppedUserIds();
                        @endphp
                        @foreach ($approved as $enrollment)
                            <tr @class(['row-dropped' => in_array($enrollment->user_id, $droppedIds, true)])>
                                <td><div class="d-flex align-items-center gap-2"><x-user-avatar :user="$enrollment->user" :size="28" />{{ $enrollment->user->name }}@if (in_array($enrollment->user_id, $droppedIds, true)) <span class="badge badge-dropped">Dropped</span>@endif</div></td>
                                <td class="small">{{ $enrollment->user->email }}</td>
                                <td class="small">@if ($enrollment->approved_at)<x-local-time :at="$enrollment->approved_at" format="date" />@endif</td>
                                <td class="small" style="min-width: 140px">
                                    @php($summary = $progress[$enrollment->id] ?? null)
                                    @if ($summary && $summary['total'] > 0)
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" role="progressbar" aria-label="Progress of {{ $enrollment->user->name }}" aria-valuenow="{{ $summary['percent'] }}" aria-valuemin="0" aria-valuemax="100" style="height: 6px">
                                                <div class="progress-bar" style="width: {{ $summary['percent'] }}%"></div>
                                            </div>
                                            <span class="text-secondary text-nowrap">{{ $summary['done'] }}/{{ $summary['total'] }}</span>
                                        </div>
                                        @if ($enrollment->last_studied_at)
                                            <div class="text-secondary">Last active <x-local-time :at="$enrollment->last_studied_at" relative /></div>
                                        @endif
                                    @else
                                        <span class="text-secondary">—</span>
                                    @endif
                                </td>
                                <td class="small" style="min-width: 190px" data-completion="{{ $enrollment->id }}">
                                    @php($needs = $requirements[$enrollment->id] ?? null)
                                    @php($certificate = $enrollment->certificate)
                                    @if ($enrollment->completed_at)
                                        <div class="text-success"><i class="bi bi-trophy-fill me-1"></i><x-local-time :at="$enrollment->completed_at" format="date" /></div>
                                        @if ($certificate && ! $certificate->isRevoked())
                                            <a href="{{ route('certificates.show', $certificate->code) }}" class="d-block">Certificate {{ $certificate->code }}</a>
                                        @endif
                                    @else
                                        @if ($certificate?->isRevoked())
                                            <div class="text-danger">Certificate withdrawn</div>
                                        @endif
                                        @if ($needs && $needs['quizzes_required'])
                                            <div class="text-secondary">{{ $needs['quizzes_passed'] }}/{{ $needs['quizzes_required'] }} required quizzes passed</div>
                                        @endif
                                    @endif
                                    @if ($canChange)
                                        @if ($enrollment->completed_at)
                                            <div x-data="{ open: false }">
                                                <button type="button" class="btn btn-link btn-sm text-danger p-0" @click="open = !open">Withdraw</button>
                                                <form method="POST" action="{{ route('instructor.courses.students.withdraw', [$course, $enrollment]) }}" class="mt-1" x-show="open" x-cloak
                                                      data-confirm="Take back {{ $enrollment->user->name }}'s completion? Their certificate will show as no longer valid.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="text" name="reason" maxlength="500" class="form-control form-control-sm mb-1" placeholder="Reason (optional, shown on the check page)" aria-label="Reason for withdrawing">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Withdraw</button>
                                                </form>
                                            </div>
                                        @else
                                            <form method="POST" action="{{ route('instructor.courses.students.complete', [$course, $enrollment]) }}"
                                                  data-confirm="Mark {{ $enrollment->user->name }} as having finished the course?{{ $course->gives_certificates ? ' They get a certificate.' : '' }}" data-confirm-tone="primary">
                                                @csrf
                                                <button type="submit" class="btn btn-link btn-sm p-0">{{ $course->gives_certificates ? ($certificate ? 'Issue the certificate again' : 'Mark as finished and issue a certificate') : 'Mark as finished' }}</button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                                @unless ($course->is_free)
                                    <td class="text-end small">{{ $enrollment->currency }} {{ number_format((float) $enrollment->fee_paid, 2) }}</td>
                                @endunless
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($others->isNotEmpty())
        <div class="card">
            <div class="card-header"><h3 class="card-title mb-0">Left, turned down or cancelled</h3></div>
            <div class="list-group list-group-flush">
                @foreach ($others as $enrollment)
                    <div class="list-group-item px-4 py-2 d-flex flex-wrap align-items-center gap-2 small">
                        <span class="me-auto">{{ $enrollment->user->name }}</span>
                        <span class="badge bg-label-secondary">{{ $enrollment->status->label() }}</span>
                        @if ($enrollment->note)
                            <span class="text-secondary w-100">{{ $enrollment->note }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
@endsection
