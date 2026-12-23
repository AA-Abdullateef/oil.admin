<?php

namespace App\Services;

use App\Models\ContactSetting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ContactSettingService
{
    private const FIELDS = [
        'whatsapp_url',
        'livechat_url',
        'facebook_url',
        'instagram_url',
        'email',
        'address',
        'google_maps_url',
    ];

    public function current(): ?ContactSetting
    {
        return ContactSetting::current();
    }

    /**
     * Create the company's contact record on first save, update it on every
     * later save. Never creates a second record.
     *
     * Only the known contact fields are written (anything else in $data is
     * ignored), and a field explicitly passed as null is cleared.
     */
    public function save(array $data, ?User $actor = null): ContactSetting
    {
        $attributes = Arr::only($data, self::FIELDS) + ['updated_by' => $actor?->id];

        try {
            return $this->persist($attributes);
        } catch (UniqueConstraintViolationException) {
            // Two admins saving for the very first time at the same instant:
            // the loser of that race hits the singleton unique key. The row
            // exists now, so retrying turns the second save into an update.
            return $this->persist($attributes);
        }
    }

    protected function persist(array $attributes): ContactSetting
    {
        return DB::transaction(function () use ($attributes) {
            $setting = ContactSetting::query()
                ->where('singleton_key', ContactSetting::SINGLETON_KEY)
                ->lockForUpdate()
                ->first();

            if ($setting) {
                $setting->update($attributes);

                return $setting;
            }

            return ContactSetting::create($attributes);
        });
    }
}
