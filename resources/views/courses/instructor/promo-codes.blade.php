@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @php($promoErrors = $errors->getBag('promo'))

    @include('courses.instructor.partials.tabs', ['course' => $course])

    <p class="text-secondary mb-4">
        Give a discount to boost sales: share a code (or its link, which fills it in) with a group, an event or your followers,
        or run a sale that every visitor gets without typing anything. The course costs {{ $course->priceLabel() }}.
    </p>

    @if ($canEdit)
        <div class="card mb-4" id="new-promo-code" x-data="{ type: @js(old('discount_type', \App\Enums\Course\PromoDiscountType::Percent->value)) }">
            <div class="card-header"><h3 class="card-title mb-0">New promo code</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('instructor.courses.promo-codes.store', $course) }}" class="row g-3">
                    @csrf
                    <input type="hidden" name="timezone" x-init="$el.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'">
                    <div class="col-sm-6 col-lg-3">
                        <label for="code" class="form-label small fw-semibold">Code</label>
                        <input type="text" id="code" name="code" maxlength="30" value="{{ old('code') }}" required autocomplete="off"
                               @class(['form-control join-code-input', 'is-invalid' => $promoErrors->has('code')]) placeholder="e.g. LAUNCH30">
                        <div class="field-error">{{ $promoErrors->first('code') }}</div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="discount_type" class="form-label small fw-semibold">Discount</label>
                        <select id="discount_type" name="discount_type" class="form-select" x-model="type">
                            @foreach (\App\Enums\Course\PromoDiscountType::cases() as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="discount_value" class="form-label small fw-semibold">
                            <span x-text="type === 'percent' ? 'Percent off' : @js($course->currency.' off')">Percent off</span>
                        </label>
                        <input type="number" id="discount_value" name="discount_value" step="0.01" min="0.01" value="{{ old('discount_value') }}" required
                               @class(['form-control', 'is-invalid' => $promoErrors->has('discount_value')]) :placeholder="type === 'percent' ? 'e.g. 30' : 'e.g. 1000'">
                        <div class="option-help">100% off makes the course free with this code.</div>
                        <div class="field-error">{{ $promoErrors->first('discount_value') }}</div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="max_uses" class="form-label small fw-semibold">Uses <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="number" id="max_uses" name="max_uses" min="1" value="{{ old('max_uses') }}"
                               @class(['form-control', 'is-invalid' => $promoErrors->has('max_uses')]) placeholder="No limit">
                        <div class="option-help">e.g. the first 20 students.</div>
                        <div class="field-error">{{ $promoErrors->first('max_uses') }}</div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="starts_at" class="form-label small fw-semibold">Starts <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="datetime-local" id="starts_at" name="starts_at" value="{{ old('starts_at') }}"
                               @class(['form-control', 'is-invalid' => $promoErrors->has('starts_at')])>
                        <div class="field-error">{{ $promoErrors->first('starts_at') }}</div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="expires_at" class="form-label small fw-semibold">Ends <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="datetime-local" id="expires_at" name="expires_at" value="{{ old('expires_at') }}"
                               @class(['form-control', 'is-invalid' => $promoErrors->has('expires_at')])>
                        <div class="option-help">A deadline makes people decide sooner.</div>
                        <div class="field-error">{{ $promoErrors->first('expires_at') }}</div>
                    </div>
                    <div class="col-lg-6 d-flex align-items-center">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_public" name="is_public" value="1" @checked(old('is_public'))>
                            <label class="form-check-label" for="is_public">
                                <span class="fw-semibold">Run it as a sale</span>
                                <span class="d-block small text-secondary">Everyone sees the lower price on the course page, no code needed.</span>
                            </label>
                        </div>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-accent"><i class="bi bi-tag me-1"></i>Create the code</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0">Your codes <span class="badge bg-label-primary ms-1">{{ $promoCodes->count() }}</span></h3></div>
        @if ($promoCodes->isEmpty())
            <div class="card-body text-secondary small">No promo codes yet.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Discount</th>
                            <th>Used</th>
                            <th>When</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($promoCodes as $promo)
                            @php($shareUrl = route('courses.show', [$course, 'promo' => $promo->code]))
                            @php($problem = $promo->unusableReason())
                            <tr x-data="{ copied: false }" data-promo-code="{{ $promo->code }}">
                                <td>
                                    <strong class="font-monospace">{{ $promo->code }}</strong>
                                    @if ($promo->is_public)
                                        <span class="badge bg-label-success ms-1">Sale</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">{{ $promo->discountLabel($course->currency) }}</td>
                                <td class="text-nowrap">{{ $promo->used_count }}{{ $promo->max_uses ? ' of '.$promo->max_uses : '' }}</td>
                                <td class="small text-nowrap">
                                    @if ($promo->starts_at)
                                        <div>From <x-local-time :at="$promo->starts_at" /></div>
                                    @endif
                                    @if ($promo->expires_at)
                                        <div>Until <x-local-time :at="$promo->expires_at" /></div>
                                    @endif
                                    @if (! $promo->starts_at && ! $promo->expires_at)
                                        <span class="text-secondary">Any time</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($problem === null)
                                        <span class="badge bg-label-success">Active</span>
                                    @else
                                        <span class="badge bg-label-secondary" title="{{ $problem }}">{{ \Illuminate\Support\Str::of($problem)->after('This promo code ')->beforeLast('.')->ucfirst() }}</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="copyText(@js($shareUrl)); copied = true; setTimeout(() => copied = false, 1500)" title="{{ $shareUrl }}">
                                        <i class="bi" :class="copied ? 'bi-check2' : 'bi-link-45deg'"></i> <span x-text="copied ? 'Copied' : 'Copy link'">Copy link</span>
                                    </button>
                                    @if ($canEdit)
                                        <form method="POST" action="{{ route('instructor.courses.promo-codes.toggle', [$course, $promo]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ $promo->is_active ? 'Switch off' : 'Switch on' }}</button>
                                        </form>
                                        @if ($promo->used_count === 0)
                                            <form method="POST" action="{{ route('instructor.courses.promo-codes.destroy', [$course, $promo]) }}" class="d-inline"
                                                  data-confirm="{{ 'Delete the promo code '.$promo->code.'?' }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $promo->code }}"><i class="bi bi-trash"></i></button>
                                            </form>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
