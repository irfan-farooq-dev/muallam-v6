@extends('admin.layouts.app')

@section('title', 'Course changes')

@section('content')
    <p class="text-muted">
        Once a course is approved, its instructor can't change its main details (format, title, code, category, summary,
        description, cover image, price) without your approval. Approving applies the changes at once.
    </p>

    @forelse ($pending as $changeRequest)
        <div class="card mb-4" data-change-request="{{ $changeRequest->id }}" x-data="{ rejecting: @js($errors->has('review_note') && (int) old('change_request_id') === $changeRequest->id) }">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <div class="me-auto">
                    <h5 class="mb-0">
                        @if ($changeRequest->course)
                            <a href="{{ route('admin.courses.show', $changeRequest->course) }}">{{ $changeRequest->course->title }}</a>
                        @endif
                    </h5>
                    <div class="small text-muted">{{ $changeRequest->user?->name ?? 'Deleted member' }} &middot; asked <x-local-time :at="$changeRequest->updated_at" relative /></div>
                </div>
                <span class="badge bg-label-warning">{{ $changeRequest->status->label() }}</span>
            </div>
            <div class="card-body">
                <div class="mb-3"><span class="fw-semibold">Reason:</span> {!! nl2br(e($changeRequest->reason)) !!}</div>
                @include('courses.partials.change-request-diff', ['changeRequest' => $changeRequest, 'labels' => $labels])

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <form method="POST" action="{{ route('admin.course-changes.approve', $changeRequest) }}" data-confirm="Apply these changes to the course?" data-confirm-tone="primary">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="bx bx-check me-1"></i>Approve and apply</button>
                    </form>
                    <button type="button" class="btn btn-outline-danger" x-show="!rejecting" @click="rejecting = true">Turn down</button>
                </div>
                <form method="POST" action="{{ route('admin.course-changes.reject', $changeRequest) }}" class="mt-3" x-show="rejecting" x-cloak>
                    @csrf
                    <input type="hidden" name="change_request_id" value="{{ $changeRequest->id }}">
                    <label for="note-{{ $changeRequest->id }}" class="form-label">Why not? The instructor sees this.</label>
                    <textarea id="note-{{ $changeRequest->id }}" name="review_note" rows="3" maxlength="2000" @class(['form-control', 'is-invalid' => $errors->has('review_note')])>{{ old('review_note') }}</textarea>
                    <div class="invalid-feedback d-block">{{ $errors->first('review_note') }}</div>
                    <div class="mt-2 d-flex gap-2">
                        <button type="submit" class="btn btn-danger">Turn down</button>
                        <button type="button" class="btn btn-link" @click="rejecting = false">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    @empty
        <div class="card mb-4"><div class="card-body text-muted">No change requests waiting.</div></div>
    @endforelse

    @if ($recent->isNotEmpty())
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Recently decided</h5></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Course</th><th>Changed</th><th>Decision</th><th>By</th></tr></thead>
                    <tbody>
                        @foreach ($recent as $item)
                            <tr>
                                <td>{{ $item->course?->title ?? '—' }}<div class="small text-muted">{{ $item->user?->name }}</div></td>
                                <td class="small">{{ collect(array_keys($item->changes))->map(fn ($field) => $labels[$field] ?? $field)->implode(', ') }}</td>
                                <td>
                                    <span class="badge bg-label-{{ $item->status->tone() }}">{{ $item->status->label() }}</span>
                                    @if ($item->review_note)
                                        <div class="small text-muted mt-1">{{ \Illuminate\Support\Str::limit($item->review_note, 120) }}</div>
                                    @endif
                                </td>
                                <td class="small">{{ $item->reviewedBy?->name }}<div class="text-muted"><x-local-time :at="$item->reviewed_at" format="date" /></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
