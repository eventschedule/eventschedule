<?php

namespace App\Services\Backups;

use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\Role;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * A backup's newsletters restored: the newsletters with their recipients, the A/B tests and the
 * segments they were sent to, always as the schedule's own.
 */
final class NewsletterRestore
{
    public static function importNewsletter(array $data, Role $role, int $userId, array &$idMap): Newsletter
    {
        $validator = Validator::make($data, [
            'subject' => 'required|string|max:500',
            // 'review' is a newsletter held for review when the backup was made: restored as a draft.
            'status' => 'required|in:draft,scheduled,sent,review',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid newsletter data: '.$validator->errors()->first());
        }

        // Remap ab_test_id
        $abTestRefId = $data['_ab_test_ref_id'] ?? null;
        $abTestId = $abTestRefId ? ($idMap['ab_tests'][$abTestRefId] ?? null) : null;

        // Remap segment_ids
        $segmentRefIds = $data['_segment_ref_ids'] ?? [];
        $newSegmentIds = [];
        if (is_array($segmentRefIds)) {
            foreach ($segmentRefIds as $refId) {
                if (isset($idMap['segments'][$refId])) {
                    $newSegmentIds[] = $idMap['segments'][$refId];
                }
            }
        }

        $newsletter = new Newsletter;
        $newsletter->role_id = $role->id;
        $newsletter->user_id = $userId;
        $newsletter->subject = $data['subject'];
        $newsletter->blocks = $data['blocks'] ?? null;
        $newsletter->style_settings = $data['style_settings'] ?? null;
        $newsletter->template = $data['template'] ?? 'default';
        // Remap event_ids
        $eventIds = $data['event_ids'] ?? null;
        if (is_array($eventIds)) {
            $newEventIds = [];
            foreach ($eventIds as $oldEventId) {
                if (isset($idMap['events'][$oldEventId])) {
                    $newEventIds[] = $idMap['events'][$oldEventId];
                }
            }
            $eventIds = ! empty($newEventIds) ? $newEventIds : null;
        }
        $newsletter->event_ids = $eventIds;
        $newsletter->segment_ids = ! empty($newSegmentIds) ? $newSegmentIds : null;
        $newsletter->status = $data['status'] === 'sent' ? 'sent' : 'draft';
        $newsletter->scheduled_at = null;
        $newsletter->sent_at = $data['sent_at'] ?? null;
        $newsletter->ab_test_id = $abTestId;
        $newsletter->ab_variant = $data['ab_variant'] ?? null;
        $newsletter->send_token = Str::random(32);
        $newsletter->sent_count = $data['sent_count'] ?? 0;
        $newsletter->open_count = $data['open_count'] ?? 0;
        $newsletter->click_count = $data['click_count'] ?? 0;
        // Always the schedule's own: a backup is a file its owner can edit, and an 'admin'
        // newsletter is the platform's, which NewsletterService::send() mails to every user.
        $newsletter->type = 'schedule';
        $newsletter->saveQuietly();

        return $newsletter;
    }

    public static function importRecipient(array $data, Newsletter $newsletter): void
    {
        NewsletterRecipient::withoutEvents(function () use ($data, $newsletter) {
            NewsletterRecipient::create([
                'newsletter_id' => $newsletter->id,
                'user_id' => null,
                'email' => $data['email'] ?? '',
                'name' => $data['name'] ?? null,
                'token' => Str::random(32),
                'status' => $data['status'] ?? 'sent',
                'sent_at' => $data['sent_at'] ?? null,
                'error_message' => $data['error_message'] ?? null,
                'opened_at' => $data['opened_at'] ?? null,
                'open_count' => $data['open_count'] ?? 0,
                'clicked_at' => $data['clicked_at'] ?? null,
                'click_count' => $data['click_count'] ?? 0,
            ]);
        });
    }

    public static function importAbTest(array $data, Role $role): NewsletterAbTest
    {
        $abTest = new NewsletterAbTest;
        $abTest->role_id = $role->id;
        $abTest->name = $data['name'] ?? '';
        $abTest->test_field = $data['test_field'] ?? null;
        $abTest->sample_percentage = $data['sample_percentage'] ?? null;
        $abTest->winner_criteria = $data['winner_criteria'] ?? null;
        $abTest->winner_wait_hours = $data['winner_wait_hours'] ?? null;
        $abTest->winner_selected_at = $data['winner_selected_at'] ?? null;
        $abTest->winner_variant = $data['winner_variant'] ?? null;
        $abTest->status = $data['status'] ?? 'completed';
        $abTest->saveQuietly();

        return $abTest;
    }

    public static function importSegment(array $data, Role $role, array $idMap): NewsletterSegment
    {
        $segment = new NewsletterSegment;
        $segment->role_id = $role->id;
        $segment->name = $data['name'] ?? '';
        // Only a schedule's own kinds: 'all_users', 'plan_tier', 'signup_date' and 'admins' are the
        // platform's, and resolve to every account on the install whoever owns the row.
        $segment->type = in_array($data['type'] ?? null, NewsletterSegment::SCHEDULE_TYPES, true) ? $data['type'] : 'manual';

        $criteria = $data['filter_criteria'] ?? null;
        if (is_array($criteria)) {
            if (! empty($criteria['event_id'])) {
                if (isset($idMap['events'][$criteria['event_id']])) {
                    $criteria['event_id'] = $idMap['events'][$criteria['event_id']];
                } else {
                    $criteria['event_id'] = null;
                }
            }
            if (! empty($criteria['group_id'])) {
                if (isset($idMap['groups'][$criteria['group_id']])) {
                    $criteria['group_id'] = $idMap['groups'][$criteria['group_id']];
                } else {
                    $criteria['group_id'] = null;
                }
            }
        }
        $segment->filter_criteria = $criteria;
        $segment->saveQuietly();

        return $segment;
    }

    public static function importSegmentUser(array $data, NewsletterSegment $segment): void
    {
        NewsletterSegmentUser::withoutEvents(function () use ($data, $segment) {
            NewsletterSegmentUser::create([
                'newsletter_segment_id' => $segment->id,
                'user_id' => null,
                'email' => $data['email'] ?? '',
                'name' => $data['name'] ?? null,
            ]);
        });
    }
}
