@extends('layouts.app')

@section('title', $certificate ? 'Certificate: '.$certificate->course_title : 'Check a certificate')
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section">
        <div class="container site-container" style="max-width: 720px;">
            <h1 class="h3 mb-4"><i class="bi bi-patch-check me-2 text-primary"></i>Check a certificate</h1>

            @if ($certificate)
                @php($valid = ! $certificate->isRevoked())
                <div @class(['card mb-4 certificate-check', 'border-success' => $valid, 'border-danger' => ! $valid]) data-certificate-status="{{ $valid ? 'valid' : 'revoked' }}">
                    <div class="card-body p-4">
                        @if ($valid)
                            <div class="alert alert-success d-flex align-items-center gap-2 mb-4"><i class="bi bi-check-circle-fill fs-5"></i>This certificate is valid.</div>
                        @else
                            <div class="alert alert-danger mb-4">
                                <div class="d-flex align-items-center gap-2"><i class="bi bi-x-circle-fill fs-5"></i>This certificate was withdrawn and is no longer valid.</div>
                                @if ($certificate->revoked_reason)
                                    <div class="small mt-1">{{ $certificate->revoked_reason }}</div>
                                @endif
                            </div>
                        @endif

                        <dl class="row mb-0">
                            <dt class="col-sm-4 text-secondary fw-normal">Awarded to</dt>
                            <dd class="col-sm-8 fs-5 fw-semibold">{{ $certificate->student_name }}</dd>
                            <dt class="col-sm-4 text-secondary fw-normal">Course</dt>
                            <dd class="col-sm-8">
                                @if ($certificate->course && in_array($certificate->course->status, \App\Enums\Course\CourseStatus::listed(), true))
                                    <a href="{{ route('courses.show', $certificate->course) }}">{{ $certificate->course_title }}</a>
                                @else
                                    {{ $certificate->course_title }}
                                @endif
                                <div class="small text-secondary">{{ $certificate->delivery_mode->label() }} course</div>
                            </dd>
                            @if ($certificate->instructor_name)
                                <dt class="col-sm-4 text-secondary fw-normal">Instructor</dt>
                                <dd class="col-sm-8">{{ $certificate->instructor_name }}</dd>
                            @endif
                            <dt class="col-sm-4 text-secondary fw-normal">Issued</dt>
                            <dd class="col-sm-8"><x-local-time :at="$certificate->issued_at" format="long-date" /></dd>
                            <dt class="col-sm-4 text-secondary fw-normal">Certificate ID</dt>
                            <dd class="col-sm-8 font-monospace mb-0">{{ $certificate->code }}</dd>
                        </dl>

                        @if ($valid)
                            <a href="{{ route('certificates.download', $certificate->code) }}" class="btn btn-accent mt-4" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-1"></i>Open the certificate (PDF)</a>
                        @endif
                    </div>
                </div>
            @elseif ($code !== '')
                <div class="alert alert-warning" data-certificate-status="missing">
                    <i class="bi bi-question-circle me-1"></i>No certificate has the ID <strong class="font-monospace">{{ $code }}</strong>. Check the ID printed at the bottom of the certificate.
                </div>
            @endif

            <form method="GET" action="{{ route('certificates.lookup') }}" class="card" role="search">
                <div class="card-body">
                    <label for="certificate-code" class="form-label">Certificate ID</label>
                    <div class="d-flex gap-2">
                        <input type="text" id="certificate-code" name="code" class="form-control font-monospace text-uppercase" placeholder="e.g. K7QM-4XPA-R2TB" maxlength="20" autocomplete="off" required>
                        <button type="submit" class="btn btn-outline-accent text-nowrap">Check</button>
                    </div>
                    <div class="form-text">Certificates from {{ config('app.name') }} courses have their ID at the bottom.</div>
                </div>
            </form>
        </div>
    </section>
@endsection
