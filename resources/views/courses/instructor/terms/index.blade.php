@extends('layouts.member')

@section('title', 'Academic terms')

@section('page_actions')
    <a href="{{ route('instructor.terms.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>New term</a>
@endsection

@section('member_content')
    <p class="text-secondary">
        A term is a university semester: when classes run, and the breaks, exam weeks, holidays and deadlines from the
        university's calendar. Enter it once and pick it on the Schedule tab of every course you teach that semester.
    </p>

    <div class="card mb-4">
        <div class="card-header"><h3 class="card-title mb-0">Your terms</h3></div>
        @if ($myTerms->isEmpty())
            <div class="card-body text-secondary">You haven't added a term yet.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Term</th><th>Classes</th><th>Calendar</th><th>Courses</th></tr></thead>
                    <tbody>
                        @foreach ($myTerms as $term)
                            <tr data-term="{{ $term->id }}">
                                <td>
                                    <a href="{{ route('instructor.terms.edit', $term) }}" class="fw-semibold">{{ $term->name }}</a>
                                    @if ($term->is_shared)
                                        <span class="badge bg-label-info ms-1">Shared</span>
                                    @endif
                                    @if ($term->institution)
                                        <div class="small text-secondary">{{ $term->institution }}</div>
                                    @endif
                                </td>
                                <td class="small text-nowrap">{{ $term->datesLabel() }}</td>
                                <td class="small">{{ trans_choice('{0} No entries|{1} 1 entry|[2,*] :count entries', $term->events_count) }}</td>
                                <td>{{ $term->courses_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($sharedTerms->isNotEmpty())
        <div class="card">
            <div class="card-header"><h3 class="card-title mb-0">Shared by other instructors</h3></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Term</th><th>Classes</th><th>By</th></tr></thead>
                    <tbody>
                        @foreach ($sharedTerms as $term)
                            <tr>
                                <td>
                                    <span class="fw-semibold">{{ $term->name }}</span>
                                    @if ($term->institution)
                                        <div class="small text-secondary">{{ $term->institution }}</div>
                                    @endif
                                </td>
                                <td class="small text-nowrap">{{ $term->datesLabel() }}</td>
                                <td class="small">{{ $term->owner?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body small text-secondary">You can pick these on a course's Schedule tab; only their owners can change them.</div>
        </div>
    @endif
@endsection
