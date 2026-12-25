@extends('layouts.member')

@section('title', $term->exists ? $term->name : 'New academic term')

@section('page_actions')
    @if ($backTo)
        <a href="{{ route('instructor.courses.schedule', $backTo) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to {{ $backTo->title }} schedule</a>
    @endif
    <a href="{{ route('instructor.terms.index') }}" class="btn btn-link text-secondary"><i class="bi bi-calendar3 me-1"></i>All terms</a>
@endsection

@section('member_content')
    @php
        $eventErrors = $errors->getBag('event');
        $courseParam = $backTo ? ['course' => $backTo->slug] : [];
    @endphp

    @if ($term->exists && ! $term->isOwnedBy(auth()->user()))
        <div class="alert alert-warning"><i class="bi bi-shield-exclamation me-1"></i>You are editing {{ $term->owner?->name ?? 'a member' }}'s term as an admin.</div>
    @endif

    <p class="text-secondary">
        Copy the dates from your university's academic calendar once, then pick this term on the Schedule tab of each
        course you teach that semester. Classes on days marked "No classes" are called off automatically.
    </p>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title mb-0">Term</h3></div>
                <div class="card-body">
                    <form method="POST" novalidate action="{{ $term->exists ? route('instructor.terms.update', [$term, ...$courseParam]) : route('instructor.terms.store', $courseParam) }}">
                        @csrf
                        @if ($term->exists)
                            @method('PUT')
                        @endif
                        <div class="mb-3">
                            <label for="name" class="form-label fw-semibold">Name</label>
                            <input type="text" id="name" name="name" maxlength="150" required value="{{ old('name', $term->name) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('name')]) placeholder="e.g. PU FCIT Fall 2026">
                            <div class="field-error">{{ $errors->first('name') }}</div>
                        </div>
                        <div class="mb-3">
                            <label for="institution" class="form-label fw-semibold">Institution <span class="text-secondary fw-normal">(optional)</span></label>
                            <input type="text" id="institution" name="institution" maxlength="150" value="{{ old('institution', $term->institution) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('institution')]) placeholder="e.g. Punjab University, FCIT">
                            <div class="field-error">{{ $errors->first('institution') }}</div>
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label for="classes_start_on" class="form-label fw-semibold">Classes start</label>
                                <input type="date" id="classes_start_on" name="classes_start_on" required value="{{ old('classes_start_on', $term->classes_start_on?->toDateString()) }}"
                                       @class(['form-control', 'is-invalid' => $errors->has('classes_start_on')])>
                                <div class="field-error">{{ $errors->first('classes_start_on') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label for="classes_end_on" class="form-label fw-semibold">Classes end</label>
                                <input type="date" id="classes_end_on" name="classes_end_on" required value="{{ old('classes_end_on', $term->classes_end_on?->toDateString()) }}"
                                       @class(['form-control', 'is-invalid' => $errors->has('classes_end_on')])>
                                <div class="field-error">{{ $errors->first('classes_end_on') }}</div>
                            </div>
                        </div>
                        <div class="option-help mt-1">The last teaching day, before the final exams.</div>
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_shared" name="is_shared" value="1" @checked(old('is_shared', $term->is_shared))>
                            <label class="form-check-label" for="is_shared">Share with other instructors</label>
                        </div>
                        <p class="option-help">Colleagues teaching the same semester can pick it for their courses; only you can change it.</p>
                        <button type="submit" class="btn btn-accent">{{ $term->exists ? 'Save term' : 'Add term' }}</button>
                    </form>
                    @if ($term->exists)
                        <div class="small text-secondary mt-3">{{ trans_choice('{0} No course follows this term yet.|{1} 1 course follows this term.|[2,*] :count courses follow this term.', $term->courses_count) }}</div>
                    @endif
                </div>
            </div>
        </div>

        @if ($term->exists)
            <div class="col-lg-7">
                <div class="card mb-4" id="event-form" x-data="{ kind: @js(old('kind', $editing?->kind->value ?? 'holiday')), blocks: @js((bool) old('blocks_classes', $editing?->blocks_classes ?? true)),
                                                  blockingKinds: @js(collect(\App\Enums\Course\AcademicEventKind::cases())->filter->blocksClassesByDefault()->map->value->values()) }">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <h3 class="card-title mb-0">{{ $editing ? 'Edit calendar entry' : 'Add to the calendar' }}</h3>
                        @if ($editing)
                            <a href="{{ route('instructor.terms.edit', [$term, ...$courseParam]) }}" class="small">Cancel</a>
                        @endif
                    </div>
                    <div class="card-body">
                        <form method="POST" novalidate action="{{ $editing ? route('instructor.terms.events.update', [$term, $editing, ...$courseParam]) : route('instructor.terms.events.store', [$term, ...$courseParam]) }}" data-event-form>
                            @csrf
                            @if ($editing)
                                @method('PUT')
                            @endif
                            <div class="row g-3">
                                <div class="col-sm-5">
                                    <label for="kind" class="form-label fw-semibold">Kind</label>
                                    <select id="kind" name="kind" class="form-select" x-model="kind" @change="blocks = blockingKinds.includes(kind)">
                                        @foreach (\App\Enums\Course\AcademicEventKind::cases() as $kind)
                                            <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-sm-7">
                                    <label for="title" class="form-label fw-semibold">Title</label>
                                    <input type="text" id="title" name="title" maxlength="{{ \App\Models\Course\AcademicTermEvent::TITLE_MAX }}" value="{{ old('title', $editing?->title) }}"
                                           @class(['form-control', 'is-invalid' => $eventErrors->has('title')]) placeholder="e.g. Winter vacations">
                                    <div class="field-error">{{ $eventErrors->first('title') }}</div>
                                </div>
                                <div class="col-sm-6">
                                    <label for="starts_on" class="form-label fw-semibold">First day</label>
                                    <input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', $editing?->starts_on->toDateString()) }}"
                                           @class(['form-control', 'is-invalid' => $eventErrors->has('starts_on')])>
                                    <div class="field-error">{{ $eventErrors->first('starts_on') }}</div>
                                </div>
                                <div class="col-sm-6">
                                    <label for="ends_on" class="form-label fw-semibold">Last day <span class="text-secondary fw-normal">(empty for one day)</span></label>
                                    <input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on', $editing && ! $editing->ends_on->equalTo($editing->starts_on) ? $editing->ends_on->toDateString() : '') }}"
                                           @class(['form-control', 'is-invalid' => $eventErrors->has('ends_on')])>
                                    <div class="field-error">{{ $eventErrors->first('ends_on') }}</div>
                                </div>
                            </div>
                            <div class="form-check form-switch mt-3">
                                <input type="hidden" name="blocks_classes" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="blocks_classes" name="blocks_classes" value="1" x-model="blocks">
                                <label class="form-check-label" for="blocks_classes">No classes on these days</label>
                            </div>
                            <button type="submit" class="btn btn-accent mt-3">{{ $editing ? 'Save entry' : 'Add entry' }}</button>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h3 class="card-title mb-0">Calendar</h3></div>
                    @if ($term->events->isEmpty())
                        <div class="card-body text-secondary">Nothing added yet. Add the midterm and final exams, vacations, holidays and deadlines.</div>
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($term->events as $event)
                                <li class="list-group-item d-flex flex-wrap align-items-center gap-2" data-event="{{ $event->id }}">
                                    <span class="small text-secondary text-nowrap" style="min-width: 9.5rem">{{ $event->datesLabel() }}</span>
                                    <span class="me-auto">
                                        {{ $event->title }}
                                        <span class="badge bg-label-{{ $event->kind->tone() }} ms-1">{{ $event->kind->label() }}</span>
                                        @if ($event->blocks_classes)
                                            <span class="badge bg-label-secondary">No classes</span>
                                        @endif
                                    </span>
                                    <a href="{{ route('instructor.terms.edit', [$term, 'edit' => $event->id, ...$courseParam]) }}#event-form" class="btn btn-sm btn-outline-secondary" aria-label="Edit {{ $event->title }}"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('instructor.terms.events.destroy', [$term, $event, ...$courseParam]) }}" class="d-inline" data-confirm="{{ 'Remove "'.$event->title.'" from the calendar?' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $event->title }}"><i class="bi bi-trash"></i></button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @if ($term->exists)
        <form method="POST" action="{{ route('instructor.terms.destroy', $term) }}" class="mt-4 text-end"
              data-confirm="Delete this term? Courses that follow it keep their classes but no longer follow its calendar.">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-link text-danger"><i class="bi bi-trash me-1"></i>Delete term</button>
        </form>
    @endif
@endsection
