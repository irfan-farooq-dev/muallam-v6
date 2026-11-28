@extends('admin.layouts.app')

@section('title', $category->exists ? 'Edit course category' : 'Add course category')

@section('page_actions')
    <a href="{{ route('admin.course-categories.index') }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1"></i>All course categories</a>
@endsection

@section('content')
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    @if ($category->exists && $category->isSuggestion())
                        <div class="alert alert-warning small">
                            Suggested by {{ $category->suggestedBy?->name ?? 'a member' }} and not approved yet.
                            Turn on "Active" and save to approve it.
                        </div>
                    @endif

                    <form method="POST" novalidate
                          action="{{ $category->exists ? route('admin.course-categories.update', $category) : route('admin.course-categories.store') }}"
                          x-data="{ name: @js(old('name', $category->name ?? '')), slug: @js(old('slug', $category->slug ?? '')), slugTouched: @js($category->exists),
                                    toSlug(text) { return text.toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '').replace(/&/g, ' ').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); } }">
                        @csrf
                        @if ($category->exists)
                            @method('PUT')
                        @endif

                        <div class="mb-3">
                            <label for="name" class="form-label">Name</label>
                            <input type="text" id="name" name="name" maxlength="100" required x-model="name"
                                   @input="if (!slugTouched) slug = toSlug(name)"
                                   @class(['form-control', 'is-invalid' => $errors->has('name')])>
                            <div class="invalid-feedback">{{ $errors->first('name') }}</div>
                        </div>

                        <div class="mb-3">
                            <label for="slug" class="form-label">Link name</label>
                            <input type="text" id="slug" name="slug" maxlength="120" x-model="slug" @input="slugTouched = true"
                                   @class(['form-control', 'is-invalid' => $errors->has('slug')])>
                            <div class="invalid-feedback">{{ $errors->first('slug') }}</div>
                            <div class="form-text">Filled in from the name. Lowercase letters, numbers and hyphens; used in course list filters.</div>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description <span class="text-muted">(optional)</span></label>
                            <textarea id="description" name="description" rows="2" maxlength="300"
                                      @class(['form-control', 'is-invalid' => $errors->has('description')])>{{ old('description', $category->description) }}</textarea>
                            <div class="invalid-feedback">{{ $errors->first('description') }}</div>
                        </div>

                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                                   @checked(old('is_active', $category->is_active ?? true))>
                            <label class="form-check-label" for="is_active">Active (instructors can choose it for their courses)</label>
                        </div>

                        <button type="submit" class="btn btn-primary mt-3">{{ $category->exists ? 'Save changes' : 'Add course category' }}</button>
                    </form>
                </div>
            </div>
        </div>

        @if ($category->exists)
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-body small">
                        <div class="d-flex justify-content-between py-1"><span>Courses</span><strong>{{ $category->courses_count }}</strong></div>
                        <div class="d-flex justify-content-between py-1"><span>Created</span><strong><x-local-time :at="$category->created_at" format="date" /></strong></div>
                        @if ($category->suggestedBy)
                            <div class="d-flex justify-content-between py-1"><span>Suggested by</span><strong>{{ $category->suggestedBy->name }}</strong></div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
