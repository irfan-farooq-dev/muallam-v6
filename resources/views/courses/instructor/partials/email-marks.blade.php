{{-- Results tab: every student's marks sheet by email, and how far that is. $marksEmails from StudentMarksSheet::emailOverview(). --}}
@php
    $names = fn ($entries) => $entries->map(fn ($entry) => $entry->name.' ('.$entry->roll_number.')')->implode(', ');
    $ready = $marksEmails['ready']->count();
    $students = trans_choice('{1} 1 student|[2,*] :count students', $ready);
    $seesAll = $course->results_visible && $hiddenMarks === [];
    $confirm = "Email the marks sheet to {$students}? Each student gets only their own marks, with the PDF attached."
        .($seesAll ? '' : ' It includes marks that students can\'t see on the site yet.')
        .($marksEmails['sent']->isEmpty() ? '' : ' Students who already got one get a new one.');
@endphp
<div class="card mb-4" data-email-marks>
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
        <h3 class="card-title mb-0 me-auto"><i class="bi bi-envelope me-1"></i>Email marks sheets</h3>
        @if ($marksEmails['queued']->isNotEmpty())
            <a href="{{ route('instructor.courses.results', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</a>
            <form method="POST" action="{{ route('instructor.courses.results.email-marks.stop', $course) }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger">Stop sending</button>
            </form>
        @else
            @if ($marksEmails['failed']->isNotEmpty())
                <form method="POST" action="{{ route('instructor.courses.results.email-marks', $course) }}">
                    @csrf
                    <input type="hidden" name="only" value="failed">
                    <button type="submit" class="btn btn-sm btn-outline-accent">Try the failed ones again</button>
                </form>
            @endif
            @if ($ready > 0)
                <form method="POST" action="{{ route('instructor.courses.results.email-marks', $course) }}" data-confirm="{{ $confirm }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-accent"><i class="bi bi-send me-1"></i>Email to all students</button>
                </form>
            @endif
        @endif
    </div>
    <div class="card-body small">
        @if ($marksEmails['queued']->isNotEmpty())
            <div class="fw-semibold mb-1"><i class="bi bi-hourglass-split me-1"></i>Sending: {{ $marksEmails['queued']->count() }} still to go</div>
            <div class="text-secondary">A few go out each minute. You can leave this page.</div>
        @else
            <div class="text-secondary">
                {{ $ready > 0 ? "Sends {$students} their own marks sheet as a PDF." : 'Nobody to email yet: students need marks and an email address.' }}
                To send just one, click the student's name below.
            </div>
        @endif
        @if ($marksEmails['sent']->isNotEmpty())
            <div class="text-success mt-2"><i class="bi bi-check2-circle me-1"></i>Sent to {{ trans_choice('{1} 1 student|[2,*] :count students', $marksEmails['sent']->count()) }}, last <x-local-time :at="$marksEmails['sent']->max('marks_emailed_at')" /></div>
        @endif
        @if ($marksEmails['failed']->isNotEmpty())
            <div class="text-danger mt-2"><i class="bi bi-exclamation-circle me-1"></i>Could not be sent: {{ $names($marksEmails['failed']) }}</div>
        @endif
        @if ($marksEmails['withoutEmail']->isNotEmpty())
            <details class="mt-2">
                <summary>No email address, left out: {{ $marksEmails['withoutEmail']->count() }}</summary>
                <div class="text-secondary mt-1">{{ $names($marksEmails['withoutEmail']) }}. Add emails on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a>.</div>
            </details>
        @endif
        @if ($marksEmails['withoutMarks']->isNotEmpty())
            <details class="mt-2">
                <summary>No marks yet, left out: {{ $marksEmails['withoutMarks']->count() }}</summary>
                <div class="text-secondary mt-1">{{ $names($marksEmails['withoutMarks']) }}.</div>
            </details>
        @endif
    </div>
</div>
