@extends('admin.layouts.app')

@section('title', $term->exists ? $term->name : 'Add term')

@section('page_actions')
    <a href="{{ route('admin.academic-terms.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1"></i>All terms</a>
@endsection

@section('content')
    @php($eventErrors = $errors->getBag('event'))
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h5 class="mb-0">Term</h5></div>
                <div class="card-body">
                    <form method="POST" novalidate action="{{ $term->exists ? route('admin.academic-terms.update', $term) : route('admin.academic-terms.store') }}">
                        @csrf
                        @if ($term->exists)
                            @method('PUT')
                        @endif
                        <div class="mb-3">
                            <label for="name" class="form-label">Name</label>
                            <input type="text" id="name" name="name" maxlength="150" required value="{{ old('name', $term->name) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('name')]) placeholder="e.g. PU FCIT Fall 2026">
                            <div class="invalid-feedback">{{ $errors->first('name') }}</div>
                        </div>
                        <div class="mb-3">
                            <label for="institution" class="form-label">Institution <span class="text-muted">(optional)</span></label>
                            <input type="text" id="institution" name="institution" maxlength="150" value="{{ old('institution', $term->institution) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('institution')]) placeholder="e.g. Punjab University, FCIT">
                            <div class="invalid-feedback">{{ $errors->first('institution') }}</div>
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label for="classes_start_on" class="form-label">Classes start</label>
                                <input type="date" id="classes_start_on" name="classes_start_on" required value="{{ old('classes_start_on', $term->classes_start_on?->toDateString()) }}"
                                       @class(['form-control', 'is-invalid' => $errors->has('classes_start_on')])>
                                <div class="invalid-feedback">{{ $errors->first('classes_start_on') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label for="classes_end_on" class="form-label">Classes end</label>
                                <input type="date" id="classes_end_on" name="classes_end_on" required value="{{ old('classes_end_on', $term->classes_end_on?->toDateString()) }}"
                                       @class(['form-control', 'is-invalid' => $errors->has('classes_end_on')])>
                                <div class="invalid-feedback">{{ $errors->first('classes_end_on') }}</div>
                            </div>
                        </div>
                        <div class="form-text mt-2">The last teaching day, before the final exams.</div>
                        <button type="submit" class="btn btn-primary mt-3">{{ $term->exists ? 'Save term' : 'Add term' }}</button>
                    </form>
                    @if ($term->exists)
                        <div class="small text-muted mt-3">{{ trans_choice('{0} No course follows this term yet.|{1} 1 course follows this term.|[2,*] :count courses follow this term.', $term->courses_count) }}</div>
                    @endif
                </div>
            </div>
        </div>

        @if ($term->exists)
            <div class="col-lg-7">
                <div class="card mb-4" x-data="{ kind: @js(old('kind', $editing?->kind->value ?? 'holiday')), blocks: @js((bool) old('blocks_classes', $editing?->blocks_classes ?? true)),
                                                  blockingKinds: @js(collect(\App\Enums\Course\AcademicEventKind::cases())->filter->blocksClassesByDefault()->map->value->values()) }">
                    <div class="card-header"><h5 class="mb-0">{{ $editing ? 'Edit calendar entry' : 'Add to the calendar' }}</h5></div>
                    <div class="card-body">
                        <form method="POST" novalidate action="{{ $editing ? route('admin.academic-terms.events.update', [$term, $editing]) : route('admin.academic-terms.events.store', $term) }}" data-event-form>
                            @csrf
                            @if ($editing)
                                @method('PUT')
                            @endif
                            <div class="row g-3">
                                <div class="col-sm-5">
                                    <label for="kind" class="form-label">Kind</label>
                                    <select id="kind" name="kind" class="form-select" x-model="kind" @change="blocks = blockingKinds.includes(kind)">
                                        @foreach (\App\Enums\Course\AcademicEventKind::cases() as $kind)
                                            <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-sm-7">
                                    <label for="title" class="form-label">Title</label>
                                    <input type="text" id="title" name="title" maxlength="{{ \App\Models\Course\AcademicTermEvent::TITLE_MAX }}" value="{{ old('title', $editing?->title) }}"
                                           @class(['form-control', 'is-invalid' => $eventErrors->has('title')]) placeholder="e.g. Winter vacations">
                                    <div class="invalid-feedback">{{ $eventErrors->first('title') }}</div>
                                </div>
                                <div class="col-sm-6">
                                    <label for="starts_on" class="form-label">First day</label>
                                    <input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', $editing?->starts_on->toDateString()) }}"
                                           @class(['form-control', 'is-invalid' => $eventErrors->has('starts_on')])>
                                    <div class="invalid-feedback">{{ $eventErrors->first('starts_on') }}</div>
                                </div>
                                <div class="col-sm-6">
                                    <label for="ends_on" class="form-label">Last day <span class="text-muted">(empty for one day)</span></label>
                                    <input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on', $editing && ! $editing->ends_on->equalTo($editing->starts_on) ? $editing->ends_on->toDateString() : '') }}"
                                           @class(['form-control', 'is-invalid' => $eventErrors->has('ends_on')])>
                                    <div class="invalid-feedback">{{ $eventErrors->first('ends_on') }}</div>
                                </div>
                            </div>
                            <div class="form-check form-switch mt-3">
                                <input type="hidden" name="blocks_classes" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="blocks_classes" name="blocks_classes" value="1" x-model="blocks">
                                <label class="form-check-label" for="blocks_classes">No classes on these days</label>
                            </div>
                            <div class="mt-3 d-flex gap-2">
                                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save entry' : 'Add entry' }}</button>
                                @if ($editing)
                                    <a href="{{ route('admin.academic-terms.edit', $term) }}" class="btn btn-link">Cancel</a>
                                @endif
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Calendar</h5></div>
                    @if ($term->events->isEmpty())
                        <div class="card-body text-muted">Nothing added yet. Add the midterm and final exams, vacations, holidays and deadlines.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <tbody>
                                    @foreach ($term->events as $event)
                                        <tr data-event="{{ $event->id }}">
                                            <td class="small text-nowrap">{{ $event->datesLabel() }}</td>
                                            <td>
                                                <div class="fw-semibold">{{ $event->title }}</div>
                                                <span class="badge bg-label-{{ $event->kind->tone() }}">{{ $event->kind->label() }}</span>
                                                @if ($event->blocks_classes)
                                                    <span class="badge bg-label-secondary">No classes</span>
                                                @endif
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <a href="{{ route('admin.academic-terms.edit', [$term, 'edit' => $event->id]) }}" class="btn btn-sm btn-outline-primary" aria-label="Edit {{ $event->title }}"><i class="bx bx-edit-alt"></i></a>
                                                <form method="POST" action="{{ route('admin.academic-terms.events.destroy', [$term, $event]) }}" class="d-inline" data-confirm="{{ 'Remove "'.$event->title.'" from the calendar?' }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $event->title }}"><i class="bx bx-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
