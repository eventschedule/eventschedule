<?php

namespace App\View\Newsletters;

use App\Models\NewsletterRecipient;

/**
 * How far each newsletter that is going out has got, for the owner's newsletter list and stats
 * page (NewsletterController::index() and stats()).
 */
final class SendingProgress
{
    /**
     * [id => ['done' => n, 'total' => n]], from each newsletter's recipients (a test send is not
     * one of them). One query for a whole list.
     */
    public static function of($newsletters): array
    {
        $ids = collect($newsletters)->filter(fn ($newsletter) => $newsletter->status === 'sending')->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        $progress = [];
        NewsletterRecipient::whereIn('newsletter_id', $ids)
            ->where('status', '!=', 'test')
            ->selectRaw('newsletter_id, COUNT(*) as total, SUM(status IN (\'sent\', \'failed\')) as done')
            ->groupBy('newsletter_id')
            ->get()
            ->each(function ($row) use (&$progress) {
                $progress[$row->newsletter_id] = ['done' => (int) $row->done, 'total' => (int) $row->total]; // @phpstan-ignore property.notFound, property.notFound (an alias the query selects)
            });

        return $progress;
    }
}
