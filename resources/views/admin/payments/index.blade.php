@extends('admin.layouts.app')

@section('title', 'Payments')

@section('content')
    @php($money = fn (float $amount, string $currency): string => \App\Services\Course\CoursePricing::format($amount, $currency))

    @unless (app(\App\Services\Payments\StripeCheckout::class)->isConfigured())
        <div class="alert alert-info"><i class="bx bx-info-circle me-1"></i>Card payments are off: add <code>STRIPE_SECRET</code> and <code>STRIPE_WEBHOOK_SECRET</code> to the site's <code>.env</code> to turn them on.</div>
    @endunless

    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0">Received by card</h5></div>
                <div class="card-body">
                    @forelse ($totals as $total)
                        <div class="d-flex justify-content-between py-1">
                            <span>{{ $total->payments_count }} {{ \Illuminate\Support\Str::plural('payment', $total->payments_count) }}</span>
                            <strong>{{ $money((float) $total->total, $total->currency) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between small text-muted pb-2">
                            <span>Muallam's commission ({{ rtrim(rtrim(number_format($commission, 2), '0'), '.') }}%)</span>
                            <span>{{ $money((float) $total->fees, $total->currency) }}</span>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No card payments yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card h-100" id="owed">
                <div class="card-header"><h5 class="mb-0">Owed to instructors</h5></div>
                @if ($owed->isEmpty())
                    <div class="card-body text-muted">Nothing to pay out.</div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr><th>Instructor</th><th class="text-end">Payments</th><th class="text-end">Their share</th><th></th></tr>
                            </thead>
                            <tbody>
                                @foreach ($owed as $row)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $row->instructor?->name }}</div>
                                            <div class="small text-muted">{{ $row->instructor?->email }}</div>
                                        </td>
                                        <td class="text-end">{{ $row->payments_count }}</td>
                                        <td class="text-end fw-semibold">{{ $money((float) $row->owed, $row->currency) }}</td>
                                        <td class="text-end">
                                            <form method="POST" action="{{ route('admin.payments.payout', $row->instructor_id) }}"
                                                  data-confirm="{{ 'Mark '.$money((float) $row->owed, $row->currency).' as paid out to '.$row->instructor?->name.'? Do this after you have sent them the money.' }}"
                                                  data-confirm-tone="primary">
                                                @csrf
                                                <input type="hidden" name="currency" value="{{ $row->currency }}">
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Mark as paid out</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.payments.index') }}" class="row g-2 align-items-end" role="search">
                <div class="col-md-6">
                    <label for="search" class="form-label small">Search</label>
                    <input type="search" id="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Course, student or promo code">
                </div>
                <div class="col-md-4">
                    <label for="status" class="form-label small">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">All</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                    @if (array_filter($filters))
                        <a href="{{ route('admin.payments.index') }}" class="btn btn-outline-secondary" title="Clear filters"><i class="bx bx-x"></i></a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Course</th>
                        <th>Student</th>
                        <th class="text-end">Amount</th>
                        <th class="text-end">Instructor's share</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="small text-nowrap"><x-local-time :at="$payment->paid_at ?? $payment->created_at" /></td>
                            <td style="min-width: 200px;">
                                @if ($payment->course)
                                    <a href="{{ route('admin.courses.show', $payment->course) }}">{{ $payment->course_title }}</a>
                                @else
                                    {{ $payment->course_title }}
                                @endif
                                <div class="small text-muted">{{ $payment->instructor?->name }}</div>
                            </td>
                            <td>
                                {{ $payment->user?->name ?? 'Deleted member' }}
                                <div class="small text-muted">{{ $payment->user?->email }}</div>
                            </td>
                            <td class="text-end text-nowrap">
                                {{ $payment->amountLabel() }}
                                @if ((float) $payment->discount_amount > 0)
                                    <div class="small text-muted"><del>{{ $payment->amountLabel('list_amount') }}</del> · {{ $payment->promo_code }}</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                {{ $payment->amountLabel('instructor_amount') }}
                                @if ($payment->paid_out_at)
                                    <div class="small text-success">paid out <x-local-time :at="$payment->paid_out_at" format="date" /></div>
                                @endif
                            </td>
                            <td><span class="badge bg-label-{{ $payment->status->tone() }}">{{ $payment->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">No payments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($payments->hasPages())
            <div class="card-body border-top">{{ $payments->links() }}</div>
        @endif
    </div>
@endsection
