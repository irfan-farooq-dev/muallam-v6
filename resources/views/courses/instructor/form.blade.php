@extends('layouts.member')

@section('title', $course->exists ? 'Edit course' : 'New course')

@section('page_actions')
    @if ($course->exists)
        <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary" target="_blank">
            <i class="bi bi-eye me-1"></i>{{ $course->isListed() ? 'View course page' : 'Preview' }}
        </a>
    @endif
    @if ($course->exists)
        @can('duplicate', $course)
            <form method="POST" action="{{ route('instructor.courses.duplicate', $course) }}" class="d-inline" data-confirm-tone="primary"
                  data-confirm="Make a copy of this course? You get a new draft with the same lessons, materials, activities and quizzes (no students).">
                @csrf
                <button type="submit" class="btn btn-link text-secondary"><i class="bi bi-copy me-1"></i>Duplicate</button>
            </form>
        @endcan
    @endif
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @php
        $status = $course->status;
        $isDraft = ! $course->exists || $status === \App\Enums\Course\CourseStatus::Draft;
        $isAdminEdit = $course->exists && ! $course->isTaughtBy(auth()->user());
        $suggestErrors = $errors->suggestCategory;
        // Approved: the main details change only through a request an admin approves.
        $detailsLocked = $course->exists && $course->hasLockedDetails() && auth()->user()->cannot('editLockedDetails', $course);
    @endphp

    @if ($course->exists)
        @include('courses.instructor.partials.tabs', ['course' => $course])

        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <x-course-status-badge :course="$course" />
            @if ($course->is_featured)
                <span class="badge bg-label-warning"><i class="bi bi-star-fill me-1"></i>Featured</span>
            @endif
        </div>

        @if ($isAdminEdit)
            <div class="alert alert-warning"><i class="bi bi-shield-exclamation me-1"></i>You are editing <strong>{{ $course->instructor->name }}</strong>'s course as an admin.</div>
        @endif

        @if ($status === \App\Enums\Course\CourseStatus::Draft && $course->review_note)
            <div class="alert alert-warning" data-review-note>
                <div class="fw-semibold mb-1"><i class="bi bi-arrow-return-left me-1"></i>An admin asked for changes</div>
                <div>{!! nl2br(e($course->review_note)) !!}</div>
                <div class="small mt-2">Make the changes, then send the course for review again.</div>
            </div>
        @elseif ($status === \App\Enums\Course\CourseStatus::PendingReview)
            <div class="alert alert-info"><i class="bi bi-hourglass-split me-1"></i>Waiting for an admin to review it. You can still make changes; you'll be notified when it is approved.</div>
        @elseif ($course->isListed())
            <div class="alert alert-success"><i class="bi bi-patch-check me-1"></i>Approved and listed on the <a href="{{ route('courses.index') }}">courses page</a>. Changes you save appear straight away.</div>
        @elseif ($status === \App\Enums\Course\CourseStatus::Archived)
            <div class="alert alert-secondary"><i class="bi bi-archive me-1"></i>An admin archived this course. It is hidden from the site and can't be edited.</div>
        @endif

        @if ($detailsLocked)
            @php($pendingChange = $course->pendingChangeRequest())
            <div class="alert alert-light border d-flex flex-wrap align-items-center gap-3" data-details-locked>
                <div class="me-auto">
                    <div class="fw-semibold"><i class="bi bi-lock me-1"></i>The main details are locked since the course was approved</div>
                    <div class="small text-secondary">Format, title, code, category, summary, description, cover image and price change only with an admin's approval. Dates, student limits, joining, quizzes and certificates below you can still change.</div>
                    @if ($pendingChange)
                        <div class="small text-warning-emphasis mt-1"><i class="bi bi-hourglass-split me-1"></i>Your change request is waiting for an admin.</div>
                    @endif
                </div>
                @can('requestChanges', $course)
                    <a href="{{ route('instructor.courses.changes', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-pencil-square me-1"></i>{{ $pendingChange ? 'See your request' : 'Request a change' }}</a>
                @endcan
            </div>
        @endif

        @if ($missing !== [])
            <div class="alert alert-light border" data-readiness>
                <div class="fw-semibold mb-1">Before you can send it for review:</div>
                <ul class="mb-0">
                    @foreach ($missing as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif

    <form method="POST" enctype="multipart/form-data" novalidate
          action="{{ $course->exists ? route('instructor.courses.update', $course) : route('instructor.courses.store') }}"
          x-data="{
              isFree: @js((bool) old('is_free', $course->is_free ?? true)),
              summary: @js(old('summary', $course->summary ?? '')),
              preview: @js($course->thumbnailUrl()),
              removeThumbnail: false,
              isInviteOnly: @js((bool) old('is_invite_only', $course->join_code !== null)),
              deliveryMode: @js(old('delivery_mode', $course->delivery_mode?->value ?? \App\Enums\Course\CourseDeliveryMode::InstructorLed->value)),
              get isSelfPaced() { return this.deliveryMode === @js(\App\Enums\Course\CourseDeliveryMode::SelfPaced->value); },
              chooseThumbnail(event) {
                  const file = event.target.files[0];
                  if (file) { this.preview = URL.createObjectURL(file); this.removeThumbnail = false; }
              },
          }">
        @csrf
        @if ($course->exists)
            @method('PUT')
        @endif

        <div class="card mb-4" id="course-type">
            <div class="card-header"><h3 class="card-title mb-0">How it's taught</h3></div>
            <fieldset class="card-body" @disabled($detailsLocked)>
                <div class="row g-3" role="radiogroup" aria-label="Course type">
                    @foreach (\App\Enums\Course\CourseDeliveryMode::cases() as $mode)
                        <div class="col-md-6">
                            <label class="course-type-option h-100" :class="{ 'is-selected': deliveryMode === @js($mode->value) }">
                                <input type="radio" name="delivery_mode" value="{{ $mode->value }}" class="form-check-input me-2" x-model="deliveryMode">
                                <span>
                                    <span class="fw-semibold d-block"><i class="bi {{ $mode->icon() }} me-1"></i>{{ $mode->label() }}</span>
                                    <span class="small text-secondary">{{ $mode->description() }}</span>
                                </span>
                            </label>
                        </div>
                    @endforeach
                </div>
                <div class="field-error">{{ $errors->first('delivery_mode') }}</div>
            </fieldset>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title mb-0">Course details</h3></div>
            <fieldset class="card-body" @disabled($detailsLocked)>
                <div class="row g-3">
                    <div class="col-md-9">
                        <label for="title" class="form-label fw-semibold">Title</label>
                        <input type="text" id="title" name="title" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::TITLE_MAX }}" required
                               value="{{ old('title', $course->title) }}" @class(['form-control', 'is-invalid' => $errors->has('title')])
                               placeholder="e.g. Introduction to Relational Databases">
                        <div class="field-error">{{ $errors->first('title') }}</div>
                    </div>
                    <div class="col-md-3">
                        <label for="code" class="form-label fw-semibold">Code <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="text" id="code" name="code" maxlength="30" value="{{ old('code', $course->code) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('code')]) placeholder="e.g. CS-201">
                        <div class="field-error">{{ $errors->first('code') }}</div>
                    </div>

                    <div class="col-12"
                         x-data="{
                             suggesting: @js($suggestErrors->any()),
                             name: @js(old('category_name', '')),
                             description: @js(old('category_description', '')),
                             sending: false, message: '', error: '',
                             async suggest() {
                                 this.sending = true; this.message = ''; this.error = '';
                                 try {
                                     const response = await fetch(@js(route('instructor.course-categories.suggest')), {
                                         method: 'POST',
                                         headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Content-Type': 'application/json', Accept: 'application/json' },
                                         body: JSON.stringify({ category_name: this.name, category_description: this.description }),
                                     });
                                     const result = await response.json();
                                     if (!response.ok) {
                                         this.error = result.errors ? Object.values(result.errors).flat()[0] : (result.message || 'The suggestion could not be sent.');
                                         return;
                                     }
                                     this.message = result.message; this.name = ''; this.description = ''; this.suggesting = false;
                                 } catch {
                                     this.error = 'The suggestion could not be sent. Check your connection and try again.';
                                 } finally {
                                     this.sending = false;
                                 }
                             },
                         }">
                        <label for="course_category_id" class="form-label fw-semibold">Category</label>
                        <select id="course_category_id" name="course_category_id" @class(['form-select', 'is-invalid' => $errors->has('course_category_id')])>
                            <option value="">Choose a category</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) old('course_category_id', $course->course_category_id) === (string) $category->id)>
                                    {{ $category->name }}{{ $category->is_active ? '' : ' (hidden by an admin)' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="field-error">{{ $errors->first('course_category_id') }}</div>

                        <button type="button" class="btn btn-link btn-sm px-0 mt-1" x-show="!suggesting" @click="suggesting = true">
                            <i class="bi bi-plus-circle me-1"></i>My subject isn't listed: suggest a category
                        </button>
                        <div class="text-success small mt-1" x-show="message" x-text="message" x-cloak role="status"></div>

                        <div class="border rounded p-3 mt-2 bg-light" x-show="suggesting" x-cloak data-suggest-category>
                            <div class="small text-secondary mb-2">An admin reviews suggestions before anyone can use them. Meanwhile, save your course without a category or with the closest one.</div>
                            <div class="row g-2">
                                <div class="col-md-5">
                                    <input type="text" class="form-control form-control-sm" x-model="name" maxlength="100" placeholder="Category name, e.g. Data Science" aria-label="Suggested category name">
                                </div>
                                <div class="col-md-7">
                                    <input type="text" class="form-control form-control-sm" x-model="description" maxlength="300" placeholder="What it covers (optional)" aria-label="What the suggested category covers">
                                </div>
                            </div>
                            <div class="field-error" x-show="error" x-text="error"></div>
                            @if ($suggestErrors->any())
                                <div class="field-error" x-show="!error">{{ $suggestErrors->first() }}</div>
                            @endif
                            <div class="mt-2 d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-accent" @click="suggest()" :disabled="sending || name.trim() === ''">
                                    <span x-show="sending" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Send suggestion
                                </button>
                                <button type="button" class="btn btn-sm btn-link text-secondary" @click="suggesting = false; error = ''">Cancel</button>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="summary" class="form-label fw-semibold">Summary</label>
                        <textarea id="summary" name="summary" rows="2" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::SUMMARY_MAX }}" x-model="summary"
                                  @class(['form-control', 'is-invalid' => $errors->has('summary')])
                                  placeholder="One or two sentences shown on the course card."></textarea>
                        <div class="d-flex justify-content-between">
                            <div class="field-error">{{ $errors->first('summary') }}</div>
                            <small class="option-help"><span x-text="summary.length"></span> / {{ \App\Http\Requests\Course\SaveCourseRequest::SUMMARY_MAX }}</small>
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="description" class="form-label fw-semibold">Description</label>
                        <textarea id="description" name="description" rows="8" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::DESCRIPTION_MAX }}"
                                  @class(['form-control', 'is-invalid' => $errors->has('description')])
                                  placeholder="What students will learn, who the course is for, what they need to know first, and how classes run.">{{ old('description', $course->description) }}</textarea>
                        <div class="field-error">{{ $errors->first('description') }}</div>
                    </div>

                    <div class="col-12">
                        <span class="form-label fw-semibold d-block">Cover image <span class="text-secondary fw-normal">(optional)</span></span>
                        <p class="option-help mb-2">Shown on the course card and at the top of the course page. JPG, PNG or WebP, up to 4 MB, at least 400×225.</p>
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
                </div>
            </fieldset>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title mb-0">Fee and students</h3></div>
            <div class="card-body">
                <div class="row g-3">
                    <fieldset class="col-12" @disabled($detailsLocked)>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_free" name="is_free" value="1" x-model="isFree">
                            <label class="form-check-label" for="is_free">Free course</label>
                        </div>
                        <p class="option-help mb-0">Online payments come in a later update. For a paid course, students pay you as you explain below, and their enrolments wait for you to approve them.</p>
                    </fieldset>

                    <fieldset class="col-sm-6 col-lg-4" x-show="!isFree" x-cloak @disabled($detailsLocked)>
                        <label for="fee_amount" class="form-label fw-semibold">Fee per student</label>
                        <div class="input-group">
                            <select name="currency" class="form-select course-currency" aria-label="Currency">
                                @foreach ($currencies as $currency)
                                    <option value="{{ $currency }}" @selected(old('currency', $course->currency ?? 'PKR') === $currency)>{{ $currency }}</option>
                                @endforeach
                            </select>
                            <input type="number" id="fee_amount" name="fee_amount" min="0" step="0.01" inputmode="decimal"
                                   value="{{ old('fee_amount', $course->is_free ? '' : $course->fee_amount) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('fee_amount')])>
                        </div>
                        <div class="field-error">{{ $errors->first('fee_amount') ?: $errors->first('currency') }}</div>
                    </fieldset>

                    <div class="col-12" x-show="!isFree" x-cloak>
                        @if (app(\App\Services\Payments\StripeCheckout::class)->isConfigured())
                            <div class="alert alert-info small py-2" data-card-payments-note>
                                <i class="bi bi-credit-card me-1"></i>Students can pay by card: they're enrolled as soon as it's paid, and Muallam pays your share to you.
                                Add bank or wallet details below only if you also want to take payments yourself (optional).
                            </div>
                        @endif
                        <label for="payment_instructions" class="form-label fw-semibold">How students pay <span class="text-secondary fw-normal">(manual payments)</span></label>
                        <textarea id="payment_instructions" name="payment_instructions" rows="3" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::PAYMENT_INSTRUCTIONS_MAX }}"
                                  @class(['form-control', 'is-invalid' => $errors->has('payment_instructions')])
                                  placeholder="e.g. Bank transfer to Meezan Bank, account title ..., IBAN ...; or JazzCash / Easypaisa 03xx-xxxxxxx. Write your name in the transfer note.">{{ old('payment_instructions', $course->payment_instructions) }}</textarea>
                        <div class="option-help">Shown only to signed-in members when they ask to join, never to visitors. Students then enter their payment reference for you to check.</div>
                        <div class="field-error">{{ $errors->first('payment_instructions') }}</div>
                    </div>

                    <div class="col-sm-6 col-lg-4" x-show="!isSelfPaced">
                        <label for="min_students" class="form-label fw-semibold">Minimum students</label>
                        <input type="number" id="min_students" name="min_students" min="1" max="{{ \App\Http\Requests\Course\SaveCourseRequest::STUDENTS_MAX }}"
                               value="{{ old('min_students', $course->min_students ?? 1) }}" @class(['form-control', 'is-invalid' => $errors->has('min_students')])>
                        <div class="option-help">Classes start once this many have enrolled.</div>
                        <div class="field-error">{{ $errors->first('min_students') }}</div>
                    </div>

                    <div class="col-sm-6 col-lg-4" x-show="!isSelfPaced">
                        <label for="max_students" class="form-label fw-semibold">Maximum students <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="number" id="max_students" name="max_students" min="1" max="{{ \App\Http\Requests\Course\SaveCourseRequest::STUDENTS_MAX }}"
                               value="{{ old('max_students', $course->max_students) }}" @class(['form-control', 'is-invalid' => $errors->has('max_students')])
                               placeholder="No limit">
                        <div class="field-error">{{ $errors->first('max_students') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4" id="quizzes">
            <div class="card-header"><h3 class="card-title mb-0">Quizzes and certificates</h3></div>
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-sm-6 col-lg-4">
                        <label for="pass_mark" class="form-label fw-semibold">Pass mark</label>
                        <div class="input-group">
                            <input type="number" id="pass_mark" name="pass_mark" min="1" max="100" value="{{ old('pass_mark', $course->pass_mark ?? 60) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('pass_mark')])>
                            <span class="input-group-text">%</span>
                        </div>
                        <div class="field-error">{{ $errors->first('pass_mark') }}</div>
                    </div>
                    <div class="col-sm-6 col-lg-8">
                        <div class="option-help mb-2">The score students need on each quiz (section quizzes and the final quiz). You add quizzes in the Quizzes tab once the course is saved.</div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="gives_certificates" name="gives_certificates" value="1"
                                   @checked(old('gives_certificates', $course->gives_certificates ?? true))>
                            <label class="form-check-label" for="gives_certificates">Give certificates</label>
                        </div>
                        <p class="option-help mb-0" x-text="isSelfPaced
                            ? 'Students get a certificate once they have marked every lesson as done and passed the required quizzes.'
                            : 'When you mark the course as completed, students who passed the required quizzes get a certificate. You can also issue one to any student on the Students page.'">
                            When you mark the course as completed, students who passed the required quizzes get a certificate. You can also issue one to any student on the Students page.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4" id="dates-and-joining">
            <div class="card-header"><h3 class="card-title mb-0" x-text="isSelfPaced ? 'Joining' : 'Dates and joining'">Dates and joining</h3></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12" x-show="isSelfPaced" x-cloak>
                        <p class="option-help mb-0">Self-paced courses have no dates: once approved they stay open, and each student starts whenever they enrol.</p>
                    </div>
                    <div class="col-sm-6 col-lg-4" x-show="!isSelfPaced">
                        <label for="start_date" class="form-label fw-semibold">Start date</label>
                        <input type="date" id="start_date" name="start_date" value="{{ old('start_date', $course->start_date?->toDateString()) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('start_date')])>
                        <div class="option-help">Already teaching it? Use the day classes began (up to a year ago).</div>
                        <div class="field-error">{{ $errors->first('start_date') }}</div>
                    </div>

                    <div class="col-sm-6 col-lg-4" x-show="!isSelfPaced">
                        <label for="end_date" class="form-label fw-semibold">End date <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="date" id="end_date" name="end_date" value="{{ old('end_date', $course->end_date?->toDateString()) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('end_date')])>
                        <div class="option-help">Shown on the course page with the start date.</div>
                        <div class="field-error">{{ $errors->first('end_date') }}</div>
                    </div>

                    <div class="col-12" x-show="!isSelfPaced">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="allows_late_joining" name="allows_late_joining" value="1"
                                   @checked(old('allows_late_joining', $course->allows_late_joining))>
                            <label class="form-check-label" for="allows_late_joining">Students can join after classes start</label>
                        </div>
                        <p class="option-help mb-0">Otherwise enrolment closes when you press "Start classes".</p>
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_invite_only" name="is_invite_only" value="1" x-model="isInviteOnly">
                            <label class="form-check-label" for="is_invite_only">Invite only: students need a join code</label>
                        </div>
                        <p class="option-help mb-0">For a class you already teach (e.g. at a university). The course is left out of the public course list, and its page opens only for people with the join link or code, which you send from the Students page.</p>
                    </div>

                    <div class="col-sm-6 col-lg-4" x-show="isInviteOnly" x-cloak>
                        <label for="join_code" class="form-label fw-semibold">Join code <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="text" id="join_code" name="join_code" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::JOIN_CODE_MAX }}"
                               value="{{ old('join_code', $course->join_code) }}" autocomplete="off"
                               @class(['form-control join-code-input', 'is-invalid' => $errors->has('join_code')]) placeholder="e.g. CC2026">
                        <div class="option-help">Letters and digits; leave it empty for a random code.</div>
                        <div class="field-error">{{ $errors->first('join_code') }}</div>
                    </div>

                    <div class="col-12" x-show="isInviteOnly" x-cloak data-class-details>
                        <div class="fw-semibold mt-2">Class details <span class="text-secondary fw-normal">(optional)</span></div>
                        <p class="option-help">Shown to your students and printed on attendance and result sheets.</p>
                        <div class="row g-3">
                            <div class="col-sm-6 col-lg-4">
                                <label for="degree_program" class="form-label">Degree</label>
                                <input type="text" id="degree_program" name="degree_program" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::DEGREE_PROGRAM_MAX }}"
                                       value="{{ old('degree_program', $course->degree_program) }}" @class(['form-control', 'is-invalid' => $errors->has('degree_program')]) placeholder="e.g. BS Information Technology">
                                <div class="field-error">{{ $errors->first('degree_program') }}</div>
                            </div>
                            <div class="col-sm-6 col-lg-3">
                                <label for="batch" class="form-label">Batch</label>
                                <input type="text" id="batch" name="batch" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::BATCH_MAX }}"
                                       value="{{ old('batch', $course->batch) }}" @class(['form-control', 'is-invalid' => $errors->has('batch')]) placeholder="e.g. BSIT 2023-27">
                                <div class="field-error">{{ $errors->first('batch') }}</div>
                            </div>
                            <div class="col-sm-4 col-lg-2">
                                <label for="semester_number" class="form-label">Semester</label>
                                <input type="number" id="semester_number" name="semester_number" min="1" max="12"
                                       value="{{ old('semester_number', $course->semester_number) }}" @class(['form-control', 'is-invalid' => $errors->has('semester_number')]) placeholder="e.g. 7">
                                <div class="field-error">{{ $errors->first('semester_number') }}</div>
                            </div>
                            <div class="col-sm-8 col-lg-3">
                                <label for="class_section" class="form-label">Section</label>
                                <input type="text" id="class_section" name="class_section" maxlength="{{ \App\Http\Requests\Course\SaveCourseRequest::CLASS_SECTION_MAX }}"
                                       value="{{ old('class_section', $course->class_section) }}" @class(['form-control', 'is-invalid' => $errors->has('class_section')]) placeholder="e.g. Morning F23 M OC">
                                <div class="field-error">{{ $errors->first('class_section') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if (! $course->exists || auth()->user()->can('update', $course))
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if ($isDraft && ! $isAdminEdit)
                <button type="submit" name="action" value="save" class="btn btn-outline-accent">Save draft</button>
                <button type="submit" name="action" value="submit" class="btn btn-accent">Save and send for review</button>
                <span class="option-help">An admin checks every course before it is listed.</span>
            @else
                <button type="submit" name="action" value="save" class="btn btn-accent">Save changes</button>
            @endif
        </div>
        @endif
    </form>

    @if ($course->exists)
        @can('delete', $course)
            <form method="POST" action="{{ route('instructor.courses.destroy', $course) }}" class="mt-4 text-end"
                  data-confirm="Delete this course? This cannot be undone.">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-link text-danger"><i class="bi bi-trash me-1"></i>Delete course</button>
            </form>
        @endcan
    @endif
@endsection
