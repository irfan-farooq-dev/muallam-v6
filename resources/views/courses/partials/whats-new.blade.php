{{--
    "What's new" notes from the instructor, newest first: the newest one open, older ones folded.
    Expects $updates (newest first, already limited).
--}}
<div class="course-updates" data-whats-new>
    @foreach ($updates as $item)
        <details class="course-update" @if ($loop->first) open @endif>
            <summary>
                <span class="fw-semibold">{{ $item->title }}</span>
                <span class="small text-secondary ms-1"><x-local-time :at="$item->created_at" format="date" /></span>
            </summary>
            <div class="small mt-2">{!! nl2br(e($item->body)) !!}</div>
        </details>
    @endforeach
</div>
