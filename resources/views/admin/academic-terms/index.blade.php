@extends('admin.layouts.app')

@section('title', 'Academic terms')

@section('content')
    <p class="text-muted">
        University semesters instructors entered for their classes. They need no approval; you can still correct any
        of them (changes update the classes of every course that follows the term).
    </p>

    <div class="card">
        @if ($terms->isEmpty())
            <div class="card-body text-muted">No terms yet.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Term</th><th>Classes</th><th>By</th><th>Calendar entries</th><th>Courses</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($terms as $term)
                            <tr>
                                <td>
                                    <span class="fw-semibold">{{ $term->name }}</span>
                                    @if ($term->is_shared)
                                        <span class="badge bg-label-info ms-1">Shared</span>
                                    @endif
                                    @if ($term->institution)
                                        <div class="small text-muted">{{ $term->institution }}</div>
                                    @endif
                                </td>
                                <td class="small text-nowrap">{{ $term->datesLabel() }}</td>
                                <td class="small">{{ $term->owner?->name ?? '—' }}</td>
                                <td>{{ $term->events_count }}</td>
                                <td>{{ $term->courses_count }}</td>
                                <td class="text-end">
                                    <a href="{{ route('instructor.terms.edit', $term) }}" class="btn btn-sm btn-outline-primary" aria-label="Edit {{ $term->name }}"><i class="bx bx-edit-alt"></i></a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
