{{-- Can students see their marks? $hiddenMarks (names not shown yet), $studentsSeeMarks, $from (the page to come back to). --}}
@if ($hiddenMarks !== [] || $studentsSeeMarks || ($from === 'results' && $assessments->isNotEmpty()))
    <div @class(['alert d-flex flex-wrap align-items-center gap-2', 'alert-success' => $course->results_visible && $hiddenMarks === [], 'alert-info' => ! $course->results_visible || $hiddenMarks !== []]) data-marks-visibility @if ($hiddenMarks !== []) data-hidden-marks @endif>
        <div class="me-auto">
            @if ($hiddenMarks !== [])
                <div class="fw-semibold"><i class="bi bi-eye-slash me-1"></i>Students can't see these marks yet</div>
                <div class="small">{{ implode(', ', $hiddenMarks) }}</div>
            @elseif ($course->results_visible)
                <div class="fw-semibold"><i class="bi bi-eye me-1"></i>Students can see their marks</div>
                <div class="small">Changes you save show at once. Hide them while you are still updating.</div>
            @elseif ($studentsSeeMarks)
                <div class="fw-semibold"><i class="bi bi-eye me-1"></i>Students see the marks of each activity</div>
                <div class="small">Their sessional and total are not shown yet.</div>
            @else
                <div class="fw-semibold"><i class="bi bi-eye-slash me-1"></i>Students can't see their marks</div>
            @endif
        </div>
        @if ($hiddenMarks !== [] || ! $course->results_visible)
            <form method="POST" action="{{ route('instructor.courses.results.visibility', $course) }}"
                  data-confirm="Show marks to students, together with their sessional and total?">
                @csrf
                @method('PUT')
                <input type="hidden" name="results_visible" value="1">
                <input type="hidden" name="from" value="{{ $from }}">
                <button type="submit" class="btn btn-accent"><i class="bi bi-eye me-1"></i>Show to students</button>
            </form>
        @endif
        @if ($studentsSeeMarks)
            <form method="POST" action="{{ route('instructor.courses.results.visibility', $course) }}"
                  data-confirm="Hide all marks from students? Nothing is deleted; you can show them again at any time.">
                @csrf
                @method('PUT')
                <input type="hidden" name="results_visible" value="0">
                <input type="hidden" name="from" value="{{ $from }}">
                <button type="submit" class="btn btn-danger"><i class="bi bi-eye-slash me-1"></i>Hide from students</button>
            </form>
        @endif
    </div>
@endif
