{{--
    Share links for a private or restricted post: a link plus a code (4–8 digits) that anyone can use to read it,
    e.g. sent on WhatsApp. Optional expiry; readers of an expired link can ask for more time.
--}}
@php
    $linkErrors = $errors->shareLink;
    $failedLink = old('share_link');
@endphp
<div class="card settings-card mt-4" id="share-links">
    <div class="card-body p-4">
        <h3 class="h5 mb-1">Share with a link</h3>
        <p class="text-secondary small mb-3">
            Make a link for someone (for example on WhatsApp or Facebook). Opening it asks for a code of
            {{ \App\Services\ShareLinks::CODE_MIN }}–{{ \App\Services\ShareLinks::CODE_MAX }} digits, so send the code separately.
            Turning a link off, or letting it expire, ends access straight away.
        </p>

        @if ($shareLinks->isNotEmpty())
            <div class="list-group mb-4">
                @foreach ($shareLinks as $link)
                    <div class="list-group-item py-3" x-data="{ extending: @js((string) $failedLink === (string) $link->id), copied: '' }">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="me-auto" style="min-width: 0;">
                                <div class="fw-semibold">{{ $link->label() }}</div>
                                <div class="small text-secondary">
                                    Code <strong>{{ $link->code }}</strong>
                                    &middot; {{ $link->views_count }} {{ \Illuminate\Support\Str::plural('view', $link->views_count) }}
                                    &middot;
                                    @if ($link->expires_at)
                                        <span @class(['text-danger' => $link->isExpired()])>{{ $link->isExpired() ? 'expired' : 'expires' }} <x-local-time :at="$link->expires_at" /></span>
                                    @else
                                        no expiry
                                    @endif
                                </div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="copyText(@js($link->url())); copied = 'link'; setTimeout(() => copied = '', 1500)">
                                <i class="bi" :class="copied === 'link' ? 'bi-check2' : 'bi-link-45deg'"></i> <span x-text="copied === 'link' ? 'Copied' : 'Copy link'">Copy link</span>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="copyText(@js((string) $link->code)); copied = 'code'; setTimeout(() => copied = '', 1500)">
                                <i class="bi" :class="copied === 'code' ? 'bi-check2' : 'bi-key'"></i> <span x-text="copied === 'code' ? 'Copied' : 'Copy code'">Copy code</span>
                            </button>
                            <a href="{{ $link->whatsappUrl() }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" title="Send the link on WhatsApp (the code is not included)">
                                <i class="bi bi-whatsapp"></i>
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-accent" @click="extending = !extending">Expiry</button>
                            <form method="POST" action="{{ route('posts.share-links.destroy', [$post, $link]) }}" onsubmit="return confirm('Turn this link off? Anyone who has it can no longer open the post.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Turn off {{ $link->label() }}"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>

                        @if ($link->extension_requested_at)
                            <div class="alert alert-warning small mt-2 mb-0">
                                <i class="bi bi-hourglass-split me-1"></i>A reader asked for more time <x-local-time :at="$link->extension_requested_at" relative />.
                                @if ($link->extension_message)
                                    “{{ $link->extension_message }}”
                                @endif
                                Set a new expiry below.
                            </div>
                        @endif

                        {{-- No d-flex on the form itself: its !important would beat x-show. --}}
                        <form method="POST" action="{{ route('posts.share-links.update', [$post, $link]) }}" class="mt-2" x-show="extending || @js((bool) $link->extension_requested_at)" x-cloak>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="share_link" value="{{ $link->id }}">
                            <input type="hidden" name="timezone" x-init="$el.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'">
                            <label class="small text-secondary" for="expires-{{ $link->id }}">Works until</label>
                            <input type="datetime-local" id="expires-{{ $link->id }}" name="expires_at" class="form-control form-control-sm w-auto local-datetime"
                                   @if ($link->expires_at && (string) $failedLink !== (string) $link->id) data-utc="{{ $link->expires_at->toIso8601String() }}" @endif>
                            <button type="submit" class="btn btn-sm btn-accent">Save</button>
                            <span class="small text-secondary">Leave empty for no expiry.</span>
                            @if ((string) $failedLink === (string) $link->id)
                                <div class="field-error w-100">{{ $linkErrors->first('expires_at') }}</div>
                            @endif
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        @php($isNewForm = $failedLink === 'new')
        <form method="POST" action="{{ route('posts.share-links.store', $post) }}" class="row g-2"
              x-data="{ channel: @js($isNewForm ? old('channel', 'whatsapp') : 'whatsapp') }">
            @csrf
            <input type="hidden" name="share_link" value="new">
            <input type="hidden" name="timezone" x-init="$el.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'">
            <div class="col-sm-4 col-lg-3">
                <label class="form-label small text-secondary mb-1" for="share-channel">Sending it on</label>
                <select id="share-channel" name="channel" class="form-select form-select-sm" x-model="channel">
                    @foreach (\App\Models\PostShareLink::CHANNELS as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-8 col-lg-4">
                <label class="form-label small text-secondary mb-1" for="share-recipient">For <span x-text="channel === 'whatsapp' ? '(mobile number)' : (channel === 'facebook' ? '(Facebook name)' : '(who)')"></span> <span class="text-secondary">optional</span></label>
                <input type="text" id="share-recipient" name="recipient" maxlength="100" value="{{ $isNewForm ? old('recipient') : '' }}"
                       @class(['form-control form-control-sm', 'is-invalid' => $isNewForm && $linkErrors->has('recipient')])
                       :placeholder="channel === 'whatsapp' ? '+92 300 1234567' : (channel === 'facebook' ? 'ali.raza' : 'Ali Raza')">
            </div>
            <div class="col-sm-4 col-lg-2">
                <label class="form-label small text-secondary mb-1" for="share-code">Code <span class="text-secondary">optional</span></label>
                <input type="text" id="share-code" name="code" inputmode="numeric" maxlength="{{ \App\Services\ShareLinks::CODE_MAX }}" value="{{ $isNewForm ? old('code') : '' }}"
                       @class(['form-control form-control-sm', 'is-invalid' => $isNewForm && $linkErrors->has('code')]) placeholder="Random">
            </div>
            <div class="col-sm-8 col-lg-3">
                <label class="form-label small text-secondary mb-1" for="share-expires">Expires <span class="text-secondary">optional</span></label>
                <input type="datetime-local" id="share-expires" name="expires_at" value="{{ $isNewForm ? old('expires_at') : '' }}"
                       @class(['form-control form-control-sm', 'is-invalid' => $isNewForm && $linkErrors->has('expires_at')])>
            </div>
            @if ($isNewForm && $linkErrors->any())
                <div class="col-12 field-error">{{ $linkErrors->first() }}</div>
            @endif
            <div class="col-12">
                <button type="submit" class="btn btn-accent btn-sm"><i class="bi bi-link-45deg me-1"></i>Create link</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        // Expiry times are stored in UTC; show them in the owner's own time zone.
        document.querySelectorAll('#share-links input.local-datetime[data-utc]').forEach((input) => {
            const date = new Date(input.dataset.utc);
            if (Number.isNaN(date.getTime())) return;
            const pad = (number) => String(number).padStart(2, '0');
            input.value = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
        });
    </script>
@endpush
