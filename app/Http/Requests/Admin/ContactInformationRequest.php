<?php

namespace App\Http\Requests\Admin;

use App\Rules\PublicContactUrl;
use Illuminate\Foundation\Http\FormRequest;

class ContactInformationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('manage_settings') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        // `url:http,https` is Laravel's own scheme-restricted check;
        // PublicContactUrl adds the "no embedded credentials / no control
        // characters" guarantees for values that become public links.
        $url = ['nullable', 'string', 'max:2048', 'url:http,https', new PublicContactUrl];

        return [
            'whatsapp_url' => $url,
            'facebook_url' => $url,
            'instagram_url' => $url,
            'google_maps_url' => $url,
            // Deliberately NOT restricted to http(s) links: the live chat value
            // may be a provider's embed script or any other integration entry
            // point. Length-capped only. It is published as-is, so it is only
            // ever editable by administrators holding manage_settings.
            'livechat_url' => ['nullable', 'string', 'max:10000'],
            'email' => ['nullable', 'string', 'max:255', 'email:rfc,strict'],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return [
            'whatsapp_url' => 'WhatsApp URL',
            'livechat_url' => 'live chat value',
            'facebook_url' => 'Facebook page URL',
            'instagram_url' => 'Instagram profile URL',
            'google_maps_url' => 'Google Maps URL',
            'email' => 'contact email',
            'address' => 'company address',
        ];
    }

    public function messages(): array
    {
        return [
            'url' => 'The :attribute must be a valid http or https link (for example https://example.com/page).',
            'email' => 'The :attribute must be a valid email address.',
        ];
    }
}
