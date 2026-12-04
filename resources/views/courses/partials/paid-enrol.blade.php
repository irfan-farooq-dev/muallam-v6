{{--
    Joining a paid course: an optional promo code (checked live, and filled in from ?promo=CODE or a public sale),
    "Pay by card" through Stripe when it is set up, and the manual way (pay as instructed, then send a request).
    Expects $course, $quote, $cardPayments, $showManual; $joinCode comes from enrol-box.
--}}
@php
    $quote ??= app(\App\Services\Course\CoursePricing::class)->quote($course, old('promo_code', (string) request()->query('promo', '')));
    $cardPayments ??= false;
    $initialCode = $quote['promo'] && ! $quote['promo']->is_public ? $quote['promo']->code : old('promo_code', '');
    $format = fn (float $amount): string => \App\Services\Course\CoursePricing::format($amount, $quote['currency']);
@endphp
<div class="paid-enrol" x-data="coursePromo(@js([
        'url' => route('courses.promo', $course),
        'code' => $initialCode,
        'joinCode' => $joinCode,
        'total' => $format($quote['total']),
        'list' => $format($quote['list']),
        'isDiscounted' => $quote['discount'] > 0,
        'isFree' => $quote['total'] <= 0,
        'message' => $errors->first('promo_code') ?: ($quote['promo'] && ! $quote['promo']->is_public ? $quote['promo']->discountLabel($quote['currency']).' applied.' : ''),
        'valid' => ! $errors->has('promo_code') && $quote['promo'] !== null,
        'manualOpen' => $errors->hasAny(['payment_reference', 'payment_proof']),
    ]))">
    @if ($course->isInviteOnly())
        <label for="join_code" class="form-label small fw-semibold mb-1">Join code</label>
        <input type="text" id="join_code" maxlength="20" x-model="joinCode" autocomplete="off"
               @class(['form-control form-control-sm join-code-input', 'is-invalid' => $errors->has('join_code')]) placeholder="From your instructor" required>
        <div class="field-error mb-2">{{ $errors->first('join_code') }}</div>
    @endif

    <div class="mb-2" x-data="{ showPromo: @js($initialCode !== '' || $errors->has('promo_code')) }">
        <button type="button" class="btn btn-link btn-sm px-0" x-show="!showPromo" @click="showPromo = true; $nextTick(() => $refs.promo.focus())">
            <i class="bi bi-tag me-1"></i>Have a promo code?
        </button>
        <div x-show="showPromo" x-cloak>
            <label for="promo_code" class="form-label small fw-semibold mb-1">Promo code</label>
            <div class="input-group input-group-sm">
                <input type="text" id="promo_code" x-ref="promo" maxlength="30" x-model="code" autocomplete="off"
                       class="form-control join-code-input" :class="{ 'is-invalid': message && !valid }" placeholder="e.g. LAUNCH30"
                       @keydown.enter.prevent="apply()">
                <button type="button" class="btn btn-outline-secondary" @click="apply()" :disabled="busy">Apply</button>
            </div>
            <div class="small mt-1" :class="valid ? 'text-success' : 'text-danger'" x-text="message" x-show="message" data-promo-message></div>
        </div>
    </div>

    @if ($cardPayments)
        <form method="POST" action="{{ route('courses.checkout', $course) }}" data-pay-by-card>
            @csrf
            <input type="hidden" name="promo_code" :value="code">
            @if ($course->isInviteOnly())
                <input type="hidden" name="join_code" :value="joinCode">
            @endif
            <button type="submit" class="btn btn-accent w-100">
                <span x-show="!isFree"><i class="bi bi-credit-card me-1"></i><span x-text="'Pay ' + total + ' by card'">Pay {{ $format($quote['total']) }} by card</span></span>
                <span x-show="isFree" x-cloak><i class="bi bi-mortarboard me-1"></i>Enrol with this code</span>
            </button>
            <div class="small text-secondary text-center mt-1" x-show="!isFree"><i class="bi bi-lock me-1"></i>Secure payment by Stripe. You're enrolled as soon as it's paid.</div>
        </form>
    @endif

    @if ($showManual && ($course->payment_instructions || ! $cardPayments))
        @if ($cardPayments)
            <div class="text-center mt-2" x-show="!manualOpen && !isFree">
                <button type="button" class="btn btn-link btn-sm" @click="manualOpen = true">Or pay by bank transfer</button>
            </div>
        @else
            <button type="button" class="btn btn-accent w-100" x-show="!manualOpen && !isFree" @click="manualOpen = true">Request to join</button>
        @endif
        {{-- With card payments a 100% promo code goes through the card form (no payment needed); without, through this one. --}}
        <form method="POST" action="{{ route('courses.enroll', $course) }}" enctype="multipart/form-data" class="enrol-request mt-2"
              x-show="{{ $cardPayments ? 'manualOpen && !isFree' : 'manualOpen || isFree' }}" x-cloak>
            @csrf
            <input type="hidden" name="promo_code" :value="code">
            @if ($course->isInviteOnly())
                <input type="hidden" name="join_code" :value="joinCode">
            @endif
            <template x-if="isFree">
                <button type="submit" class="btn btn-accent w-100"><i class="bi bi-mortarboard me-1"></i>Enrol with this code</button>
            </template>
            <div x-show="!isFree">
                @if ($course->payment_instructions)
                    <div class="payment-instructions small mb-2" data-payment-instructions>
                        <div class="fw-semibold mb-1" x-text="'How to pay ' + total">How to pay {{ $format($quote['total']) }}</div>
                        {!! nl2br(e($course->payment_instructions)) !!}
                    </div>
                    <p class="small text-secondary mb-2">Then tell the instructor how you paid. They approve your place once the payment arrives.</p>
                @else
                    <p class="small text-secondary mb-2">
                        <span x-text="'Pay ' + total">Pay {{ $format($quote['total']) }}</span> to the instructor as described in the course details, then tell them how you paid.
                        They approve your place once the payment arrives.
                    </p>
                @endif
                <label for="payment_reference" class="form-label small fw-semibold mb-1">Payment reference <span class="text-secondary fw-normal">(optional)</span></label>
                <input type="text" id="payment_reference" name="payment_reference" maxlength="255" value="{{ old('payment_reference') }}"
                       @class(['form-control form-control-sm mb-2', 'is-invalid' => $errors->has('payment_reference')]) placeholder="e.g. transaction ID or sender name">
                <label for="payment_proof" class="form-label small fw-semibold mb-1">Receipt <span class="text-secondary fw-normal">(optional, image or PDF)</span></label>
                <input type="file" id="payment_proof" name="payment_proof" accept="image/jpeg,image/png,image/webp,application/pdf"
                       @class(['form-control form-control-sm', 'is-invalid' => $errors->has('payment_proof')])>
                <div class="field-error">{{ $errors->first('payment_reference') ?: $errors->first('payment_proof') }}</div>
                <button type="submit" class="btn {{ $cardPayments ? 'btn-outline-accent' : 'btn-accent' }} w-100 mt-3">Send my request</button>
            </div>
        </form>
    @endif
</div>

@once
    @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                // The promo code box of a paid course: checks a code on the server and shows the new price
                // (also in the price at the top of the card, through the "course-price" event).
                Alpine.data('coursePromo', (state) => ({
                    ...state,
                    busy: false,

                    init() {
                        this.announce();
                    },

                    announce() {
                        window.dispatchEvent(new CustomEvent('course-price', {
                            detail: { total: this.total, list: this.list, isDiscounted: this.isDiscounted },
                        }));
                    },

                    async apply() {
                        if (this.busy) {
                            return;
                        }

                        this.busy = true;

                        try {
                            const response = await fetch(this.url + '?code=' + encodeURIComponent(this.code.trim()), { headers: { Accept: 'application/json' } });
                            const data = await response.json();
                            this.valid = data.valid;
                            this.message = this.code.trim() === '' ? '' : (data.message || '');
                            this.total = data.total;
                            this.list = data.list;
                            this.isDiscounted = data.is_discounted;
                            this.isFree = data.is_free;
                            this.code = data.valid ? data.code : this.code;
                            this.announce();
                        } catch (error) {
                            this.valid = false;
                            this.message = 'The code could not be checked. Please try again.';
                        } finally {
                            this.busy = false;
                        }
                    },
                }));
            });
        </script>
    @endpush
@endonce
