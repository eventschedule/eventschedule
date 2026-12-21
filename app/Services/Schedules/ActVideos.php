<?php

namespace App\Services\Schedules;

use App\Models\Role;

/**
 * What a curator's Videos tab writes onto an act nobody runs (roles.youtube_links): the videos it
 * chose, a Skip, and the undoing of a Skip. The door (RoleVideoController) has checked who may.
 *
 * '[]' is the Skip: "somebody looked at this act and decided it gets no video". The matcher leaves
 * such an act out of its list and shows it under Skipped instead, where restore() turns it back
 * into null, "no video yet", so it is offered again. A video removed because it broke is null too
 * (VideoUtils::encodeLinks()), never '[]'.
 */
final class ActVideos
{
    public const SKIPPED = '[]';

    /**
     * Adds $videos (each ['url', 'title']) after what the act already has. With none, it records a
     * Skip on an act that has no video.
     *
     * @param  array<int, array{url: string, title: string}>  $videos
     */
    public static function add(Role $act, array $videos): void
    {
        $links = $act->youtube_links ? (json_decode($act->youtube_links, true) ?: []) : [];

        foreach ($videos as $video) {
            $links[] = ['url' => $video['url'], 'title' => $video['title'], 'type' => 'youtube'];
        }

        // Direct assignment: youtube_links is not fillable.
        $act->youtube_links = json_encode($links);
        $act->save();
    }

    /** Takes back a Skip, so the act is offered again. False when it was not skipped. */
    public static function restore(Role $act): bool
    {
        if ($act->youtube_links !== self::SKIPPED) {
            return false;
        }

        $act->youtube_links = null;
        $act->save();

        return true;
    }
}
