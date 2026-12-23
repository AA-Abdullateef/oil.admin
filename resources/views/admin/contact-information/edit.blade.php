@extends('layouts.admin')
@section('title', 'Contact information')
@section('breadcrumb')
    System / <strong>Contact information</strong>
@endsection

@section('content')
@php
    $fields = [
        'whatsapp_url'    => ['WhatsApp contact URL',  'url',   'https://wa.me/234XXXXXXXXXX'],
        'facebook_url'    => ['Facebook page URL',     'url',   'https://facebook.com/your-page'],
        'instagram_url'   => ['Instagram profile URL', 'url',   'https://instagram.com/your-profile'],
        'email'           => ['Contact email',         'email', 'contact@your-company.com'],
        'google_maps_url' => ['Google Maps URL',       'url',   'https://maps.google.com/?q=...'],
    ];
@endphp

@if($errors->any())
    <div class="alert alert-error">
        Please correct the {{ $errors->count() === 1 ? 'highlighted field' : 'highlighted fields' }} below and save again.
    </div>
@endif

<form method="POST" action="{{ route('admin.contact-information.update') }}" novalidate>
    @csrf
    @method('PUT')

    <div class="card" style="margin-bottom:20px;">
        <div class="card-header">
            <span class="card-title">Company contact details</span>
            <span style="color:var(--green);font-size:9px;font-family:var(--font-mono);letter-spacing:.06em;">PUBLIC</span>
        </div>
        <div class="card-body">
            <p class="td-muted" style="margin:0 0 16px;">
                Everything on this page is published to the frontend through the public
                <code>GET /api/v1/contact-information</code> endpoint. Leave a field empty to hide that channel.
                Do not enter passwords, access tokens, or any private information here.
            </p>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                @foreach($fields as $name => [$label, $type, $placeholder])
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="{{ $name }}">{{ $label }}</label>
                        <input type="{{ $type === 'email' ? 'email' : 'text' }}"
                               inputmode="{{ $type === 'email' ? 'email' : 'url' }}"
                               name="{{ $name }}"
                               id="{{ $name }}"
                               class="form-control"
                               maxlength="{{ $type === 'email' ? 255 : 2048 }}"
                               value="{{ old($name, $contact?->{$name}) }}"
                               placeholder="{{ $placeholder }}"
                               @error($name) aria-invalid="true" style="border-color:var(--red);" @enderror>
                        @error($name)
                            <div style="color:var(--red);font-size:12px;margin-top:6px;">{{ $message }}</div>
                        @enderror
                    </div>
                @endforeach

                <div class="form-group" style="margin-bottom:0;grid-column:1 / -1;">
                    <label class="form-label" for="livechat_url">Live chat link or embed script</label>
                    <textarea name="livechat_url"
                              id="livechat_url"
                              class="form-control"
                              rows="4"
                              maxlength="10000"
                              spellcheck="false"
                              style="font-family:var(--font-mono);font-size:12px;@error('livechat_url') border-color:var(--red); @enderror"
                              placeholder="A chat page link (https://chat.example.com/your-company) or the embed script from your chat provider"
                              @error('livechat_url') aria-invalid="true" @enderror>{{ old('livechat_url', $contact?->livechat_url) }}</textarea>
                    <div class="td-muted" style="margin-top:6px;">
                        Published exactly as entered. Only paste code from a chat provider you trust.
                    </div>
                    @error('livechat_url')
                        <div style="color:var(--red);font-size:12px;margin-top:6px;">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group" style="margin-bottom:0;grid-column:1 / -1;">
                    <label class="form-label" for="address">Company physical address</label>
                    <textarea name="address"
                              id="address"
                              class="form-control"
                              rows="3"
                              maxlength="500"
                              placeholder="Street, city, state, country"
                              @error('address') aria-invalid="true" style="border-color:var(--red);" @enderror>{{ old('address', $contact?->address) }}</textarea>
                    @error('address')
                        <div style="color:var(--red);font-size:12px;margin-top:6px;">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    <div style="display:flex;align-items:center;gap:16px;">
        <button type="submit" class="btn btn-primary">{{ $contact ? 'Update contact information' : 'Save contact information' }}</button>
        <span class="td-muted">
            @if($contact)
                Last updated {{ $contact->updated_at->format('M d, Y H:i') }}@if($contact->updatedBy) by {{ $contact->updatedBy->name }}@endif
            @else
                Not configured yet — the public endpoint currently returns empty values.
            @endif
        </span>
    </div>
</form>
@endsection
