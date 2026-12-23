<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public contact-information contract. Field names are stable — the frontend
 * depends on them. Internal columns (id, updated_by, timestamps) are
 * deliberately never exposed.
 *
 * Built from an unsaved empty ContactSetting when nothing has been
 * configured, which yields the same shape with every value null.
 */
class ContactInformationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'whatsapp_url' => $this->whatsapp_url,
            'livechat_url' => $this->livechat_url,
            'facebook_url' => $this->facebook_url,
            'instagram_url' => $this->instagram_url,
            'email' => $this->email,
            'email_url' => $this->email_url,
            'location' => [
                'address' => $this->address,
                'google_maps_url' => $this->google_maps_url,
            ],
        ];
    }
}
