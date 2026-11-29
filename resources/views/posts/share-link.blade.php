@extends('layouts.app')

@section('title', $link->isExpired() ? 'This link has expired' : 'Enter the code')

@section('robots', 'noindex, nofollow')

@section('content')
    @php($owner = $link->post->user)
    <section class="section auth-section">
        <div class="container-fluid site-container">
            <div class="row justify-content-center">
                <div class="col-md-8 col-lg-6 col-xl-5">
                    <div class="card auth-card shadow-sm">
                        <div class="card-body p-4 p-md-5">
                            @if ($link->isExpired())
                                <div class="text-center mb-4">
                                    <i class="bi bi-hourglass-bottom display-6 text-secondary d-block mb-3"></i>
                                    <h2 class="h4 mb-2">This link has expired</h2>
                                    <p class="text-secondary small mb-0">{{ $owner->name }}'s link to “{{ $link->post->title }}” stopped working on <x-local-time :at="$link->expires_at" />.</p>
                                </div>

                                @if ($link->extension_requested_at)
                                    <div class="alert alert-info small mb-0">More time was already asked for. Try the link again once {{ $owner->name }} has extended it.</div>
                                @else
                                    <form method="POST" action="{{ route('share-links.more-time', $link->token) }}">
                                        @csrf
                                        <label for="message" class="form-label small fw-semibold">Ask {{ $owner->name }} for more time</label>
                                        <textarea id="message" name="message" rows="3" maxlength="500" class="form-control mb-2"
                                                  placeholder="Optional: who you are and why you need it, e.g. Ali (WhatsApp), I didn't finish reading."></textarea>
                                        <div class="field-error">{{ $errors->extension->first('message') }}</div>
                                        <button type="submit" class="btn btn-accent w-100">Ask for more time</button>
                                    </form>
                                @endif
                            @else
                                <div class="text-center mb-4">
                                    <i class="bi bi-shield-lock display-6 text-secondary d-block mb-3"></i>
                                    <h2 class="h4 mb-2">{{ $link->post->title }}</h2>
                                    <p class="text-secondary small mb-0">
                                        {{ $owner->name }} shared this post with you. Enter the code they gave you to read it.
                                        @if ($link->expires_at)
                                            The link works until <x-local-time :at="$link->expires_at" />.
                                        @endif
                                    </p>
                                </div>

                                <form method="POST" action="{{ route('share-links.unlock', $link->token) }}" x-data="{ submitting: false }" @submit="submitting = true">
                                    @csrf
                                    <div class="form-floating mb-1">
                                        <input type="text" id="code" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code"
                                               maxlength="20" placeholder="Code" @class(['form-control share-code-input', 'is-invalid' => $errors->code->has('code')])>
                                        <label for="code">Code</label>
                                    </div>
                                    <div class="field-error mb-3">{{ $errors->code->first('code') }}</div>
                                    <button type="submit" class="btn btn-accent btn-lg w-100" :disabled="submitting">Open the post</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
