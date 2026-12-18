@extends('admin.layouts.app')

@section('title', 'Academic terms')

@section('page_actions')
    <a href="{{ route('admin.academic-terms.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i>Add term</a>
@endsection

@section('content')
    <p class="text-muted">
        University semesters, entered from the university's calendar. Instructors pick a term for their class, and its
        classes are made from their weekly timetable, leaving out breaks, exam weeks and holidays.
    </p>

    <div class="card">
        @if ($terms->isEmpty())
            <div class="card-body text-muted">No terms yet.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Term</th><th>Classes</th><th>Calendar entries</th><th>Courses</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($terms as $term)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.academic-terms.edit', $term) }}" class="fw-semibold">{{ $term->name }}</a>
                                    @if ($term->institution)
                                        <div class="small text-muted">{{ $term->institution }}</div>
                                    @endif
                                </td>
                                <td class="small text-nowrap">{{ $term->datesLabel() }}</td>
                                <td>{{ $term->events_count }}</td>
                                <td>{{ $term->courses_count }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.academic-terms.edit', $term) }}" class="btn btn-sm btn-outline-primary" aria-label="Edit {{ $term->name }}"><i class="bx bx-edit-alt"></i></a>
                                    <form method="POST" action="{{ route('admin.academic-terms.destroy', $term) }}" class="d-inline"
                                          data-confirm="{{ 'Delete the term "'.$term->name.'"? Courses that follow it keep their classes but no longer follow its calendar.' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $term->name }}"><i class="bx bx-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
