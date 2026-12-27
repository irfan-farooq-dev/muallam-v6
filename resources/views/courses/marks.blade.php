@extends('layouts.app')

@section('title', 'Marks · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section classroom">
        <div class="container-fluid site-container classroom-page">
            <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], ['Marks']]" />

            <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                <h1 class="h3 mb-0 me-auto"><i class="bi bi-award me-2"></i>Your marks</h1>
                @include('courses.partials.classroom-pages', ['current' => 'marks'])
            </div>

            @if ($entry === null)
                <div class="alert alert-warning" data-not-matched>
                    <strong>Your account isn't matched to the class list yet.</strong>
                    Send your teacher your roll number and the email you signed up with ({{ auth()->user()->email }}); your marks show here once they match you.
                </div>
            @elseif ($result === null)
                <div class="alert alert-info">Your teacher hasn't shown the marks yet.</div>
            @else
                @php
                    $number = fn ($value) => \App\Models\Course\CourseAssessment::number((float) $value);
                    $row = $result['row'];
                    $percent = $markedWeight > 0 ? round((float) $row['total'] / $markedWeight * 100, 1) : null;
                    $tone = fn (float $share) => $share >= 75 ? 'success' : ($share >= 50 ? 'warning' : 'danger');
                @endphp

                <div class="row g-4">
                    <div class="col-lg-4">
                        <div class="card" data-marks-summary>
                            <div class="card-body">
                                @if ($entry->isDropped())
                                    <div class="alert alert-danger small">You are marked as dropped from this class. Ask your teacher if this is a mistake.</div>
                                @endif
                                <div class="fw-semibold">{{ $entry->name }}</div>
                                <div class="small text-secondary font-monospace mb-3">{{ $entry->roll_number }}</div>
                                <div class="text-center">
                                    <svg class="attendance-ring" viewBox="0 0 36 36" role="img" aria-label="{{ $percent === null ? 'No marks yet' : $number($percent).'% of the marks given so far' }}">
                                        <circle cx="18" cy="18" r="15.9" />
                                        @if ($percent)
                                            <circle class="ring-{{ $tone($percent) }}" cx="18" cy="18" r="15.9" pathLength="100" transform="rotate(-90 18 18)" stroke-dasharray="{{ $percent }} {{ 100 - $percent }}" />
                                        @endif
                                        <text x="18" y="18">{{ $percent === null ? '–' : $number($percent).'%' }}</text>
                                    </svg>
                                    <div class="h4 mt-3 mb-0">{{ $row['total'] === null ? '–' : $number($row['total']) }} / {{ $number($markedWeight) }}</div>
                                    <div class="small text-secondary">of the marks given so far{{ $markedWeight < $result['weight'] ? '; the course has '.$number($result['weight']).' in total' : '' }}</div>
                                </div>
                                <ul class="list-unstyled border-top mt-3 pt-3 mb-0 small">
                                    @foreach ($result['assessments'] as $part)
                                        <li class="d-flex justify-content-between gap-2 py-1">
                                            <span>{{ $part->name }}</span>
                                            <span class="fw-semibold text-nowrap">{{ $row['parts'][$part->id]['score'] === null ? '–' : $number($row['parts'][$part->id]['score']) }} / {{ $number($part->weight) }}</span>
                                        </li>
                                    @endforeach
                                    @if ($result['sessionalWeight'] > 0)
                                        <li class="d-flex justify-content-between gap-2 pt-2 mt-1 border-top text-secondary">
                                            <span>Sessional</span>
                                            <span class="text-nowrap">{{ $row['sessional'] === null ? '–' : $number($row['sessional']) }} / {{ $number($result['sessionalWeight']) }}</span>
                                        </li>
                                    @endif
                                </ul>
                                <a href="{{ route('classroom.marks.pdf', $course) }}" class="btn btn-outline-accent w-100 mt-3" data-marks-pdf><i class="bi bi-file-earmark-pdf me-1"></i>Download as PDF</a>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-8" data-my-result>
                        @foreach ($result['assessments'] as $part)
                            @php
                                $cell = $row['parts'][$part->id];
                            @endphp
                            <div class="card mb-4" data-my-part="{{ $part->name }}">
                                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                                    <h2 class="h6 mb-0 me-auto">{{ $part->name }}
                                        <span class="small text-secondary fw-normal">{{ $cell['detail'] }}{{ $part->held_on ? ', '.$part->held_on->format('j M Y') : '' }}</span>
                                    </h2>
                                    <span class="fw-semibold text-nowrap">{{ $cell['score'] === null ? '–' : $number($cell['score']) }} / {{ $number($part->weight) }}</span>
                                </div>
                                @if ($cell['items'] !== [])
                                    <ul class="list-group list-group-flush small">
                                        @foreach ($cell['items'] as $item)
                                            @php
                                                $share = $item['total'] > 0 ? min(100, round($item['obtained'] / $item['total'] * 100, 1)) : 0;
                                            @endphp
                                            <li @class(['list-group-item d-flex align-items-center gap-3', 'text-secondary' => ! $item['counted']]) data-my-mark="{{ $item['title'] }}">
                                                <span class="my-mark-title">{{ $item['title'] }}@unless ($item['counted']) <span class="badge bg-label-secondary fw-normal">Not counted</span>@endunless</span>
                                                <span class="progress flex-grow-1 d-none d-sm-flex" style="height: 6px" aria-hidden="true">
                                                    <span class="progress-bar bg-{{ $item['counted'] ? $tone($share) : 'secondary' }}" style="width: {{ $share }}%"></span>
                                                </span>
                                                @if ($item['absent'])
                                                    <span @class(['my-mark-value ms-auto', 'text-danger' => $item['counted']])>Absent{{ $item['note'] ? ' ('.$item['note'].')' : '' }}</span>
                                                @else
                                                    <span class="my-mark-value ms-auto text-nowrap">{{ $number($item['obtained']) }} / {{ $number($item['total']) }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($part->count_best && collect($cell['items'])->contains('counted', false))
                                        <div class="card-body small text-secondary py-2 border-top">Your best {{ $part->count_best }} count.</div>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>
@endsection
