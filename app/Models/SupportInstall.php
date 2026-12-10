<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A selfhosted install that has asked Event Schedule for help (support chat for selfhost admins).
 *
 * Its own identity, separate from FederatedInstance: the install mints a support key pair the
 * first time an admin sends a message, and signs every later request with it. site_url and the
 * versions are what the install CLAIMS; nothing here is verified, so the inbox shows them as text
 * and no mail ever links to them.
 */
class SupportInstall extends Model
{
    protected $fillable = [
        'instance_id',
        'secret',
        'site_url',
        'app_version',
        'php_version',
        'locale',
        'last_seen_at',
        'blocked_at',
    ];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'last_seen_at' => 'datetime',
            'blocked_at' => 'datetime',
        ];
    }

    /** @return HasOne<SupportConversation, $this> */
    public function conversation(): HasOne
    {
        return $this->hasOne(SupportConversation::class);
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /** The install's host, for a label: the address itself is only ever shown as text. */
    public function host(): string
    {
        return (string) (parse_url((string) $this->site_url, PHP_URL_HOST) ?: $this->site_url);
    }
}
