@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary" target="_blank">
        <i class="bi bi-eye me-1"></i>{{ $course->isListed() ? 'View course page' : 'Preview' }}
    </a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-link text-secondary"><i class="bi bi-arrow-left me-1"></i>My courses</a>
@endsection

@section('member_content')
    @php
        $sectionErrors = $errors->section;
        $lectureErrors = $errors->lecture;
        $materialErrors = $errors->material;
        $failedForm = old('form');
        $materialTypes = collect(config('muallam.course_material_types'))->map(fn ($type) => '.'.$type)->implode(',');
        $maxMegabytes = (int) round(config('muallam.course_material_max_kilobytes') / 1024);
    @endphp

    @include('courses.instructor.partials.tabs', ['course' => $course])

    <p class="text-secondary mb-4" id="syllabus">
        Organise the course into sections (weeks, modules or chapters) and lectures. Lectures can link one of your posts,
        hold files and links, and carry the meeting link and time. Students see everything once enrolled; anyone can open
        lectures marked as free preview.
    </p>

    @unless ($canEdit)
        <div class="alert alert-secondary"><i class="bi bi-archive me-1"></i>This course is archived; its syllabus can't be changed.</div>
    @endunless

    @forelse ($course->sections as $section)
        <div class="card mb-4 syllabus-section" id="section-{{ $section->id }}"
             x-data="{ editing: @js($failedForm === "section-{$section->id}"), adding: @js($failedForm === "new-lecture-{$section->id}") }">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <div class="me-auto" style="min-width: 0;">
                    <h3 class="card-title mb-0">{{ $section->title }}</h3>
                    @if ($section->description)
                        <div class="small text-secondary">{{ $section->description }}</div>
                    @endif
                </div>
                @if ($canEdit)
                    @foreach (['up' => 'bi-chevron-up', 'down' => 'bi-chevron-down'] as $direction => $icon)
                        <form method="POST" action="{{ route('instructor.courses.sections.move', [$course, $section]) }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="direction" value="{{ $direction }}">
                            <button type="submit" class="btn btn-sm btn-outline-secondary"
                                    @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))
                                    aria-label="Move section {{ $section->title }} {{ $direction }}"><i class="bi {{ $icon }}"></i></button>
                        </form>
                    @endforeach
                    <button type="button" class="btn btn-sm btn-outline-accent" @click="editing = !editing" aria-label="Edit section {{ $section->title }}"><i class="bi bi-pencil"></i></button>
                    <form method="POST" action="{{ route('instructor.courses.sections.destroy', [$course, $section]) }}" class="d-inline"
                          onsubmit="return confirm(@js('Delete the section "'.$section->title.'" with its '.$section->lectures->count().' lectures and their files?'))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete section {{ $section->title }}"><i class="bi bi-trash"></i></button>
                    </form>
                @endif
            </div>

            @if ($canEdit)
                <div class="card-body border-bottom bg-light" x-show="editing" x-cloak>
                    <form method="POST" action="{{ route('instructor.courses.sections.update', [$course, $section]) }}" class="row g-2">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="form" value="section-{{ $section->id }}">
                        @php($isThisForm = $failedForm === "section-{$section->id}")
                        <div class="col-md-5">
                            <input type="text" name="title" maxlength="255" value="{{ $isThisForm ? old('title') : $section->title }}"
                                   @class(['form-control form-control-sm', 'is-invalid' => $isThisForm && $sectionErrors->has('title')]) aria-label="Section title">
                            @if ($isThisForm)<div class="field-error">{{ $sectionErrors->first('title') }}</div>@endif
                        </div>
                        <div class="col-md-5">
                            <input type="text" name="description" maxlength="1000" value="{{ $isThisForm ? old('description') : $section->description }}"
                                   class="form-control form-control-sm" placeholder="Short description (optional)" aria-label="Section description">
                        </div>
                        <div class="col-md-2 d-flex gap-1">
                            <button type="submit" class="btn btn-sm btn-accent flex-grow-1">Save</button>
                            <button type="button" class="btn btn-sm btn-link text-secondary" @click="editing = false">Cancel</button>
                        </div>
                    </form>
                </div>
            @endif

            <div class="list-group list-group-flush">
                @forelse ($section->lectures as $lecture)
                    <div class="list-group-item px-4 py-3 syllabus-lecture" id="lecture-{{ $lecture->id }}"
                         x-data="{ editing: @js($failedForm === "lecture-{$lecture->id}"), addingMaterial: @js($failedForm === "material-{$lecture->id}"), kind: @js($failedForm === "material-{$lecture->id}" ? old('kind', 'file') : 'file') }">
                        <div class="d-flex flex-wrap align-items-start gap-2">
                            <div class="me-auto" style="min-width: 0; flex: 1 1 260px;">
                                <div class="fw-semibold">{{ $loop->iteration }}. {{ $lecture->title }}</div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    @if ($lecture->is_free_preview)
                                        <span class="badge bg-label-success">Free preview</span>
                                    @endif
                                    @if ($lecture->post)
                                        <a href="{{ route('posts.show', $lecture->post) }}" target="_blank" class="badge bg-label-primary text-decoration-none" title="Linked post">
                                            <i class="bi bi-journal-text me-1"></i>{{ \Illuminate\Support\Str::limit($lecture->post->title, 40) }}
                                        </a>
                                    @endif
                                    @if ($lecture->scheduled_at)
                                        <span class="badge bg-label-info"><i class="bi bi-calendar-event me-1"></i><x-local-time :at="$lecture->scheduled_at" /></span>
                                    @endif
                                    @if ($lecture->meeting_url)
                                        <span class="badge bg-label-secondary" title="{{ $lecture->meeting_url }}"><i class="bi bi-camera-video me-1"></i>Meeting link</span>
                                    @endif
                                </div>
                                @if ($lecture->summary)
                                    <div class="small text-secondary mt-1">{{ $lecture->summary }}</div>
                                @endif
                            </div>
                            @if ($canEdit)
                                <div class="d-flex gap-1">
                                    @foreach (['up' => 'bi-chevron-up', 'down' => 'bi-chevron-down'] as $direction => $icon)
                                        <form method="POST" action="{{ route('instructor.courses.lectures.move', [$course, $lecture]) }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                    @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))
                                                    aria-label="Move lecture {{ $lecture->title }} {{ $direction }}"><i class="bi {{ $icon }}"></i></button>
                                        </form>
                                    @endforeach
                                    <button type="button" class="btn btn-sm btn-outline-accent" @click="editing = !editing" aria-label="Edit lecture {{ $lecture->title }}"><i class="bi bi-pencil"></i></button>
                                    <form method="POST" action="{{ route('instructor.courses.lectures.destroy', [$course, $lecture]) }}" class="d-inline"
                                          onsubmit="return confirm(@js('Delete the lecture "'.$lecture->title.'" and its files?'))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete lecture {{ $lecture->title }}"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            @endif
                        </div>

                        @if ($canEdit)
                            <form method="POST" action="{{ route('instructor.courses.lectures.update', [$course, $lecture]) }}" class="border rounded p-3 mt-3 bg-light" x-show="editing" x-cloak>
                                @csrf
                                @method('PUT')
                                @include('courses.instructor.partials.lecture-fields', ['formId' => "lecture-{$lecture->id}", 'lecture' => $lecture, 'posts' => $posts, 'errorBag' => $lectureErrors])
                                <div class="mt-2 d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-accent">Save lecture</button>
                                    <button type="button" class="btn btn-sm btn-link text-secondary" @click="editing = false">Cancel</button>
                                </div>
                            </form>
                        @endif

                        <div class="mt-2">
                            @if ($lecture->materials->isNotEmpty())
                                <ul class="list-unstyled small mb-1 syllabus-materials">
                                    @foreach ($lecture->materials as $material)
                                        <li class="d-flex align-items-center gap-2 py-1">
                                            @if ($material->kind === \App\Enums\Course\MaterialKind::Link)
                                                <i class="bi bi-link-45deg text-secondary" aria-hidden="true"></i>
                                                <a href="{{ $material->url }}" target="_blank" rel="noopener nofollow">{{ $material->title }}</a>
                                            @else
                                                <i class="bi bi-file-earmark-arrow-down text-secondary" aria-hidden="true"></i>
                                                <a href="{{ route('courses.materials.download', [$course, $lecture, $material]) }}">{{ $material->title }}</a>
                                                <span class="text-secondary">{{ \Illuminate\Support\Number::fileSize((int) $material->file_size, precision: 1) }}</span>
                                            @endif
                                            @if ($canEdit)
                                                <form method="POST" action="{{ route('instructor.courses.materials.destroy', [$course, $lecture, $material]) }}" class="ms-auto"
                                                      onsubmit="return confirm(@js('Remove "'.$material->title.'"?'))">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-link text-danger p-0" aria-label="Remove {{ $material->title }}"><i class="bi bi-x-lg"></i></button>
                                                </form>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if ($canEdit)
                                <button type="button" class="btn btn-sm btn-link px-0" x-show="!addingMaterial" @click="addingMaterial = true">
                                    <i class="bi bi-paperclip me-1"></i>Add a file or link
                                </button>
                                <form method="POST" action="{{ route('instructor.courses.materials.store', [$course, $lecture]) }}" enctype="multipart/form-data"
                                      class="border rounded p-3 mt-2 bg-light" x-show="addingMaterial" x-cloak>
                                    @csrf
                                    <input type="hidden" name="form" value="material-{{ $lecture->id }}">
                                    @php($isThisForm = $failedForm === "material-{$lecture->id}")
                                    <div class="btn-group btn-group-sm mb-2" role="group" aria-label="Material type">
                                        <input type="radio" class="btn-check" name="kind" value="file" id="kind-file-{{ $lecture->id }}" x-model="kind">
                                        <label class="btn btn-outline-accent" for="kind-file-{{ $lecture->id }}"><i class="bi bi-upload me-1"></i>File</label>
                                        <input type="radio" class="btn-check" name="kind" value="link" id="kind-link-{{ $lecture->id }}" x-model="kind">
                                        <label class="btn btn-outline-accent" for="kind-link-{{ $lecture->id }}"><i class="bi bi-link-45deg me-1"></i>Link</label>
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-md-5">
                                            <input type="text" name="title" maxlength="255" value="{{ $isThisForm ? old('title') : '' }}"
                                                   @class(['form-control form-control-sm', 'is-invalid' => $isThisForm && $materialErrors->has('title')])
                                                   :placeholder="kind === 'file' ? 'Title (optional; the file name is used)' : 'Title, e.g. Slides on Google Drive'" aria-label="Material title">
                                        </div>
                                        <div class="col-md-7" x-show="kind === 'file'">
                                            <input type="file" name="file" accept="{{ $materialTypes }}" :disabled="kind !== 'file'"
                                                   @class(['form-control form-control-sm', 'is-invalid' => $isThisForm && $materialErrors->has('file')]) aria-label="File">
                                            <div class="option-help">PDF, Word, PowerPoint, Excel, CSV, text, ZIP or image, up to {{ $maxMegabytes }} MB. Only enrolled students can download it.</div>
                                        </div>
                                        <div class="col-md-7" x-show="kind === 'link'" x-cloak>
                                            <input type="url" name="url" maxlength="500" value="{{ $isThisForm ? old('url') : '' }}" :disabled="kind !== 'link'"
                                                   @class(['form-control form-control-sm', 'is-invalid' => $isThisForm && $materialErrors->has('url')]) placeholder="https://..." aria-label="Link">
                                        </div>
                                    </div>
                                    @if ($isThisForm && $materialErrors->any())
                                        <div class="field-error">{{ $materialErrors->first() }}</div>
                                    @endif
                                    <div class="mt-2 d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-accent">Add</button>
                                        <button type="button" class="btn btn-sm btn-link text-secondary" @click="addingMaterial = false">Cancel</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="list-group-item px-4 py-3 text-secondary small">No lectures in this section yet.</div>
                @endforelse
            </div>

            @if ($canEdit)
                <div class="card-body">
                    <button type="button" class="btn btn-sm btn-outline-accent" x-show="!adding" @click="adding = true"><i class="bi bi-plus-lg me-1"></i>Add a lecture</button>
                    <form method="POST" action="{{ route('instructor.courses.lectures.store', [$course, $section]) }}" class="border rounded p-3 bg-light" x-show="adding" x-cloak>
                        @csrf
                        @include('courses.instructor.partials.lecture-fields', ['formId' => "new-lecture-{$section->id}", 'lecture' => new \App\Models\Course\CourseLecture, 'posts' => $posts, 'errorBag' => $lectureErrors])
                        <div class="mt-2 d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-accent">Add lecture</button>
                            <button type="button" class="btn btn-sm btn-link text-secondary" @click="adding = false">Cancel</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    @empty
        <div class="empty-state text-center text-secondary py-5 mb-4">
            <i class="bi bi-list-ol display-6 d-block mb-3"></i>
            No sections yet. Start with the first week or module below.
        </div>
    @endforelse

    @if ($canEdit)
        <div class="card" id="new-section">
            <div class="card-body">
                <h3 class="card-title mb-3">Add a section</h3>
                @php($isThisForm = $failedForm === 'new-section')
                <form method="POST" action="{{ route('instructor.courses.sections.store', $course) }}" class="row g-2">
                    @csrf
                    <input type="hidden" name="form" value="new-section">
                    <div class="col-md-5">
                        <input type="text" name="title" maxlength="255" value="{{ $isThisForm ? old('title') : '' }}"
                               @class(['form-control', 'is-invalid' => $isThisForm && $sectionErrors->has('title')])
                               placeholder="e.g. Week {{ $course->sections->count() + 1 }}: Getting started" aria-label="Section title">
                        @if ($isThisForm)<div class="field-error">{{ $sectionErrors->first('title') }}</div>@endif
                    </div>
                    <div class="col-md-5">
                        <input type="text" name="description" maxlength="1000" value="{{ $isThisForm ? old('description') : '' }}"
                               class="form-control" placeholder="Short description (optional)" aria-label="Section description">
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>Add</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        // Class times are stored in UTC; show them in the instructor's own time zone in the datetime fields.
        document.querySelectorAll('input.local-datetime[data-utc]').forEach((input) => {
            const date = new Date(input.dataset.utc);
            if (Number.isNaN(date.getTime())) return;
            const pad = (number) => String(number).padStart(2, '0');
            input.value = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
        });
    </script>
@endpush
