{{--
    A course's classes grouped like a university plan ("Before the midterm" / "After the midterm"), numbered within each
    group and overall. $manage adds the instructor's actions (edit, call off, back on, delete make-up classes).
--}}
@php
    $manage ??= false;
    $today = \Carbon\CarbonImmutable::today();
    $heldTotal = collect($plan)->flatMap(fn (array $group) => $group['rows'])->whereNotNull('number')->count();
@endphp
<div data-class-plan>
    @if ($plan === [] || $heldTotal === 0 && collect($plan)->every(fn (array $group) => $group['rows'] === []))
        <div class="card"><div class="card-body text-secondary">No classes yet.{{ $manage ? ' Choose the term and add the weekly class times above.' : '' }}</div></div>
    @else
        <p class="small text-secondary mb-2">{{ trans_choice('{1} 1 class|[2,*] :count classes', $heldTotal) }}{{ count($plan) > 1 ? ': '.collect($plan)->map(fn (array $group) => collect($group['rows'])->whereNotNull('number')->count().' '.\Illuminate\Support\Str::lower($group['label']))->implode(', ') : '' }}.</p>
        @foreach ($plan as $group)
            <div class="card mb-4">
                @if ($group['label'])
                    <div class="card-header"><h3 class="card-title mb-0">{{ $group['label'] }}</h3></div>
                @endif
                @if ($group['rows'] === [])
                    <div class="card-body text-secondary small">No classes.</div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0 class-plan-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="text-nowrap">No.</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Time</th>
                                    <th scope="col">Lesson</th>
                                    @if ($manage)
                                        <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($group['rows'] as $row)
                                    @php($session = $row['session'])
                                    <tr @class(['text-secondary' => $session->isCancelled(), 'table-active' => ! $session->isCancelled() && $session->held_on->equalTo($today)]) data-class-session="{{ $session->id }}">
                                        <td class="text-nowrap">
                                            @if ($row['number'])
                                                {{ $row['number'] }}@if (count($plan) > 1)<span class="small text-secondary"> ({{ $row['overall'] }})</span>@endif
                                            @else
                                                &ndash;
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            <span @class(['text-decoration-line-through' => $session->isCancelled()])>{{ $session->held_on->format('D j M Y') }}</span>
                                            @if ($session->isMakeup())
                                                <span class="badge bg-label-info ms-1">Make-up</span>
                                            @elseif ($session->isMoved())
                                                <span class="badge bg-label-info ms-1" title="Moved from {{ $session->timetable_at->format('D j M, H:i') }}">Moved</span>
                                            @endif
                                            @if ($session->isCancelled())
                                                <div class="small"><i class="bi bi-x-circle me-1"></i>No class{{ $session->note ? ': '.$session->note : '' }}</div>
                                            @elseif ($session->note)
                                                <div class="small text-secondary">{{ $session->note }}</div>
                                            @endif
                                        </td>
                                        <td class="text-nowrap small">
                                            {{ $session->timeLabel() }}
                                            @if ($session->room)
                                                <div class="text-secondary">{{ $session->room }}</div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            @if ($session->lecture)
                                                @if ($manage)
                                                    {{ $session->lecture->title }}
                                                @else
                                                    <a href="{{ route('classroom.show', [$course, $session->lecture]) }}">{{ $session->lecture->title }}</a>
                                                @endif
                                            @endif
                                        </td>
                                        @if ($manage)
                                            <td class="text-end text-nowrap">
                                                <a href="{{ route('instructor.courses.schedule', [$course, 'edit' => $session->id]) }}#class-form" class="btn btn-sm btn-outline-secondary" title="Edit, move or link a lesson" aria-label="Edit the class of {{ $session->held_on->format('j M') }}"><i class="bi bi-pencil"></i></a>
                                                @if ($session->isCancelled())
                                                    <form method="POST" action="{{ route('instructor.courses.schedule.sessions.restore', [$course, $session]) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-accent" title="Hold this class after all">Back on</button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('instructor.courses.schedule.sessions.cancel', [$course, $session]) }}" class="d-inline"
                                                          x-data @submit.prevent="const note = prompt('Call off the class of {{ $session->held_on->format('D j M') }}? Reason for students (optional):'); if (note !== null) { $el.querySelector('[name=note]').value = note; $el.submit(); }">
                                                        @csrf
                                                        <input type="hidden" name="note" value="">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Call this class off">Call off</button>
                                                    </form>
                                                @endif
                                                @if ($session->isMakeup())
                                                    <form method="POST" action="{{ route('instructor.courses.schedule.sessions.destroy', [$course, $session]) }}" class="d-inline" data-confirm="Delete this make-up class?">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete this make-up class"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach
    @endif
</div>
