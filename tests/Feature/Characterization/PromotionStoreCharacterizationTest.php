<?php

namespace Tests\Feature\Characterization;

use App\Models\BoostAd;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\Event;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Promotions\BoostBillingService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Buying an on-network promotion (`promotions.store`, PromotionController::store()), the cases
 * PromotionPurchaseTest does not reach, pinned before the purchase becomes an Action behind its door
 * (docs/REFACTOR_PLAN.md, lane 14).
 *
 * Each case compares the answer (status, address, flashed words, error keys), every network
 * campaign and ad it leaves, and every payment it releases (BoostBillingService::abandonPaymentIntent(),
 * the card confirmed in the browser before the form was sent), recorded with what it was told.
 *
 * 69 breaks were planted in store() and settlePayment(): 21 were caught by PromotionPurchaseTest,
 * 39 more by this file. Not held, because no request can tell the planted code from the real one:
 * - the edit check: without it resolveAdvertiserRole() refuses the same caller (not on the
 *   schedule) with the same 403 and the same release;
 * - the literal rate defaults: config/ads.php sets both rates, so setting()'s own default is
 *   never reached;
 * - the campaign's first status, `pending_payment`: the activation status (or `failed`) replaces
 *   it before anything reads it;
 * - getGuestUrl(false, null, false) against getGuestUrl(): those are its defaults (the case with a
 *   custom domain holds the rule if a call ever asks for the domain);
 * - a failing insert of the ad, which nothing a request sends can cause;
 * - the credit read again under the schedule's row lock, which one connection cannot race;
 * - `config('app.hosted') ? $total : 0` on the free branch: promotions exist on hosted only;
 * - a card payment Stripe does not confirm, which needs Stripe.
 */
class PromotionStoreCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private array $released = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true, 'app.is_testing' => true, 'ads.enabled' => true, 'app.is_nexus' => false]);
        Setting::set('ads_native_enabled', '1');
        Cache::flush();

        $this->partialMock(BoostBillingService::class, function ($mock) {
            $mock->shouldReceive('abandonPaymentIntent')->andReturnUsing(function (...$args) {
                $this->released[] = $args;
            });
        });
    }

    /** @return array{0: User, 1: Role, 2: Event} */
    private function advertiser(array $event = []): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['boost_max_budget' => 1000])->save();
        $event = $this->createEvent($role, array_merge(['name' => 'My Show', 'starts_at' => now()->addDays(20), 'creator_role_id' => $role->id], $event));
        $role->events()->updateExistingPivot($event->id, ['is_accepted' => true]);

        return [$owner, $role->fresh(), $event];
    }

    private function payload(Role $role, $event, array $overrides = []): array
    {
        return array_merge([
            'event_id' => UrlUtils::encodeId($event->id),
            'role_id' => UrlUtils::encodeId($role->id),
            'budget' => 25,
            'pricing_model' => 'cpm',
            'headline' => 'Come to my show',
            'payment_intent_id' => 'pi_confirmed',
        ], $overrides);
    }

    private function appUrl(string $url): string
    {
        return preg_replace('~^(https?://)~', '$1app.', $url, 1);
    }

    /** The answer, the campaigns and ads, and the payments released, ids named. */
    private function outcome($response, $owner, $event): array
    {
        $location = $response->headers->get('Location');
        $campaigns = BoostCampaign::network()->orderBy('id')->get();

        return json_decode(json_encode([
            'status' => $response->getStatusCode(),
            'to' => $location ? preg_replace(['~^https?://[^/]+~', '~^/boost/[A-Za-z0-9]+$~'], ['', '/boost/{campaign}'], $location) : null,
            'error' => str_replace($owner->name, '{the buyer}', (string) session('error')),
            'success' => session('success'),
            'errors' => session('errors')?->keys(),
            'campaigns' => $campaigns->map(fn ($c) => [
                'user' => $c->user_id === $owner->id ? 'the buyer' : 'another buyer',
                'event' => $c->event_id === $event->id ? 'the event' : 'another event',
                ...$c->only(['name', 'status', 'moderation_status', 'billing_status', 'user_budget', 'budget_type',
                    'lifetime_budget', 'currency_code', 'pricing_model', 'unit_rate_micros', 'budget_micros', 'markup_rate',
                    'stripe_payment_intent_id', 'network_targeting', 'total_charged']),
                'start' => $c->scheduled_start?->toDateTimeString(),
                'end' => $c->scheduled_end?->toDateTimeString(),
                'ads' => BoostAd::where('boost_campaign_id', $c->id)->get()->map(fn ($ad) => [
                    ...$ad->only(['headline', 'primary_text', 'image_url', 'variant', 'status']),
                    'destination' => $ad->destination_url === $c->event->getGuestUrl(false, null, false) ? "the event's own page" : $ad->destination_url,
                ])->all(),
                'billing' => DB::table('boost_billing_records')->where('boost_campaign_id', $c->id)->get(['type', 'amount', 'meta_spend', 'markup_amount', 'status', 'notes'])->all(),
            ])->all(),
            'released' => array_map(fn ($a) => [$a[0], $a[1], $a[2], $a[3] === $event->id ? 'the event' : 'another event', $a[4], $a[5] === $owner->id ? 'the buyer' : 'another buyer'], $this->released),
            'audit' => DB::table('audit_logs')->where('action', 'like', 'promo%')->get()->map(fn ($a) => [$a->action, $a->user_id === $owner->id ? 'the buyer' : 'another buyer', $a->model_type])->all(),
            'credit' => Role::whereIn('id', $campaigns->pluck('role_id'))->pluck('boost_credit')->all(),
        ]), true);
    }

    public function test_a_form_that_does_not_validate_releases_the_payment(): void
    {
        [$owner, $role, $event] = $this->advertiser();

        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event, [
            'pricing_model' => 'cpa', 'headline' => str_repeat('x', 81), 'schedule_types' => ['band'],
            'scheduled_start' => '2026-12-10', 'scheduled_end' => '2026-12-09',
        ]));

        $this->pin('invalid', $this->outcome($response, $owner, $event));
    }

    public function test_an_event_the_buyer_cannot_edit_is_refused(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        [$stranger] = $this->advertiser();

        $response = $this->actingAs($stranger)->post(route('promotions.store'), $this->payload($role, $event));

        $this->pin('not theirs', $this->outcome($response, $stranger, $event));
    }

    public function test_an_event_of_a_boost_partner_is_refused(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $partner = new BoostPartner;
        $partner->user_id = $owner->id;
        $partner->enabled_at = now();
        $partner->save();

        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event));

        $this->pin('partner', $this->outcome($response, $owner, $event));
    }

    public function test_a_draft_and_a_private_event_are_refused(): void
    {
        [$owner, $role, $draft] = $this->advertiser(['is_draft' => true]);
        $private = $this->createEvent($role, ['name' => 'Hidden', 'starts_at' => now()->addDays(20), 'is_private' => true, 'creator_role_id' => $role->id]);

        $first = $this->outcome($this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $draft)), $owner, $draft);
        $second = $this->outcome($this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $private)), $owner, $private);

        $this->pin('not public', ['draft' => $first, 'private' => $second]);
    }

    public function test_a_budget_over_the_schedules_ceiling_is_refused(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $role->forceFill(['boost_max_budget' => 20])->save();

        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event));

        $this->pin('over ceiling', $this->outcome($response, $owner, $event));
    }

    public function test_an_unverified_phone_is_sent_to_verify_it(): void
    {
        config(['app.is_testing' => false]);
        [$owner, $role, $event] = $this->advertiser();
        $owner->forceFill(['phone_verified_at' => null])->save();

        $response = $this->actingAs($owner)->post($this->appUrl(route('promotions.store')), $this->payload($role, $event));

        $this->pin('phone', $this->outcome($response, $owner, $event));
    }

    public function test_the_same_payment_again_lands_on_its_campaign_and_another_buyers_is_refused(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event));
        $again = $this->outcome($this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event)), $owner, $event);

        [$other, $otherRole, $otherEvent] = $this->advertiser();
        $theirs = $this->outcome($this->actingAs($other)->post(route('promotions.store'), $this->payload($otherRole, $otherEvent)), $other, $otherEvent);

        $this->pin('same payment', ['again' => $again, 'theirs' => $theirs]);
    }

    public function test_the_budget_is_rounded_and_the_rates_default_by_pricing_model(): void
    {
        [$owner, $role, $event] = $this->advertiser(['flyer_image_url' => 'flyer.png']);

        $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event, [
            'budget' => 25.555, 'payment_intent_id' => 'pi_cpm', 'visitor_countries' => ['US', 'IL'], 'schedule_types' => ['venue'],
            'scheduled_start' => '2026-12-10', 'scheduled_end' => '2026-12-20', 'primary_text' => 'Doors at eight',
        ]));
        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event, [
            'pricing_model' => 'cpc', 'payment_intent_id' => 'pi_cpc', 'headline' => null,
        ]));

        $this->pin('defaults', $this->outcome($response, $owner, $event));
    }

    /** Credit that covers the budget pays it, and the card's payment is let go. */
    public function test_credit_that_covers_the_budget_pays_it(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $role->forceFill(['boost_credit' => 30])->save();

        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event));

        $this->pin('credit', $this->outcome($response, $owner, $event));
    }

    /** Credit of exactly the budget pays it; the cached slot candidates are dropped for the new campaign. */
    public function test_credit_of_exactly_the_budget_pays_it(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $role->forceFill(['boost_credit' => 25])->save();
        Cache::put('promo:candidates', ['stale'], 600);

        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event));

        $this->pin('exact credit', ['outcome' => $this->outcome($response, $owner, $event), 'candidates cached' => Cache::has('promo:candidates')]);
    }

    /** The ad leads to the event on this app's own address, never the schedule's custom domain. */
    public function test_the_ad_leads_to_the_app_address_not_a_custom_domain(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        $role->forceFill(['custom_domain' => 'https://shows.example.org', 'custom_domain_mode' => 'redirect'])->save();

        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event));

        $this->pin('custom domain', $this->outcome($response, $owner, $event->fresh()));
    }

    public function test_a_rate_of_zero_is_refused(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        Setting::set('ads_native_cpc', '0');
        Cache::flush();

        $response = $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event, ['pricing_model' => 'cpc']));

        $this->pin('zero rate', $this->outcome($response, $owner, $event));
    }

    public function test_meta_campaigns_do_not_count_toward_the_network_cap_and_network_ones_do(): void
    {
        [$owner, $role, $event] = $this->advertiser();
        foreach (['pi_meta_1', 'pi_meta_2'] as $intent) {
            BoostCampaign::create([
                'event_id' => $event->id, 'role_id' => $role->id, 'user_id' => $owner->id, 'channel' => 'meta',
                'name' => 'Meta', 'status' => 'active', 'user_budget' => 10, 'budget_type' => 'lifetime',
                'stripe_payment_intent_id' => $intent,
            ]);
        }

        $first = $this->outcome($this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event, ['payment_intent_id' => 'pi_1'])), $owner, $event);
        $this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event, ['payment_intent_id' => 'pi_2']));
        $third = $this->outcome($this->actingAs($owner)->post(route('promotions.store'), $this->payload($role, $event, ['payment_intent_id' => 'pi_3'])), $owner, $event);

        $this->pin('cap', ['first' => $first, 'third' => $third]);
    }

    private const PINNED = [
        'invalid' => [
            'status' => 302,
            'to' => '',
            'error' => '',
            'success' => null,
            'errors' => ['pricing_model', 'headline', 'scheduled_end', 'schedule_types.0'],
            'campaigns' => [],
            'released' => [
                [
                    'pi_confirmed',
                    'promotion_not_created',
                    'promo_abandon_',
                    'the event',
                    'promo',
                    'the buyer',
                ],
            ],
            'audit' => [],
            'credit' => [],
        ],
        'not theirs' => [
            'status' => 403,
            'to' => null,
            'error' => '',
            'success' => null,
            'errors' => null,
            'campaigns' => [],
            'released' => [
                [
                    'pi_confirmed',
                    'promotion_not_created',
                    'promo_abandon_',
                    'the event',
                    'promo',
                    'the buyer',
                ],
            ],
            'audit' => [],
            'credit' => [],
        ],
        'partner' => [
            'status' => 302,
            'to' => '',
            'error' => 'Boosts for this event run through {the buyer}.',
            'success' => null,
            'errors' => null,
            'campaigns' => [],
            'released' => [
                [
                    'pi_confirmed',
                    'promotion_not_created',
                    'promo_abandon_',
                    'the event',
                    'promo',
                    'the buyer',
                ],
            ],
            'audit' => [],
            'credit' => [],
        ],
        'not public' => [
            'draft' => [
                'status' => 302,
                'to' => '',
                'error' => 'Only a public event can be promoted. Publish the event first.',
                'success' => null,
                'errors' => null,
                'campaigns' => [],
                'released' => [
                    [
                        'pi_confirmed',
                        'promotion_not_created',
                        'promo_abandon_',
                        'the event',
                        'promo',
                        'the buyer',
                    ],
                ],
                'audit' => [],
                'credit' => [],
            ],
            'private' => [
                'status' => 302,
                'to' => '',
                'error' => 'Only a public event can be promoted. Publish the event first.',
                'success' => null,
                'errors' => null,
                'campaigns' => [],
                'released' => [
                    [
                        'pi_confirmed',
                        'promotion_not_created',
                        'promo_abandon_',
                        'another event',
                        'promo',
                        'the buyer',
                    ],
                    [
                        'pi_confirmed',
                        'promotion_not_created',
                        'promo_abandon_',
                        'the event',
                        'promo',
                        'the buyer',
                    ],
                ],
                'audit' => [],
                'credit' => [],
            ],
        ],
        'over ceiling' => [
            'status' => 302,
            'to' => '',
            'error' => 'Budget exceeds your current spending limit of $20.',
            'success' => null,
            'errors' => null,
            'campaigns' => [],
            'released' => [
                [
                    'pi_confirmed',
                    'promotion_not_created',
                    'promo_abandon_',
                    'the event',
                    'promo',
                    'the buyer',
                ],
            ],
            'audit' => [],
            'credit' => [],
        ],
        'phone' => [
            'status' => 302,
            'to' => '/settings?highlight=phone#section-profile',
            'error' => 'A verified phone number is required to use Boost. Please verify your phone number in your profile settings.',
            'success' => null,
            'errors' => null,
            'campaigns' => [],
            'released' => [
                [
                    'pi_confirmed',
                    'promotion_not_created',
                    'promo_abandon_',
                    'the event',
                    'promo',
                    'the buyer',
                ],
            ],
            'audit' => [],
            'credit' => [],
        ],
        'same payment' => [
            'again' => [
                'status' => 302,
                'to' => '/boost/{campaign}',
                'error' => '',
                'success' => null,
                'errors' => null,
                'campaigns' => [
                    [
                        'user' => 'the buyer',
                        'event' => 'the event',
                        'name' => 'My Show',
                        'status' => 'pending_review',
                        'moderation_status' => 'pending',
                        'billing_status' => 'charged',
                        'user_budget' => '25.00',
                        'budget_type' => 'lifetime',
                        'lifetime_budget' => '25.00',
                        'currency_code' => 'USD',
                        'pricing_model' => 'cpm',
                        'unit_rate_micros' => 2000000,
                        'budget_micros' => 25000000,
                        'markup_rate' => '0.0000',
                        'stripe_payment_intent_id' => 'pi_confirmed',
                        'network_targeting' => [],
                        'total_charged' => '25.00',
                        'start' => null,
                        'end' => null,
                        'ads' => [
                            [
                                'headline' => 'Come to my show',
                                'primary_text' => null,
                                'image_url' => '',
                                'variant' => 'A',
                                'status' => 'pending',
                                'destination' => 'the event\'s own page',
                            ],
                        ],
                        'billing' => [],
                    ],
                ],
                'released' => [],
                'audit' => [
                    ['promo.create', 'the buyer', 'BoostCampaign'],
                ],
                'credit' => ['0.00'],
            ],
            'theirs' => [
                'status' => 302,
                'to' => '',
                'error' => 'Payment failed. Please try again.',
                'success' => null,
                'errors' => null,
                'campaigns' => [
                    [
                        'user' => 'another buyer',
                        'event' => 'another event',
                        'name' => 'My Show',
                        'status' => 'pending_review',
                        'moderation_status' => 'pending',
                        'billing_status' => 'charged',
                        'user_budget' => '25.00',
                        'budget_type' => 'lifetime',
                        'lifetime_budget' => '25.00',
                        'currency_code' => 'USD',
                        'pricing_model' => 'cpm',
                        'unit_rate_micros' => 2000000,
                        'budget_micros' => 25000000,
                        'markup_rate' => '0.0000',
                        'stripe_payment_intent_id' => 'pi_confirmed',
                        'network_targeting' => [],
                        'total_charged' => '25.00',
                        'start' => null,
                        'end' => null,
                        'ads' => [
                            [
                                'headline' => 'Come to my show',
                                'primary_text' => null,
                                'image_url' => '',
                                'variant' => 'A',
                                'status' => 'pending',
                                'destination' => 'the event\'s own page',
                            ],
                        ],
                        'billing' => [],
                    ],
                ],
                'released' => [],
                'audit' => [
                    ['promo.create', 'another buyer', 'BoostCampaign'],
                ],
                'credit' => ['0.00'],
            ],
        ],
        'defaults' => [
            'status' => 302,
            'to' => '/boost/{campaign}',
            'error' => '',
            'success' => 'Your promotion has been submitted for review. We will email you as soon as it is approved.',
            'errors' => null,
            'campaigns' => [
                [
                    'user' => 'the buyer',
                    'event' => 'the event',
                    'name' => 'My Show',
                    'status' => 'pending_review',
                    'moderation_status' => 'pending',
                    'billing_status' => 'charged',
                    'user_budget' => '25.56',
                    'budget_type' => 'lifetime',
                    'lifetime_budget' => '25.56',
                    'currency_code' => 'USD',
                    'pricing_model' => 'cpm',
                    'unit_rate_micros' => 2000000,
                    'budget_micros' => 25560000,
                    'markup_rate' => '0.0000',
                    'stripe_payment_intent_id' => 'pi_cpm',
                    'network_targeting' => [
                        'schedule_types' => ['venue'],
                        'visitor_countries' => ['US', 'IL'],
                    ],
                    'total_charged' => '25.56',
                    'start' => '2026-12-10 00:00:00',
                    'end' => '2026-12-20 00:00:00',
                    'ads' => [
                        [
                            'headline' => 'Come to my show',
                            'primary_text' => 'Doors at eight',
                            'image_url' => 'https://eventschedule.test/storage/flyer.png',
                            'variant' => 'A',
                            'status' => 'pending',
                            'destination' => 'the event\'s own page',
                        ],
                    ],
                    'billing' => [],
                ],
                [
                    'user' => 'the buyer',
                    'event' => 'the event',
                    'name' => 'My Show',
                    'status' => 'pending_review',
                    'moderation_status' => 'pending',
                    'billing_status' => 'charged',
                    'user_budget' => '25.00',
                    'budget_type' => 'lifetime',
                    'lifetime_budget' => '25.00',
                    'currency_code' => 'USD',
                    'pricing_model' => 'cpc',
                    'unit_rate_micros' => 250000,
                    'budget_micros' => 25000000,
                    'markup_rate' => '0.0000',
                    'stripe_payment_intent_id' => 'pi_cpc',
                    'network_targeting' => [],
                    'total_charged' => '25.00',
                    'start' => null,
                    'end' => null,
                    'ads' => [
                        [
                            'headline' => 'My Show',
                            'primary_text' => null,
                            'image_url' => 'https://eventschedule.test/storage/flyer.png',
                            'variant' => 'A',
                            'status' => 'pending',
                            'destination' => 'the event\'s own page',
                        ],
                    ],
                    'billing' => [],
                ],
            ],
            'released' => [],
            'audit' => [
                ['promo.create', 'the buyer', 'BoostCampaign'],
                ['promo.create', 'the buyer', 'BoostCampaign'],
            ],
            'credit' => ['0.00'],
        ],
        'credit' => [
            'status' => 302,
            'to' => '/boost/{campaign}',
            'error' => '',
            'success' => 'Your promotion has been submitted for review. We will email you as soon as it is approved.',
            'errors' => null,
            'campaigns' => [
                [
                    'user' => 'the buyer',
                    'event' => 'the event',
                    'name' => 'My Show',
                    'status' => 'pending_review',
                    'moderation_status' => 'pending',
                    'billing_status' => 'charged',
                    'user_budget' => '25.00',
                    'budget_type' => 'lifetime',
                    'lifetime_budget' => '25.00',
                    'currency_code' => 'USD',
                    'pricing_model' => 'cpm',
                    'unit_rate_micros' => 2000000,
                    'budget_micros' => 25000000,
                    'markup_rate' => '0.0000',
                    'stripe_payment_intent_id' => null,
                    'network_targeting' => [],
                    'total_charged' => '25.00',
                    'start' => null,
                    'end' => null,
                    'ads' => [
                        [
                            'headline' => 'Come to my show',
                            'primary_text' => null,
                            'image_url' => '',
                            'variant' => 'A',
                            'status' => 'pending',
                            'destination' => 'the event\'s own page',
                        ],
                    ],
                    'billing' => [
                        [
                            'type' => 'charge',
                            'amount' => '25.00',
                            'meta_spend' => '0.00',
                            'markup_amount' => '25.00',
                            'status' => 'completed',
                            'notes' => 'Paid with promotion credit',
                        ],
                    ],
                ],
            ],
            'released' => [],
            'audit' => [
                ['promo.create', 'the buyer', 'BoostCampaign'],
            ],
            'credit' => ['5.00'],
        ],
        'zero rate' => [
            'status' => 302,
            'to' => '',
            'error' => 'Promotion pricing has not been set up on this site yet. Please contact the site administrator.',
            'success' => null,
            'errors' => null,
            'campaigns' => [],
            'released' => [
                [
                    'pi_confirmed',
                    'promotion_not_created',
                    'promo_abandon_',
                    'the event',
                    'promo',
                    'the buyer',
                ],
            ],
            'audit' => [],
            'credit' => [],
        ],
        'cap' => [
            'first' => [
                'status' => 302,
                'to' => '/boost/{campaign}',
                'error' => '',
                'success' => 'Your promotion has been submitted for review. We will email you as soon as it is approved.',
                'errors' => null,
                'campaigns' => [
                    [
                        'user' => 'the buyer',
                        'event' => 'the event',
                        'name' => 'My Show',
                        'status' => 'pending_review',
                        'moderation_status' => 'pending',
                        'billing_status' => 'charged',
                        'user_budget' => '25.00',
                        'budget_type' => 'lifetime',
                        'lifetime_budget' => '25.00',
                        'currency_code' => 'USD',
                        'pricing_model' => 'cpm',
                        'unit_rate_micros' => 2000000,
                        'budget_micros' => 25000000,
                        'markup_rate' => '0.0000',
                        'stripe_payment_intent_id' => 'pi_1',
                        'network_targeting' => [],
                        'total_charged' => '25.00',
                        'start' => null,
                        'end' => null,
                        'ads' => [
                            [
                                'headline' => 'Come to my show',
                                'primary_text' => null,
                                'image_url' => '',
                                'variant' => 'A',
                                'status' => 'pending',
                                'destination' => 'the event\'s own page',
                            ],
                        ],
                        'billing' => [],
                    ],
                ],
                'released' => [],
                'audit' => [
                    ['promo.create', 'the buyer', 'BoostCampaign'],
                ],
                'credit' => ['0.00'],
            ],
            'third' => [
                'status' => 302,
                'to' => '',
                'error' => 'You have reached the maximum number of active promotions for this schedule.',
                'success' => null,
                'errors' => null,
                'campaigns' => [
                    [
                        'user' => 'the buyer',
                        'event' => 'the event',
                        'name' => 'My Show',
                        'status' => 'pending_review',
                        'moderation_status' => 'pending',
                        'billing_status' => 'charged',
                        'user_budget' => '25.00',
                        'budget_type' => 'lifetime',
                        'lifetime_budget' => '25.00',
                        'currency_code' => 'USD',
                        'pricing_model' => 'cpm',
                        'unit_rate_micros' => 2000000,
                        'budget_micros' => 25000000,
                        'markup_rate' => '0.0000',
                        'stripe_payment_intent_id' => 'pi_1',
                        'network_targeting' => [],
                        'total_charged' => '25.00',
                        'start' => null,
                        'end' => null,
                        'ads' => [
                            [
                                'headline' => 'Come to my show',
                                'primary_text' => null,
                                'image_url' => '',
                                'variant' => 'A',
                                'status' => 'pending',
                                'destination' => 'the event\'s own page',
                            ],
                        ],
                        'billing' => [],
                    ],
                    [
                        'user' => 'the buyer',
                        'event' => 'the event',
                        'name' => 'My Show',
                        'status' => 'pending_review',
                        'moderation_status' => 'pending',
                        'billing_status' => 'charged',
                        'user_budget' => '25.00',
                        'budget_type' => 'lifetime',
                        'lifetime_budget' => '25.00',
                        'currency_code' => 'USD',
                        'pricing_model' => 'cpm',
                        'unit_rate_micros' => 2000000,
                        'budget_micros' => 25000000,
                        'markup_rate' => '0.0000',
                        'stripe_payment_intent_id' => 'pi_2',
                        'network_targeting' => [],
                        'total_charged' => '25.00',
                        'start' => null,
                        'end' => null,
                        'ads' => [
                            [
                                'headline' => 'Come to my show',
                                'primary_text' => null,
                                'image_url' => '',
                                'variant' => 'A',
                                'status' => 'pending',
                                'destination' => 'the event\'s own page',
                            ],
                        ],
                        'billing' => [],
                    ],
                ],
                'released' => [
                    [
                        'pi_3',
                        'promotion_not_created',
                        'promo_abandon_',
                        'the event',
                        'promo',
                        'the buyer',
                    ],
                ],
                'audit' => [
                    ['promo.create', 'the buyer', 'BoostCampaign'],
                    ['promo.create', 'the buyer', 'BoostCampaign'],
                ],
                'credit' => ['0.00'],
            ],
        ],
        'exact credit' => [
            'outcome' => [
                'status' => 302,
                'to' => '/boost/{campaign}',
                'error' => '',
                'success' => 'Your promotion has been submitted for review. We will email you as soon as it is approved.',
                'errors' => null,
                'campaigns' => [
                    [
                        'user' => 'the buyer',
                        'event' => 'the event',
                        'name' => 'My Show',
                        'status' => 'pending_review',
                        'moderation_status' => 'pending',
                        'billing_status' => 'charged',
                        'user_budget' => '25.00',
                        'budget_type' => 'lifetime',
                        'lifetime_budget' => '25.00',
                        'currency_code' => 'USD',
                        'pricing_model' => 'cpm',
                        'unit_rate_micros' => 2000000,
                        'budget_micros' => 25000000,
                        'markup_rate' => '0.0000',
                        'stripe_payment_intent_id' => null,
                        'network_targeting' => [],
                        'total_charged' => '25.00',
                        'start' => null,
                        'end' => null,
                        'ads' => [
                            [
                                'headline' => 'Come to my show',
                                'primary_text' => null,
                                'image_url' => '',
                                'variant' => 'A',
                                'status' => 'pending',
                                'destination' => 'the event\'s own page',
                            ],
                        ],
                        'billing' => [
                            [
                                'type' => 'charge',
                                'amount' => '25.00',
                                'meta_spend' => '0.00',
                                'markup_amount' => '25.00',
                                'status' => 'completed',
                                'notes' => 'Paid with promotion credit',
                            ],
                        ],
                    ],
                ],
                'released' => [],
                'audit' => [
                    ['promo.create', 'the buyer', 'BoostCampaign'],
                ],
                'credit' => ['0.00'],
            ],
            'candidates cached' => false,
        ],
        'custom domain' => [
            'status' => 302,
            'to' => '/boost/{campaign}',
            'error' => '',
            'success' => 'Your promotion has been submitted for review. We will email you as soon as it is approved.',
            'errors' => null,
            'campaigns' => [
                [
                    'user' => 'the buyer',
                    'event' => 'the event',
                    'name' => 'My Show',
                    'status' => 'pending_review',
                    'moderation_status' => 'pending',
                    'billing_status' => 'charged',
                    'user_budget' => '25.00',
                    'budget_type' => 'lifetime',
                    'lifetime_budget' => '25.00',
                    'currency_code' => 'USD',
                    'pricing_model' => 'cpm',
                    'unit_rate_micros' => 2000000,
                    'budget_micros' => 25000000,
                    'markup_rate' => '0.0000',
                    'stripe_payment_intent_id' => 'pi_confirmed',
                    'network_targeting' => [],
                    'total_charged' => '25.00',
                    'start' => null,
                    'end' => null,
                    'ads' => [
                        [
                            'headline' => 'Come to my show',
                            'primary_text' => null,
                            'image_url' => '',
                            'variant' => 'A',
                            'status' => 'pending',
                            'destination' => 'the event\'s own page',
                        ],
                    ],
                    'billing' => [],
                ],
            ],
            'released' => [],
            'audit' => [
                ['promo.create', 'the buyer', 'BoostCampaign'],
            ],
            'credit' => ['0.00'],
        ],
    ];

    /** Each case as recorded from the code before the purchase became an Action. */
    private function pin(string $case, array $got): void
    {
        $this->assertSame(self::PINNED[$case], json_decode(json_encode($got), true), $case);
    }
}
