@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-eye me-1"></i>Course page</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $timetableErrors = $errors->getBag('timetable');
        $sessionErrors = $errors->getBag('session');
        $weekdays = collect(range(1, 7))->mapWithKeys(fn (int $day): array => [$day => \Carbon\CarbonImmutable::now()->startOfWeek()->addDays($day - 1)->format('l')]);
        $slots = old('slots', $course->timetableSlots->map(fn ($slot): array => [
            'weekday' => (string) $slot->weekday, 'starts_at' => substr((string) $slot->starts_at, 0, 5), 'ends_at' => substr((string) $slot->ends_at, 0, 5), 'room' => (string) $slot->room,
        ])->all());
        $lectures = $course->sections->flatMap->lectures;
        $showSessionForm = $editing !== null || $sessionErrors->any();
    @endphp

    <p class="text-secondary mb-4">
        Choose the university term and your weekly class times; the classes are made for you, leaving out breaks, exam
        weeks and holidays on the term's calendar. Set this up before sending the course for review, so the admin sees
        the whole plan; you can still change it after approval. Call a class off, move it, link its lesson notes, or add a make-up class below.
    </p>

    @if ($canEdit)
        <div class="card mb-4" data-timetable
             x-data="{ slots: @js(array_values($slots)), add() { this.slots.push({ weekday: '', starts_at: '', ends_at: '', room: '' }); }, init() { if (this.slots.length === 0) this.add(); } }">
            <div class="card-header"><h3 class="card-title mb-0">Term and timetable</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('instructor.courses.schedule.timetable', $course) }}">
                    @csrf
                    @method('PUT')
                    <div class="mb-3 col-lg-6">
                        <label for="academic_term_id" class="form-label fw-semibold">Academic term</label>
                        <select id="academic_term_id" name="academic_term_id" @class(['form-select', 'is-invalid' => $timetableErrors->has('academic_term_id')])>
                            <option value="">None: use the course's start and end dates</option>
                            @foreach ($terms as $term)
                                <option value="{{ $term->id }}" @selected((int) old('academic_term_id', $course->academic_term_id) === $term->id)>
                                    {{ $term->name }} ({{ $term->datesLabel() }}){{ $term->isOwnedBy(auth()->user()) ? '' : ' · shared by '.($term->owner?->name ?? 'a member') }}
                                </option>
                            @endforeach
                        </select>
                        <div class="field-error">{{ $timetableErrors->first('academic_term_id') }}</div>
                        <div class="option-help">
                            Enter your university's semester calendar once and reuse it for all your courses that semester.
                            <a href="{{ route('instructor.terms.create', ['course' => $course->slug]) }}"><i class="bi bi-plus-lg"></i> New term</a>
                            @if ($course->academicTerm && auth()->user()->can('update', $course->academicTerm))
                                &middot; <a href="{{ route('instructor.terms.edit', [$course->academicTerm, 'course' => $course->slug]) }}">Edit {{ $course->academicTerm->name }}</a>
                            @endif
                        </div>
                    </div>

                    <div class="fw-semibold mb-2">Weekly classes</div>
                    <template x-for="(slot, index) in slots" :key="index">
                        <div class="row g-2 align-items-start mb-2" data-slot>
                            <div class="col-sm-4 col-lg-3">
                                <label class="visually-hidden" :for="'slot-day-' + index">Day</label>
                                <select class="form-select" :id="'slot-day-' + index" :name="'slots[' + index + '][weekday]'" x-model="slot.weekday">
                                    <option value="">Day</option>
                                    @foreach ($weekdays as $number => $name)
                                        <option value="{{ $number }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6 col-sm-3 col-lg-2">
                                <label class="visually-hidden" :for="'slot-start-' + index">Starts</label>
                                <input type="time" class="form-control" :id="'slot-start-' + index" :name="'slots[' + index + '][starts_at]'" x-model="slot.starts_at">
                            </div>
                            <div class="col-6 col-sm-3 col-lg-2">
                                <label class="visually-hidden" :for="'slot-end-' + index">Ends</label>
                                <input type="time" class="form-control" :id="'slot-end-' + index" :name="'slots[' + index + '][ends_at]'" x-model="slot.ends_at">
                            </div>
                            <div class="col-10 col-sm-10 col-lg-3">
                                <label class="visually-hidden" :for="'slot-room-' + index">Room</label>
                                <input type="text" class="form-control" maxlength="100" placeholder="Room (optional)" :id="'slot-room-' + index" :name="'slots[' + index + '][room]'" x-model="slot.room">
                            </div>
                            <div class="col-2 col-lg-1">
                                <button type="button" class="btn btn-outline-danger" @click="slots.splice(index, 1)" aria-label="Remove this class time"><i class="bi bi-x-lg"></i></button>
                            </div>
                        </div>
                    </template>
                    @foreach (collect($timetableErrors->getMessages())->filter(fn ($messages, $key) => str_starts_with($key, 'slots'))->flatten()->unique() as $message)
                        <div class="field-error">{{ $message }}</div>
                    @endforeach
                    <button type="button" class="btn btn-link btn-sm px-0" @click="add()"><i class="bi bi-plus-lg me-1"></i>Add a class time</button>

                    <div class="mt-3">
                        <button type="submit" class="btn btn-accent">Save and update classes</button>
                        <span class="option-help ms-2">Classes still to come follow the new timetable; past classes stay as they are.</span>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($course->academicTerm && $course->academicTerm->events->isNotEmpty())
        <details class="card mb-4" data-term-calendar>
            <summary class="card-header"><span class="card-title h5">{{ $course->academicTerm->name }} calendar</span> <span class="small text-secondary ms-1">{{ $course->academicTerm->datesLabel() }}</span></summary>
            <ul class="list-group list-group-flush">
                @foreach ($course->academicTerm->events as $event)
                    <li class="list-group-item d-flex flex-wrap gap-2">
                        <span class="text-secondary small text-nowrap" style="min-width: 10rem">{{ $event->datesLabel() }}</span>
                        <span>{{ $event->title }}</span>
                        @if ($event->blocks_classes)
                            <span class="badge bg-label-secondary">No classes</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    @if ($canEdit)
        <div class="card mb-4" id="class-form" x-data="{ open: @js($showSessionForm) }">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h3 class="card-title mb-0">{{ $editing ? 'Edit the class of '.$editing->held_on->format('D j M Y') : 'Make-up class' }}</h3>
                @if ($editing)
                    <a href="{{ route('instructor.courses.schedule', $course) }}" class="small">Cancel</a>
                @else
                    <button type="button" class="btn btn-sm btn-outline-accent" x-show="!open" @click="open = true"><i class="bi bi-plus-lg me-1"></i>Add a make-up class</button>
                @endif
            </div>
            <div class="card-body" x-show="open" @unless ($showSessionForm) x-cloak @endunless>
                <form method="POST" action="{{ $editing ? route('instructor.courses.schedule.sessions.update', [$course, $editing]) : route('instructor.courses.schedule.sessions.store', $course) }}">
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @endif
                    <div class="row g-3">
                        <div class="col-sm-4">
                            <label for="held_on" class="form-label fw-semibold">Date</label>
                            <input type="date" id="held_on" name="held_on" value="{{ old('held_on', $editing?->held_on->toDateString()) }}" @class(['form-control', 'is-invalid' => $sessionErrors->has('held_on')])>
                            <div class="field-error">{{ $sessionErrors->first('held_on') }}</div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <label for="starts_at" class="form-label fw-semibold">Starts</label>
                            <input type="time" id="starts_at" name="starts_at" value="{{ old('starts_at', $editing ? substr((string) $editing->starts_at, 0, 5) : '') }}" @class(['form-control', 'is-invalid' => $sessionErrors->has('starts_at')])>
                            <div class="field-error">{{ $sessionErrors->first('starts_at') }}</div>
                        </div>
                        <div class="col-6 col-sm-4">
                            <label for="ends_at" class="form-label fw-semibold">Ends</label>
                            <input type="time" id="ends_at" name="ends_at" value="{{ old('ends_at', $editing ? substr((string) $editing->ends_at, 0, 5) : '') }}" @class(['form-control', 'is-invalid' => $sessionErrors->has('ends_at')])>
                            <div class="field-error">{{ $sessionErrors->first('ends_at') }}</div>
                        </div>
                        <div class="col-sm-6">
                            <label for="course_lecture_id" class="form-label fw-semibold">Lesson <span class="text-secondary fw-normal">(optional)</span></label>
                            <select id="course_lecture_id" name="course_lecture_id" @class(['form-select', 'is-invalid' => $sessionErrors->has('course_lecture_id')])>
                                <option value="">None</option>
                                @foreach ($course->sections as $section)
                                    <optgroup label="{{ $section->title }}">
                                        @foreach ($section->lectures as $lecture)
                                            <option value="{{ $lecture->id }}" @selected((int) old('course_lecture_id', $editing?->course_lecture_id) === $lecture->id)>{{ $lecture->title }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <div class="field-error">{{ $sessionErrors->first('course_lecture_id') }}</div>
                            <div class="option-help">Students open its notes from the schedule.</div>
                        </div>
                        <div class="col-sm-6">
                            <label for="room" class="form-label fw-semibold">Room <span class="text-secondary fw-normal">(optional)</span></label>
                            <input type="text" id="room" name="room" maxlength="100" value="{{ old('room', $editing?->room) }}" class="form-control">
                        </div>
                        <div class="col-12">
                            <label for="note" class="form-label fw-semibold">Note <span class="text-secondary fw-normal">(optional, shown to students)</span></label>
                            <input type="text" id="note" name="note" maxlength="{{ \App\Models\Course\CourseClassSession::NOTE_MAX }}" value="{{ old('note', $editing?->note) }}"
                                   @class(['form-control', 'is-invalid' => $sessionErrors->has('note')]) placeholder="e.g. Make-up for 15 Oct">
                            <div class="field-error">{{ $sessionErrors->first('note') }}</div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-accent mt-3">{{ $editing ? 'Save class' : 'Add class' }}</button>
                </form>
            </div>
        </div>
    @endif

    @include('courses.partials.class-plan', ['plan' => $plan, 'course' => $course, 'manage' => $canEdit])
@endsection
