<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsletterSegmentUser extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'newsletter_segment_id',
        'user_id',
        'email',
        'name',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    /**
     * The accounts these addresses belong to, keyed by the lowercased address. A manual segment is
     * a list of addresses: one that has an account is linked to it only so the account's opt-outs
     * apply, and nobody is made an account or a follower. The one rule a single add, an import and
     * a pasted list link by (NewsletterSegmentController).
     *
     * @param  iterable<string>  $emails  lowercased addresses
     * @return array<string, int>
     */
    public static function accountIdsByEmail(iterable $emails): array
    {
        $emails = collect($emails)->values()->all();
        if (! $emails) {
            return [];
        }

        return User::whereIn('email', $emails)->get(['id', 'email'])
            ->mapWithKeys(fn (User $user) => [strtolower($user->email) => $user->id])
            ->all();
    }

    /** @return BelongsTo<NewsletterSegment, $this> */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(NewsletterSegment::class, 'newsletter_segment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
