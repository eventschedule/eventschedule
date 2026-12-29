<?php

namespace App\Services\Appointments;

/**
 * Where the booking form goes once a booking is written (AppointmentBookingFlow::next()): a page to
 * open, or for a gateway with a pay step of its own, the address the form is submitted to.
 *
 * Always with the booking's own page. The guest may be about to leave for a payment page, and a
 * browser that brings the booking form back from its cache (the Back button) shows it as it was
 * left: the button still busy, and the slot already held by this booking. The form sends them to
 * manageUrl instead (appointments/book-type).
 */
final readonly class BookingNextStep
{
    private function __construct(public string $manageUrl, public ?string $redirectUrl = null, public ?string $payUrl = null) {}

    public static function open(?string $url, string $manageUrl): self
    {
        return new self($manageUrl, redirectUrl: $url);
    }

    public static function pay(string $url, string $manageUrl): self
    {
        return new self($manageUrl, payUrl: $url);
    }
}
