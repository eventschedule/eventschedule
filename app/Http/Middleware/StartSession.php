<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;
use Illuminate\Support\Facades\DB;

/**
 * Laravel's session, in which only a page takes what the page before it left.
 *
 * A save that is refused leaves its message, the errors and what was typed in the session for the
 * page the browser is sent back to ("flashed"). Laravel gives them to the next request, whatever it
 * is, and writes the whole session back at the end of every request. So a picture or a poll of a
 * script that was answered in between used the message up, and one that began before the save and
 * ended after it put the old session back: the form came up as it is stored, with no word of why.
 *
 * A request the browser makes for something other than a page therefore
 * - stores nothing when it changed nothing, and only marks the session as in use;
 * - stores what it changed with what a page left still in it.
 * What such a request flashed itself is for whoever sent it, and goes with the next request as before.
 *
 * Bound in place of Laravel's in AppServiceProvider.
 */
class StartSession extends BaseStartSession
{
    /** Set while what is flashed was left by a page. */
    private const LEFT_BY_A_PAGE = '_flash.left_by_a_page';

    /** On the request: the session's id and contents as they were read. */
    private const AS_READ = 'session_as_read';

    /** What a browser says it wants when the answer is something it will show as a page. */
    private const PAGES = ['document', 'iframe', 'frame', 'embed', 'object'];

    protected function startSession(Request $request, $session)
    {
        $session = parent::startSession($request, $session);

        if (! self::isForAPage($request)) {
            $request->attributes->set(self::AS_READ, self::contents($session));
        }

        return $session;
    }

    protected function storeCurrentUrl(Request $request, $session)
    {
        if (self::isForAPage($request)) {
            parent::storeCurrentUrl($request, $session);
        }
    }

    protected function saveSession($request)
    {
        $session = $this->manager->driver();

        if (self::isForAPage($request)) {
            $session->get('_flash.new') ? $session->put(self::LEFT_BY_A_PAGE, true) : $session->forget(self::LEFT_BY_A_PAGE);
        } elseif ($session->get(self::LEFT_BY_A_PAGE) || ! $session->get('_flash.old')) {
            // "_flash" is in every session that was ever stored: without it this one is new.
            if ($session->has('_flash') && $request->attributes->get(self::AS_READ) === self::contents($session)) {
                $this->markInUse($session);

                return;
            }

            $session->reflash();
        }

        parent::saveSession($request);
    }

    private static function contents(Session $session): string
    {
        return $session->getId().serialize($session->all());
    }

    /**
     * Sec-Fetch-Dest says what the answer is for. A browser leaves it out on an http address, and an
     * old one always does: there a page is what is asked for as HTML, or by a client that says nothing.
     */
    private static function isForAPage(Request $request): bool
    {
        $for = strtolower((string) $request->headers->get('Sec-Fetch-Dest'));

        if ($for !== '') {
            return in_array($for, self::PAGES, true);
        }

        $accept = strtolower((string) $request->headers->get('Accept'));

        return ! $request->ajax() && ($accept === '' || str_contains($accept, 'text/html'));
    }

    /** Puts off the end of a session without writing its contents, which may be newer by now. */
    private function markInUse(Session $session): void
    {
        $handler = $session->getHandler();

        if ($handler instanceof DatabaseSessionHandler) {
            $config = $this->manager->getSessionConfig();

            DB::connection($config['connection'] ?? null)->table($config['table'])
                ->where('id', $session->getId())->update(['last_activity' => now()->getTimestamp()]);

            return;
        }

        // Every other store dates a session by its last write: what it holds now goes back.
        $held = $handler->read($session->getId());

        if (is_string($held) && $held !== '') {
            $handler->write($session->getId(), $held);
        }
    }
}
