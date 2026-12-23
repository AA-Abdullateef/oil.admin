<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The company's public contact details (social/chat links, email, address).
 *
 * This table intentionally holds exactly ONE logical row. Always read it with
 * ContactSetting::current() and write it through ContactSettingService so the
 * single-record rule is respected.
 */
class ContactSetting extends Model
{
    use HasUuids;

    public const SINGLETON_KEY = 'company';

    public $incrementing = false;
    protected $keyType = 'string';

    // singleton_key is deliberately NOT fillable.
    protected $fillable = [
        'whatsapp_url',
        'livechat_url',
        'facebook_url',
        'instagram_url',
        'email',
        'address',
        'google_maps_url',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (ContactSetting $setting) {
            $setting->singleton_key = self::SINGLETON_KEY;
        });
    }

    public static function current(): ?self
    {
        return static::query()->where('singleton_key', self::SINGLETON_KEY)->first();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getEmailUrlAttribute(): ?string
    {
        return $this->email ? 'mailto:'.$this->email : null;
    }
}
