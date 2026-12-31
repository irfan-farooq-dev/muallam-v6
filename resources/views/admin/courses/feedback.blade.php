@extends('admin.layouts.app')

@section('title', 'Feedback: '.$course->title)

@section('page_actions')
    <a href="{{ route('admin.courses.show', $course) }}" class="btn btn-outline-secondary"><i class="bx bx-arrow-back me-1"></i>Back to the course</a>
@endsection

@section('content')
    <div class="alert alert-warning">
        <i class="bx bx-lock-alt me-1"></i>Only admins see these names. {{ $course->instructor->name }} sees the answers without them, and students were told so. Please don't pass names on.
    </div>

    <div class="card">
        <div class="card-header"><h5 class="mb-0">Responses <span class="badge bg-label-secondary ms-1">{{ $responses->total() }}</span></h5></div>
        @forelse ($responses as $response)
            @php
                $answers = $response->answers;
                $written = array_intersect_key(\App\Services\Course\FeedbackQuestions::TEXTS, $answers);
            @endphp
            <details class="border-top px-4 py-3" data-feedback-response>
                <summary>
                    <strong>{{ $response->rosterEntry?->name ?? $response->user?->name ?? $response->email ?? 'Deleted account' }}</strong>
                    @if ($response->rosterEntry)<span class="font-monospace small ms-1">{{ $response->rosterEntry->roll_number }}</span>@endif
                    <span class="badge bg-label-warning ms-1">{{ $answers['overall'] }} / 5</span>
                    @if ($written !== [])<i class="bx bx-comment ms-1" title="Wrote comments"></i>@endif
                    <span class="small text-secondary d-block">{{ $response->email ?? $response->user?->email ?? $response->rosterEntry?->email }} &middot; {{ $response->is_from_link ? 'by email link' : 'in the classroom' }} &middot; <x-local-time :at="$response->created_at" /></span>
                </summary>
                <div class="table-responsive mt-3">
                    <table class="table table-sm mb-3">
                        <tbody>
                            @foreach (\App\Services\Course\FeedbackQuestions::ratings() as $key => $label)
                                <tr><td>{{ $label }}</td><td class="text-end text-nowrap">{{ isset($answers[$key]) ? $answers[$key].' / 5' : '—' }}</td></tr>
                            @endforeach
                            @foreach (\App\Services\Course\FeedbackQuestions::CHOICES as $key => $question)
                                <tr><td>{{ $question['label'] }}</td><td class="text-end text-nowrap">{{ $question['options'][$answers[$key] ?? ''] ?? '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @foreach ($written as $key => $label)
                    <div class="fw-semibold small">{{ $label }}</div>
                    <p class="mb-2" style="overflow-wrap: anywhere">{!! nl2br(e($answers[$key])) !!}</p>
                @endforeach
            </details>
        @empty
            <div class="card-body text-secondary">No feedback yet.</div>
        @endforelse
        @if ($responses->hasPages())
            <div class="card-footer">{{ $responses->links() }}</div>
        @endif
    </div>
@endsection
