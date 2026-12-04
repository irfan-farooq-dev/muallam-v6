@props(['value', 'count' => null])
{{-- Stars for a rating from 0 to 5 (halves shown), with the number, and the number of reviews when given. --}}
@php
    $value = (float) $value;
    $rounded = round($value * 2) / 2;
@endphp
<span {{ $attributes->class(['star-rating d-inline-flex align-items-center gap-1']) }}>
    <span class="star-rating-stars" role="img" aria-label="Rated {{ number_format($value, 1) }} out of 5">
        @for ($star = 1; $star <= 5; $star++)
            <i class="bi {{ $rounded >= $star ? 'bi-star-fill' : ($rounded >= $star - 0.5 ? 'bi-star-half' : 'bi-star') }}" aria-hidden="true"></i>
        @endfor
    </span>
    <strong>{{ number_format($value, 1) }}</strong>
    @if ($count !== null)
        <span class="text-secondary">({{ number_format($count) }} {{ \Illuminate\Support\Str::plural('review', $count) }})</span>
    @endif
</span>
