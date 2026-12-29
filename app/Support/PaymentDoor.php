<?php

namespace App\Support;

use App\Http\Sessions\PaymentReturns;
use App\Services\Analytics\GuestFunnel;
use App\Services\Payments\BuyerReturn;
use App\Services\Payments\NextPage;
use App\Services\Payments\WebhookAnswer;
use App\Services\Payments\WebhookNotice;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The doors' side of a payment gateway: reads a buyer's return and a provider's call off the
 * request, and turns what the gateway answered into a response, telling the session on the way.
 */
final class PaymentDoor
{
    public static function buyerReturn(Request $request): BuyerReturn
    {
        // The embed may be a form's field as well; the rest is the address's alone.
        return new BuyerReturn($request->boolean('embed'), $request->query());
    }

    public static function notice(Request $request): WebhookNotice
    {
        return new WebhookNotice(
            $request->getContent(),
            $request->headers->all(),
            (array) $request->json()->all(),
            $request->ip(),
        );
    }

    public static function answer(WebhookAnswer|Response $answer): Response
    {
        if ($answer instanceof Response) {
            return $answer;
        }

        return $answer->status === 204 ? response()->noContent() : response($answer->body, $answer->status);
    }

    public static function show(NextPage|Response $next): Response
    {
        if ($next instanceof Response) {
            return $next;
        }

        if ($next->reached) {
            GuestFunnel::countCheckoutDone(GuestVisits::of(request()), $next->reached, $next->placed);
        }
        if ($next->landed) {
            PaymentReturns::markLanded($next->landed);
        }
        if ($next->bought) {
            PaymentReturns::flashBought($next->bought);
        }
        if ($next->cancelled) {
            PaymentReturns::flashCancelled($next->cancelled);
        }
        foreach ($next->flash as $key => $message) {
            session()->flash($key, $message);
        }

        if ($next->view !== null) {
            // Every field of the form is signed. ResolveCustomDomain would otherwise replace the
            // schedule's subdomain URL anywhere it appears - including inside a signed item_name or
            // item_description that happens to quote the schedule's own link - and desync the
            // signature from what the browser posts. It reads this off the request it was given,
            // which is this one and not a form request's copy of it.
            request()->attributes->set('skip_body_rewrite', true);

            return response()->view($next->view, $next->data);
        }

        // withInput(): the event page reopens its form for a refusal that comes back with what was
        // posted.
        return $next->url !== null ? redirect($next->url) : back()->withInput();
    }
}
