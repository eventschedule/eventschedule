<?php

namespace App\View\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterClick;
use App\Models\NewsletterUnsubscribe;
use App\Models\Role;

/**
 * A sent newsletter's stats page (newsletter/stats, admin/newsletters/stats): a page view-model for
 * both doors, NewsletterController and AdminNewsletterController. The recipients are a page of 50,
 * which Laravel's paginator reads from the current request, as paginate() always does.
 */
final class StatsPage
{
    /**
     * A schedule's newsletter: its recipients sorted as the address asks, the A/B test it belongs
     * to, how far a send has got and who left the list from it.
     *
     * @param  mixed  $sortBy  the address's sort_by ('opened_at' when absent)
     * @param  mixed  $sortDir  the address's sort_dir ('desc' when absent)
     */
    public function forSchedule(Role $role, Newsletter $newsletter, $sortBy, $sortDir): array
    {
        $sortDir = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';
        $allowedSortColumns = ['name', 'email', 'status', 'opened_at', 'clicked_at'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'opened_at';
        }

        $recipients = $newsletter->recipients()
            ->where('status', '!=', 'test')
            ->orderBy($sortBy, $sortDir)
            ->paginate(50)
            ->withQueryString();

        [$topLinks, $openTimeline, $clickTimeline] = $this->engagement($newsletter);

        // A/B test comparison
        $abTest = $newsletter->abTest;

        // How far a send has got, while it is going out, and who left the list from this one.
        $progress = SendingProgress::of(collect([$newsletter]))[$newsletter->id] ?? null;
        $unsubscribeCount = NewsletterUnsubscribe::where('newsletter_id', $newsletter->id)->count();

        return compact(
            'role',
            'newsletter',
            'recipients',
            'topLinks',
            'openTimeline',
            'clickTimeline',
            'abTest',
            'sortBy',
            'sortDir',
            'progress',
            'unsubscribeCount'
        );
    }

    /** A platform newsletter: its recipients, the last to open first. */
    public function forPlatform(Newsletter $newsletter): array
    {
        $recipients = $newsletter->recipients()
            ->where('status', '!=', 'test')
            ->orderBy('opened_at', 'desc')
            ->paginate(50);

        [$topLinks, $openTimeline, $clickTimeline] = $this->engagement($newsletter);

        return compact(
            'newsletter',
            'recipients',
            'topLinks',
            'openTimeline',
            'clickTimeline'
        );
    }

    /** The ten links clicked most, and opens and clicks by day, leaving test sends out. */
    private function engagement(Newsletter $newsletter): array
    {
        // Top clicked links
        $topLinks = NewsletterClick::whereHas('recipient', function ($q) use ($newsletter) {
            $q->where('newsletter_id', $newsletter->id)->where('status', '!=', 'test');
        })
            ->selectRaw('url, COUNT(*) as click_count')
            ->groupBy('url')
            ->orderByDesc('click_count')
            ->limit(10)
            ->get();

        // Open timeline data (group by hour for first 48h, then by day)
        $openTimeline = $newsletter->recipients()
            ->where('status', '!=', 'test')
            ->whereNotNull('opened_at')
            ->selectRaw('DATE(opened_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Click timeline data
        $clickTimeline = NewsletterClick::whereHas('recipient', function ($q) use ($newsletter) {
            $q->where('newsletter_id', $newsletter->id)->where('status', '!=', 'test');
        })
            ->selectRaw('DATE(clicked_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return [$topLinks, $openTimeline, $clickTimeline];
    }
}
