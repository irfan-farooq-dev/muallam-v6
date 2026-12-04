{{--
    The fields a change request changes: current value, then the proposed one. Used in the studio and the admin panel.
    Expects $changeRequest and $labels (CourseChangeRequests::labels()).
--}}
@php($display = fn (string $field, mixed $value): string => \App\Services\Course\CourseChangeRequests::display($field, $value))
<div class="table-responsive">
    <table class="table table-sm align-top mb-0 change-request-diff">
        <thead>
            <tr><th style="width: 18%">Detail</th><th style="width: 41%">Now</th><th>Proposed</th></tr>
        </thead>
        <tbody>
            @foreach ($labels as $field => $label)
                @continue(! array_key_exists($field, $changeRequest->changes))
                @php($before = $changeRequest->previous[$field] ?? null)
                @php($after = $changeRequest->changes[$field])
                <tr data-change-field="{{ $field }}">
                    <th scope="row" class="fw-semibold small">{{ $label }}</th>
                    @foreach ([$before, $after] as $value)
                        <td class="small text-break">
                            @if ($field === 'thumbnail' && $value)
                                <img src="{{ $display($field, $value) }}" alt="" class="rounded" style="max-width: 200px">
                            @else
                                {!! nl2br(e($display($field, $value))) !!}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
