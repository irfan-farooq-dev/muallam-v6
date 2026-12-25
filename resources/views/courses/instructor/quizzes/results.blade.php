@extends('layouts.member')

@section('title', $quiz->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.quizzes.edit', [$course, $quiz]) }}" class="btn btn-outline-accent"><i class="bi bi-pencil me-1"></i>Questions</a>
    <a href="{{ route('instructor.courses.quizzes.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to quizzes</a>
@endsection

@section('member_content')
    <p class="text-secondary mb-4">
        Results of <strong>{{ $quiz->title }}</strong> in {{ $course->title }}: each student's best attempt, pass mark {{ $course->pass_mark }}%.
        @if ($average !== null)
            Average {{ $average }}%, {{ $passedCount }} passed.
        @endif
    </p>

    <div class="card">
        @if ($students->isEmpty())
            <div class="card-body text-secondary small">No enrolled students yet.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr><th>Student</th><th class="text-end">Attempts</th><th class="text-end">Best score</th><th>Result</th><th>Last taken</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $row)
                            <tr data-student="{{ $row['enrollment']->user->id }}">
                                <td><div class="d-flex align-items-center gap-2"><x-user-avatar :user="$row['enrollment']->user" :size="28" />{{ $row['enrollment']->user->name }}</div></td>
                                <td class="text-end">{{ $row['attempts'] }}</td>
                                <td class="text-end">{{ $row['best'] ? $row['best']->percent.'%' : '—' }}</td>
                                <td>
                                    @if ($row['best'] === null)
                                        <span class="badge bg-label-secondary">Not taken</span>
                                    @elseif ($row['best']->passed)
                                        <span class="badge bg-label-success">Passed</span>
                                    @else
                                        <span class="badge bg-label-danger">Not passed yet</span>
                                    @endif
                                </td>
                                <td class="small">@if ($row['last'])<x-local-time :at="$row['last']" relative />@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
