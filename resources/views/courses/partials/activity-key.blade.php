{{-- What the activity icons on attendance dates mean. $activitiesByClass: class id => activities. --}}
@php
    $activityTypes = collect($activitiesByClass)->flatten()->unique(fn ($activity) => mb_strtolower($activity->activity_type));
@endphp
@if ($activityTypes->isNotEmpty())
    <span data-activity-key>
        <span class="attendance-key has-activity me-1"></span>
        @foreach ($activityTypes as $activity)
            <span class="me-2 text-nowrap"><i class="bi {{ $activity->typeIcon() }} me-1" aria-hidden="true"></i>{{ $activity->activity_type }}</span>
        @endforeach
    </span>
@endif
