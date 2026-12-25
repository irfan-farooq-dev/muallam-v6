{{-- Marks imported but not shown to students yet: $hiddenMarks (names), $from (the page to come back to). --}}
@if ($hiddenMarks !== [])
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-2" data-hidden-marks>
        <div class="me-auto">
            <div class="fw-semibold"><i class="bi bi-eye-slash me-1"></i>Students can't see these marks yet</div>
            <div class="small">{{ implode(', ', $hiddenMarks) }}</div>
        </div>
        <form method="POST" action="{{ route('instructor.courses.results.visibility', $course) }}"
              data-confirm="Show these marks to students, together with their sessional and total?">
            @csrf
            @method('PUT')
            <input type="hidden" name="results_visible" value="1">
            <input type="hidden" name="from" value="{{ $from }}">
            <button type="submit" class="btn btn-accent"><i class="bi bi-eye me-1"></i>Show to students</button>
        </form>
    </div>
@endif
