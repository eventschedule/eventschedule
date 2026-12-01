<?php

namespace App\Services\Events\Faq;

use Illuminate\Support\Str;

/**
 * The address of a new answer on the event page (`#faq-<anchor>`). Set once, at the first save of
 * the question, and never again: organizers paste these links into chats and mails, so rewording a
 * question keeps its link.
 *
 * From the question's words, cut to 48 characters at a hyphen. A question whose words make no slug
 * of three characters (a Hebrew or Japanese one, "?") gets `q<n>` from the event's own counter
 * (`events.faq_anchor_seq`), which only goes up: after "q4" is deleted the next is "q5", so an old
 * link to q4 never opens another answer. A clash with an anchor the event already holds takes -2, -3.
 */
final class FaqAnchors
{
    public const MAX_SLUG = 48;

    /** The highest q<n> an archive may bring back (events.faq_anchor_seq is a small integer). */
    public const MAX_SEQ = 10000;

    /** @var array<string, true> */
    private array $taken = [];

    /**
     * @param  iterable<string>  $taken  the anchors the event holds after removed rows are gone
     */
    public function __construct(iterable $taken, private int $seq)
    {
        foreach ($taken as $anchor) {
            $this->taken[(string) $anchor] = true;
        }
    }

    public function next(string $question): string
    {
        $slug = self::slug($question);

        if (strlen($slug) < 3) {
            do {
                $anchor = 'q'.(++$this->seq);
            } while (isset($this->taken[$anchor]));
        } else {
            $anchor = $slug;
            for ($n = 2; isset($this->taken[$anchor]); $n++) {
                $anchor = $slug.'-'.$n;
            }
        }

        $this->taken[$anchor] = true;

        return $anchor;
    }

    /** The counter after every anchor handed out, for the event to keep. */
    public function seq(): int
    {
        return $this->seq;
    }

    public static function slug(string $question): string
    {
        $slug = Str::slug($question);

        if (strlen($slug) > self::MAX_SLUG) {
            $cut = substr($slug, 0, self::MAX_SLUG + 1);
            $at = strrpos($cut, '-');
            $slug = $at !== false && $at >= 3 ? substr($cut, 0, $at) : substr($slug, 0, self::MAX_SLUG);
        }

        return trim($slug, '-');
    }

    /** Whether a stored or imported anchor is one this page can use. */
    public static function isValid(string $anchor): bool
    {
        // A q<n> past what the event's counter can hold would push the counter past its column.
        if (preg_match('/^q(\d+)$/', $anchor, $m) && (int) $m[1] > self::MAX_SEQ) {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9-]{1,64}$/', $anchor);
    }
}
