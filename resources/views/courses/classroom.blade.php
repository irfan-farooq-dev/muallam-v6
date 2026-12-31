@extends('layouts.app')

@section('title', ($lecture ? $lecture->title.' · ' : '').$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section classroom">
        <div class="container-fluid site-container">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('courses.show', $course)], ['Classroom']]" />
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                <div>
                    <h1 class="h3 mb-1">{{ $course->title }}</h1>
                    <div class="small text-secondary">
                        <x-course-status-badge :course="$course" class="me-1" />
                        with {{ $course->instructor->name }}
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @include('courses.partials.classroom-pages', ['current' => 'lessons'])
                    @if ($canManage)
                        <a href="{{ route('instructor.courses.syllabus', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-list-ol me-1"></i>Edit syllabus</a>
                        <a href="{{ route('instructor.courses.students', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-people me-1"></i>Students</a>
                    @endif
                </div>
            </div>

            @if ($asksForFeedback)
                <div class="alert alert-info d-flex flex-wrap align-items-center gap-2" data-feedback-request>
                    <span class="me-auto"><i class="bi bi-chat-heart me-1"></i><strong>How was this course?</strong> Your instructor sees the answers without names.</span>
                    <a href="{{ route('classroom.feedback', $course) }}" class="btn btn-sm btn-accent">Give feedback</a>
                </div>
            @endif

            <div class="row g-4">
                {{-- Syllabus: every lecture, the open one highlighted. --}}
                <aside class="col-lg-4 col-xxl-3">
                    <nav class="card classroom-syllabus" aria-label="Syllabus">
                        <div class="classroom-syllabus-scroll" tabindex="0" role="group" aria-label="Lessons and activities">
                        @if ($progressSummary)
                            <div class="classroom-progress px-3 pt-3 pb-2" data-classroom-progress>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="fw-semibold">Your progress</span>
                                    <span class="text-secondary">{{ $progressSummary['done'] }} of {{ $progressSummary['total'] }} lessons</span>
                                </div>
                                <div class="progress" role="progressbar" aria-label="Course progress" aria-valuenow="{{ $progressSummary['percent'] }}" aria-valuemin="0" aria-valuemax="100" style="height: 6px">
                                    <div class="progress-bar" style="width: {{ $progressSummary['percent'] }}%"></div>
                                </div>
                                @include('courses.partials.classroom-completion')
                            </div>
                        @endif
                        @forelse ($course->sections as $section)
                            <div class="classroom-section">
                                @php($sectionFiles = $section->files())
                                @if ($course->sections->count() > 1 || $sectionFiles->count() > 1)
                                    <div class="classroom-section-title d-flex align-items-baseline gap-2">
                                        <span class="me-auto">{{ $course->sections->count() > 1 ? $section->title : 'Lessons' }}</span>
                                        @if ($sectionFiles->count() > 1)
                                            <a href="{{ route('classroom.sections.files', [$course, $section]) }}" class="small fw-normal text-nowrap" data-section-files
                                               title="Download all {{ $sectionFiles->count() }} files in one zip ({{ \App\Support\FileSize::readable((int) $sectionFiles->sum('file_size')) }})">
                                                <i class="bi bi-file-earmark-zip me-1" aria-hidden="true"></i>All files<span class="visually-hidden"> of {{ $section->title }} (zip)</span>
                                            </a>
                                        @endif
                                    </div>
                                @endif
                                <ol class="list-unstyled mb-0">
                                    @foreach ($section->lectures as $item)
                                        <li>
                                            <a href="{{ route('classroom.show', [$course, $item]) }}"
                                               @class(['classroom-lecture-link', 'active' => $lecture?->is($item)])
                                               @if ($lecture?->is($item)) aria-current="page" @endif>
                                                @if ($tracksProgress)
                                                    @if ($completedIds->contains($item->id))
                                                        <i class="bi bi-check-circle-fill text-success" title="Done"><span class="visually-hidden">Done:</span></i>
                                                    @else
                                                        <i class="bi bi-circle text-secondary" aria-hidden="true"></i>
                                                    @endif
                                                @elseif ($item->video_url)
                                                    <i class="bi bi-play-circle text-secondary" aria-hidden="true"></i>
                                                @endif
                                                <span class="me-auto">{{ $item->title }}</span>
                                                @if ($item->duration_minutes)
                                                    <small class="text-secondary text-nowrap">{{ $item->duration_minutes }} min</small>
                                                @endif
                                                @if ($item->scheduled_at)
                                                    <small class="text-secondary text-nowrap"><x-local-time :at="$item->scheduled_at" format="date" /></small>
                                                @endif
                                            </a>
                                        </li>
                                    @endforeach
                                    @foreach ($quizzes->where('course_section_id', $section->id) as $quizItem)
                                        <li>@include('courses.partials.classroom-quiz-link', ['quizItem' => $quizItem])</li>
                                    @endforeach
                                </ol>
                            </div>
                        @empty
                            <div class="p-3 text-secondary small">The instructor hasn't added the syllabus yet.</div>
                        @endforelse

                        @foreach ($quizzes->whereNull('course_section_id') as $quizItem)
                            <div class="classroom-section" data-classroom-final-quiz>
                                <div class="classroom-section-title"><i class="bi bi-flag me-1"></i>Final quiz</div>
                                <ol class="list-unstyled mb-0"><li>@include('courses.partials.classroom-quiz-link', ['quizItem' => $quizItem])</li></ol>
                            </div>
                        @endforeach

                        @if ($activities->isNotEmpty())
                            <div class="classroom-section" data-classroom-activities>
                                <div class="classroom-section-title"><i class="bi bi-clipboard-check me-1"></i>Activities</div>
                                <ul class="list-unstyled mb-0">
                                    @foreach ($activities as $item)
                                        @php($mine = $mySubmissions->get($item->id))
                                        <li>
                                            <a href="{{ route('classroom.activities.show', [$course, $item]) }}" class="classroom-lecture-link">
                                                <span class="me-auto">{{ $item->title }}</span>
                                                @if ($mine?->status === \App\Enums\Course\SubmissionStatus::Graded)
                                                    @if ($mine->is_absent)
                                                        <small class="text-danger text-nowrap" @if ($mine->absence_note) title="{{ $mine->absence_note }}" @endif>Absent</small>
                                                    @else
                                                        <small class="text-success text-nowrap">{{ rtrim(rtrim(number_format((float) $mine->obtained_marks, 2), '0'), '.') }}/{{ rtrim(rtrim(number_format((float) $item->total_marks, 2), '0'), '.') }}</small>
                                                    @endif
                                                @elseif ($mine)
                                                    <small class="text-secondary text-nowrap">{{ $mine->status->label() }}</small>
                                                @elseif ($item->due_at)
                                                    <small class="text-secondary text-nowrap">due <x-local-time :at="$item->due_at" format="date" /></small>
                                                @endif
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        </div>
                        @if ($tracksProgress && ($hasAttendance || $showsMarks))
                            <div class="classroom-own">
                                @if ($hasAttendance)
                                    <a href="{{ route('classroom.attendance', $course) }}" class="classroom-own-link" data-my-attendance>
                                        <span class="me-auto"><i class="bi bi-person-check me-1"></i>Your attendance
                                            @if ($myAttendance && $myAttendance['row']['percent'] !== null)
                                                <span class="d-block small fw-normal text-secondary">{{ $myAttendance['row']['presents'] }} of {{ $myAttendance['row']['counted'] }} classes</span>
                                            @endif
                                        </span>
                                        @if ($myAttendance && $myAttendance['row']['percent'] !== null)
                                            <span @class(['text-danger' => $myAttendance['row']['percent'] < 75])>{{ \App\Services\Course\CourseAttendance::percentLabel($myAttendance['row']['percent']) }}%</span>
                                        @endif
                                        <i class="bi bi-chevron-right small text-secondary"></i>
                                    </a>
                                @endif
                                @if ($showsMarks)
                                    <a href="{{ route('classroom.marks', $course) }}" class="classroom-own-link" data-my-marks-link>
                                        <span class="me-auto"><i class="bi bi-award me-1"></i>Your marks</span>
                                        <i class="bi bi-chevron-right small text-secondary"></i>
                                    </a>
                                @endif
                            </div>
                        @endif
                    </nav>
                    @if ($nextClasses->isNotEmpty())
                        <div class="card mt-3" data-next-classes>
                            <div class="card-body">
                                <h2 class="h6 mb-2"><i class="bi bi-calendar-event me-1"></i>Next {{ \Illuminate\Support\Str::plural('class', $nextClasses->count()) }}</h2>
                                <ul class="list-unstyled small mb-2">
                                    @foreach ($nextClasses as $class)
                                        <li class="mb-1">
                                            <span class="fw-semibold">{{ $class->held_on->isToday() ? 'Today' : ($class->held_on->isTomorrow() ? 'Tomorrow' : $class->held_on->format('D j M')) }}</span>, {{ $class->timeLabel() }}
                                            @if ($class->room)
                                                <span class="text-secondary">· {{ $class->room }}</span>
                                            @endif
                                            @if ($class->lecture)
                                                <div><a href="{{ route('classroom.show', [$course, $class->lecture]) }}">{{ $class->lecture->title }}</a></div>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ route('classroom.schedule', $course) }}" class="small">Full schedule</a>
                            </div>
                        </div>
                    @endif
                    @if ($updates->isNotEmpty())
                        <div class="card mt-3">
                            <div class="card-body">
                                <h2 class="h6 mb-2"><i class="bi bi-megaphone me-1"></i>What's new</h2>
                                @include('courses.partials.whats-new', ['updates' => $updates])
                            </div>
                        </div>
                    @endif
                </aside>

                <div class="col-lg-8 col-xxl-9">
                    @if ($lecture === null)
                        <div class="empty-state text-center text-secondary py-5">
                            <i class="bi bi-hourglass-split display-6 d-block mb-3"></i>
                            No lectures yet. You'll find them here as the instructor adds them.
                        </div>
                    @else
                        <article class="card classroom-lecture">
                            <div class="card-body p-4">
                                <div class="d-flex flex-wrap align-items-start gap-2">
                                    <div class="me-auto">
                                        <div class="small text-secondary mb-1">{{ $lecture->section->title }}</div>
                                        <h2 class="h4 mb-3">{{ $lecture->title }}</h2>
                                    </div>
                                    @unless ($canManage)
                                        <a href="{{ route('classroom.questions.index', [$course, 'lecture' => $lecture->id]) }}#ask" class="btn btn-sm btn-link text-secondary"><i class="bi bi-question-circle me-1"></i>Ask about this lesson</a>
                                    @endunless
                                </div>

                                @if ($embedUrl = $lecture->videoEmbedUrl())
                                    <div class="ratio ratio-16x9 mb-4 classroom-video">
                                        <iframe src="{{ $embedUrl }}" title="{{ $lecture->title }}" loading="lazy"
                                                allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                                                referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                                    </div>
                                @endif

                                @if ($lecture->scheduled_at || $lecture->meeting_url)
                                    <div class="classroom-meeting d-flex flex-wrap align-items-center gap-3 p-3 mb-4">
                                        @if ($lecture->scheduled_at)
                                            <span><i class="bi bi-calendar-event me-1"></i><x-local-time :at="$lecture->scheduled_at" /></span>
                                        @endif
                                        @if ($lecture->meeting_url)
                                            <a href="{{ $lecture->meeting_url }}" target="_blank" rel="noopener nofollow" class="btn btn-accent ms-auto">
                                                <i class="bi bi-camera-video me-1"></i>Join the class
                                            </a>
                                        @endif
                                    </div>
                                @endif

                                @if ($lecture->summary)
                                    <p class="mb-4">{!! nl2br(e($lecture->summary)) !!}</p>
                                @endif

                                @if ($lecture->materials->isNotEmpty())
                                    <h3 class="h6 text-uppercase text-secondary">Materials</h3>
                                    <ul class="list-unstyled mb-4 classroom-materials">
                                        @foreach ($lecture->materials as $material)
                                            <li class="py-1">
                                                @if ($material->kind === \App\Enums\Course\MaterialKind::Link)
                                                    <i class="bi bi-link-45deg me-1"></i><a href="{{ $material->url }}" target="_blank" rel="noopener nofollow">{{ $material->title }}</a>
                                                @else
                                                    <i class="bi bi-file-earmark-arrow-down me-1"></i><a href="{{ route('courses.materials.download', [$course, $lecture, $material]) }}">{{ $material->title }}</a>
                                                    <span class="small text-secondary">{{ \App\Support\FileSize::readable((int) $material->file_size) }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                {{-- The linked post, shown in full (approved students may read it even if it is private or restricted). --}}
                                @if ($lecture->post && Gate::allows('view', $lecture->post))
                                    <div class="classroom-reading border-top pt-4">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                            <h3 class="h5 mb-0"><i class="bi bi-journal-text me-1"></i>{{ $lecture->post->title }}</h3>
                                            <a href="{{ route('posts.show', $lecture->post) }}" class="small" target="_blank">Open as a post</a>
                                        </div>
                                        <div class="post-content">{!! $lecture->post->body !!}</div>
                                    </div>
                                @endif

                                @if ($lecture->summary === null && $lecture->materials->isEmpty() && ! $lecture->post && ! $lecture->meeting_url && ! $lecture->scheduled_at && ! $lecture->video_url)
                                    <p class="text-secondary mb-0">Nothing here yet. The instructor will add the details.</p>
                                @endif
                            </div>
                            @if ($tracksProgress)
                                <div class="card-footer classroom-lecture-footer d-flex flex-wrap align-items-center justify-content-between gap-2 px-4 py-3">
                                    @if ($completedIds->contains($lecture->id))
                                        <span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>You've finished this lesson</span>
                                        <form method="POST" action="{{ route('classroom.lectures.incomplete', [$course, $lecture]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-link btn-sm text-secondary">Mark as not done</button>
                                        </form>
                                    @else
                                        <span class="text-secondary small">Finished this lesson? Mark it done to track your progress.</span>
                                        <form method="POST" action="{{ route('classroom.lectures.complete', [$course, $lecture]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-accent"><i class="bi bi-check2-circle me-1"></i>Mark as done{{ $next ? ' and continue' : '' }}</button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </article>

                        <div class="d-flex justify-content-between gap-2 mt-3">
                            @if ($previous)
                                <a href="{{ route('classroom.show', [$course, $previous]) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ \Illuminate\Support\Str::limit($previous->title, 40) }}</a>
                            @else
                                <span></span>
                            @endif
                            @if ($next)
                                <a href="{{ route('classroom.show', [$course, $next]) }}" class="btn btn-outline-secondary">{{ \Illuminate\Support\Str::limit($next->title, 40) }}<i class="bi bi-arrow-right ms-1"></i></a>
                            @endif
                        </div>
                    @endif

                    @can('leave', $course)
                        <form method="POST" action="{{ route('courses.leave', $course) }}" class="text-end mt-4"
                              data-confirm="Leave this course? You will lose access to the classroom.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-link btn-sm text-danger"><i class="bi bi-box-arrow-right me-1"></i>Leave the course</button>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    </section>
@endsection
