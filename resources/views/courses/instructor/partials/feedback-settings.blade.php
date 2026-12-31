{{-- Who may use the feedback link without an account. A course that never had these set starts from its joining settings. --}}
@php
    $isUnset = $course->feedback_token === null;
    $domain = $isUnset ? $course->join_email_domain : $course->feedback_email_domain;
@endphp
<div class="fw-semibold mb-2">Students without a Muallam account</div>
<label for="feedback_email_domain" class="form-label small mb-1">University email domain</label>
<div class="input-group" style="max-width: 24rem">
    <span class="input-group-text">@</span>
    <input type="text" id="feedback_email_domain" name="feedback_email_domain" maxlength="100" value="{{ old('feedback_email_domain', $domain) }}"
           @class(['form-control', 'is-invalid' => $errors->has('feedback_email_domain')]) placeholder="e.g. pucit.edu.pk">
</div>
<div class="field-error">{{ $errors->first('feedback_email_domain') }}</div>
<div class="option-help">Only emails at this domain (or its subdomains) can answer through the link.</div>
@if ($hasRoster)
    <div class="form-check form-switch mt-3">
        <input class="form-check-input" type="checkbox" role="switch" id="feedback_roster_only" name="feedback_roster_only" value="1" @checked($errors->any() ? old('feedback_roster_only') : ($isUnset || $course->feedback_roster_only))>
        <label class="form-check-label" for="feedback_roster_only">Only students on the roster</label>
    </div>
    <div class="option-help">Their email must be on the roster, or be a university email that starts with a roll number on it. Without this, anyone at the university who has the link can answer.</div>
@endif
