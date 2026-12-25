@extends('layouts.member')

@section('title', 'Request a change · '.$course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.edit', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to details</a>
@endsection

@section('member_content')
    @php($labels = \App\Services\Course\CourseChangeRequests::labels())

    @include('courses.instructor.partials.tabs', ['course' => $course])

    <p class="text-secondary mb-4">
        Your course is approved, so its main details change only when an admin approves. Edit what should change and say why;
        the course keeps its current details until then. Dates, limits, the syllabus, quizzes and activities you can change yourself.
    </p>

    @if ($pending)
        <div class="card mb-4 border-warning" data-pending-change>
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <h3 class="card-title mb-0 me-auto"><i class="bi bi-hourglass-split me-1"></i>Waiting for an admin</h3>
                <span class="small text-secondary">sent <x-local-time :at="$pending->updated_at" relative /></span>
                @if ($canRequest)
                    <form method="POST" action="{{ route('instructor.courses.changes.destroy', $course) }}" data-confirm="Withdraw your change request?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Withdraw</button>
                    </form>
                @endif
            </div>
            <div class="card-body">
                @include('courses.partials.change-request-diff', ['changeRequest' => $pending, 'labels' => $labels])
                <div class="small mt-3"><span class="text-secondary">Your reason:</span> {{ $pending->reason }}</div>
                <div class="small text-secondary mt-2">Sending the form below again replaces this request.</div>
            </div>
        </div>
    @endif

    @if ($canRequest)
        <form method="POST" action="{{ route('instructor.courses.changes.store', $course) }}" enctype="multipart/form-data" novalidate
              x-data="{
                  isFree: @js((bool) old('is_free', $proposed->is_free)),
                  preview: @js($course->thumbnailUrl()),
                  removeThumbnail: @js((bool) old('remove_thumbnail', false)),
                  chooseThumbnail(event) {
                      const file = event.target.files[0];
                      if (file) { this.preview = URL.createObjectURL(file); this.removeThumbnail = false; }
                  },
              }">
            @csrf
            <div class="card mb-4">
                <div class="card-header"><h3 class="card-title mb-0">{{ $pending ? 'Change your request' : 'New details' }}</h3></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <span class="form-label fw-semibold d-block">{{ $labels['delivery_mode'] }}</span>
                            @foreach (\App\Enums\Course\CourseDeliveryMode::cases() as $mode)
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="delivery_mode" id="mode-{{ $mode->value }}" value="{{ $mode->value }}"
                                           @checked(old('delivery_mode', $proposed->delivery_mode->value) === $mode->value)>
                                    <label class="form-check-label" for="mode-{{ $mode->value }}"><i class="bi {{ $mode->icon() }} me-1"></i>{{ $mode->label() }}</label>
                                </div>
                            @endforeach
                            <div class="field-error">{{ $errors->first('delivery_mode') }}</div>
                        </div>
                        <div class="col-md-9">
                            <label for="title" class="form-label fw-semibold">Title</label>
                            <input type="text" id="title" name="title" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::TITLE_MAX }}" required
                                   value="{{ old('title', $proposed->title) }}" @class(['form-control', 'is-invalid' => $errors->has('title')])>
                            <div class="field-error">{{ $errors->first('title') }}</div>
                        </div>
                        <div class="col-md-3">
                            <label for="code" class="form-label fw-semibold">Code <span class="text-secondary fw-normal">(optional)</span></label>
                            <input type="text" id="code" name="code" maxlength="30" value="{{ old('code', $proposed->code) }}" @class(['form-control', 'is-invalid' => $errors->has('code')])>
                            <div class="field-error">{{ $errors->first('code') }}</div>
                        </div>
                        <div class="col-md-6">
                            <label for="course_category_id" class="form-label fw-semibold">Category</label>
                            <select id="course_category_id" name="course_category_id" @class(['form-select', 'is-invalid' => $errors->has('course_category_id')])>
                                <option value="">No category</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('course_category_id', $proposed->course_category_id) === (string) $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <div class="field-error">{{ $errors->first('course_category_id') }}</div>
                        </div>
                        <div class="col-12">
                            <label for="summary" class="form-label fw-semibold">Summary</label>
                            <textarea id="summary" name="summary" rows="2" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::SUMMARY_MAX }}"
                                      @class(['form-control', 'is-invalid' => $errors->has('summary')])>{{ old('summary', $proposed->summary) }}</textarea>
                            <div class="field-error">{{ $errors->first('summary') }}</div>
                        </div>
                        <div class="col-12">
                            <label for="description" class="form-label fw-semibold">Description</label>
                            <textarea id="description" name="description" rows="8" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::DESCRIPTION_MAX }}"
                                      @class(['form-control', 'is-invalid' => $errors->has('description')])>{{ old('description', $proposed->description) }}</textarea>
                            <div class="field-error">{{ $errors->first('description') }}</div>
                        </div>
                        <div class="col-12">
                            <span class="form-label fw-semibold d-block">Cover image</span>
                            <template x-if="preview && !removeThumbnail">
                                <img :src="preview" alt="Cover image preview" class="rounded mb-2 course-cover-preview">
                            </template>
                            <div>
                                <label class="btn btn-sm btn-outline-accent mb-0">
                                    <i class="bi bi-image me-1"></i><span x-text="preview && !removeThumbnail ? 'Replace image' : 'Choose image'"></span>
                                    <input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp" class="d-none" @change="chooseThumbnail($event)">
                                </label>
                                <button type="button" class="btn btn-sm btn-link text-danger" x-show="preview && !removeThumbnail" @click="removeThumbnail = true">Remove</button>
                                <input type="hidden" name="remove_thumbnail" :value="removeThumbnail ? 1 : 0">
                            </div>
                            <div class="field-error">{{ $errors->first('thumbnail') }}</div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_free" name="is_free" value="1" x-model="isFree">
                                <label class="form-check-label" for="is_free">Free course</label>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-4" x-show="!isFree" x-cloak>
                            <label for="fee_amount" class="form-label fw-semibold">Fee per student</label>
                            <div class="input-group">
                                <select name="currency" class="form-select course-currency" aria-label="Currency">
                                    @foreach ($currencies as $currency)
                                        <option value="{{ $currency }}" @selected(old('currency', $proposed->currency ?? 'PKR') === $currency)>{{ $currency }}</option>
                                    @endforeach
                                </select>
                                <input type="number" id="fee_amount" name="fee_amount" min="0" step="0.01" inputmode="decimal"
                                       value="{{ old('fee_amount', $proposed->is_free ? '' : $proposed->fee_amount) }}" @class(['form-control', 'is-invalid' => $errors->has('fee_amount')])>
                            </div>
                            <div class="field-error">{{ $errors->first('fee_amount') ?: $errors->first('currency') }}</div>
                        </div>
                        <div class="col-12">
                            <label for="reason" class="form-label fw-semibold">Why do these details need to change?</label>
                            <textarea id="reason" name="reason" rows="3" maxlength="{{ \App\Http\Requests\Course\SaveCourseChangeRequest::REASON_MAX }}" required
                                      @class(['form-control', 'is-invalid' => $errors->has('reason')])
                                      placeholder="e.g. The course now covers NoSQL too, so the title and description should say so.">{{ old('reason', $pending?->reason) }}</textarea>
                            <div class="field-error">{{ $errors->first('reason') }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <button type="submit" class="btn btn-accent mb-4"><i class="bi bi-send me-1"></i>Send to the admins</button>
        </form>
    @endif

    @if ($history->isNotEmpty())
        <div class="card">
            <div class="card-header"><h3 class="card-title mb-0">Earlier requests</h3></div>
            <div class="list-group list-group-flush">
                @foreach ($history as $item)
                    <div class="list-group-item px-4 py-3">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="badge bg-label-{{ $item->status->tone() }}">{{ $item->status->label() }}</span>
                            <span class="small text-secondary"><x-local-time :at="$item->created_at" format="date" /></span>
                            <span class="small">{{ collect(array_keys($item->changes))->map(fn ($field) => $labels[$field] ?? $field)->implode(', ') }}</span>
                        </div>
                        @if ($item->review_note)
                            <div class="small"><span class="text-secondary">{{ $item->reviewedBy?->name ?? 'Admin' }}:</span> {{ $item->review_note }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
@endsection
