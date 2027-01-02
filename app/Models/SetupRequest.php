<?php

namespace App\Models;

use App\Observers\SetupRequestObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One visitor's request: "this is what my schedule should do", with the pictures they added, and
 * what has become of it. The page that shows it is found by `secret` and by nothing else.
 *
 * Every word in here was written by a stranger. `words` and the text in the pictures are read by
 * App\Services\Setups\SetupScreen before anything acts on them, `setup` only ever holds what
 * App\Services\Setups\SetupFile let through, and `result` is written by fixed code. Print them as
 * text, and never put one in a log, a mail to an unconfirmed address, or a prompt of another feature.
 *
 * What the columns hold:
 * - refused_words, refused_changes: later changes the screen would not take, kept away from `words` so
 *   that nothing but the screen reads them again, and how many there were.
 * - email, words, refused_words: emptied by the pruning, with `setup`, `result` and the pictures, which repeat them.
 *   `words` is encrypted. A later "change something" is added to it below an empty line, so that the
 *   screen always reads the whole of what was said.
 * - door: which way in (DOORS). address: Blocklist::address(), kept as long as users.signup_ip.
 * - screen: {verdict, step, rule}, never the text.
 * - pictures: [{id, path, kind, used_as, width, height}] on the private disk.
 * - setup, setup_hash: the setup file as it was applied, and its hash: the same file does nothing twice.
 * - result: {steps: [{key, at, n}], phrases: [{quote, state, ref}], check: [{key, ref, value}],
 *   you: [key], topics: [key]}, what the progress page prints.
 * - model_use: {calls, in, out}: how often the AI model was asked for this request and the tokens it
 *   counted, added up. Numbers only, so they stay when the rest is pruned.
 * - told_at: when the "it is ready" mail was queued.
 *
 * @property array<string, mixed>|null $screen
 * @property list<array<string, mixed>>|null $pictures
 * @property array<string, mixed>|null $setup
 * @property array<string, mixed>|null $result
 * @property array<string, int>|null $model_use
 */
#[ObservedBy([SetupRequestObserver::class])]
class SetupRequest extends Model
{
    /** The mail with the code has gone; nothing has been read yet. */
    public const SENT = 'sent';

    /** The address is theirs; the work is queued. */
    public const CONFIRMED = 'confirmed';

    public const WORKING = 'working';

    /** There is a private schedule to look at. */
    public const READY = 'ready';

    /** They pressed Put it live. */
    public const LIVE = 'live';

    /** Waits for the operator to say it is fine. */
    public const HELD = 'held';

    /** Not taken. The page offers the ordinary ways and never says why. */
    public const REFUSED = 'refused';

    /** It could not be made. The page offers the ordinary ways. */
    public const FAILED = 'failed';

    public const STATUSES = [
        self::SENT, self::CONFIRMED, self::WORKING, self::READY, self::LIVE, self::HELD, self::REFUSED, self::FAILED,
    ];

    /** Nothing more happens to these by itself. */
    public const ENDED = [self::READY, self::LIVE, self::REFUSED, self::FAILED];

    public const DOORS = ['words', 'flyer', 'standard', 'header', 'link'];

    public const SECRET_LENGTH = 40;

    /** The first build and its changes: each asks the model three times, or four. */
    public const MAX_RUNS = 20;

    /** Changes the screen would not take. After these no more are taken for the request. */
    public const MAX_REFUSED_CHANGES = 3;

    protected $fillable = [
        'secret', 'email', 'words', 'refused_words', 'language_code', 'timezone', 'door', 'address', 'status', 'screen', 'pictures',
        'setup', 'setup_hash', 'result', 'model_use', 'role_id', 'user_id', 'attempts', 'refused_changes', 'confirmed_at', 'started_at',
        'finished_at', 'live_at', 'told_at',
    ];

    protected $hidden = ['secret', 'email', 'words', 'refused_words', 'address'];

    protected $attributes = [
        'status' => self::SENT,
        'attempts' => 0,
        'refused_changes' => 0,
    ];

    protected $casts = [
        'words' => 'encrypted',
        'refused_words' => 'encrypted',
        'screen' => 'array',
        'pictures' => 'array',
        'setup' => 'array',
        'result' => 'array',
        'model_use' => 'array',
        'attempts' => 'integer',
        'refused_changes' => 'integer',
        'confirmed_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'live_at' => 'datetime',
        'told_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $request): void {
            $request->secret ??= Str::random(self::SECRET_LENGTH);
        });
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    public function isClosedToChanges(): bool
    {
        return $this->refused_changes >= self::MAX_REFUSED_CHANGES || $this->attempts >= self::MAX_RUNS;
    }

    public function hasEnded(): bool
    {
        return in_array($this->status, self::ENDED, true);
    }
}
