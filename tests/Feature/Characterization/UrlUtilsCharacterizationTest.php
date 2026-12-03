<?php

namespace Tests\Feature\Characterization;

use App\Services\Links\ShortLinks;
use App\Services\Links\SocialPlatforms;
use App\Services\Links\TextLinks;
use App\Services\Links\WebAddresses;
use App\Services\Links\YouTubeLinks;
use App\Services\Mail\UnsubscribeLinks;
use App\Utils\UrlUtils;
use App\View\CancelButton;
use Tests\TestCase;

/**
 * UrlUtils's answers, pinned before its groups move to classes of their own (lane 18): the social
 * platforms, the short-link slugs, the owner-typed web addresses, YouTube links, linking text, and
 * the signed unsubscribe links. The values are today's, read off the code, not a judgement of them.
 */
class UrlUtilsCharacterizationTest extends TestCase
{
    public function test_unsubscribe_links_are_signed_over_the_base64_address(): void
    {
        $email = 'Someone+tag@example.com';
        $encoded = base64_encode($email);
        $sig = hash_hmac('sha256', $encoded, config('app.key'));

        $this->assertSame(hash_hmac('sha256', $email, config('app.key')), UnsubscribeLinks::signEmail($email));
        $this->assertTrue(UnsubscribeLinks::verifyEmailSignature($encoded, $sig));
        $this->assertFalse(UnsubscribeLinks::verifyEmailSignature($encoded, $sig.'0'));
        $this->assertFalse(UnsubscribeLinks::verifyEmailSignature($email, $sig));
        $this->assertSame(route('user.unsubscribe', ['email' => $encoded, 'sig' => $sig]), UnsubscribeLinks::userUnsubscribeUrl($email));
        $this->assertSame(route('user.unsubscribe', ['email' => $encoded, 'sig' => $sig, 'lang' => 'he']), UnsubscribeLinks::userUnsubscribeUrl($email, 'he'));
        $this->assertSame(route('user.unsubscribe', ['email' => $encoded, 'sig' => $sig]), UnsubscribeLinks::userUnsubscribeUrl($email, ''));
        $this->assertSame(route('role.unsubscribe.one_click', ['email' => $encoded, 'sig' => $sig]), UnsubscribeLinks::roleUnsubscribeOneClickUrl($email));
    }

    public function test_reserved_path_slugs_are_the_first_segments_routes_own_in_a_schedules_space(): void
    {
        $slugs = ShortLinks::reservedPathSlugs();

        foreach (['edit', 'followers'] as $slug) {
            $this->assertContains($slug, $slugs);
        }

        foreach (['', 'login', 'pricing', '{slug}'] as $slug) {
            $this->assertNotContains($slug, $slugs);
        }

        $this->assertSame($slugs, array_values(array_unique($slugs)));
        $this->assertSame($slugs, array_map('strtolower', $slugs));
        $this->assertSame($slugs, ShortLinks::reservedPathSlugs());
    }

    public function test_social_icons_fall_back_to_the_website_icon(): void
    {
        $this->assertNotSame('', SocialPlatforms::getSocialSvgPath('website'));
        $this->assertSame(SocialPlatforms::getSocialSvgPath('website'), SocialPlatforms::getSocialSvgPath('nothing-like-it'));
        $this->assertNotSame(SocialPlatforms::getSocialSvgPath('website'), SocialPlatforms::getSocialSvgPath('facebook'));
        $this->assertNotSame(SocialPlatforms::getSocialSvgPath('instagram'), SocialPlatforms::getSocialSvgPath('facebook'));
    }

    public function test_the_back_url_drops_the_edit_add_and_update_steps_of_the_previous_address(): void
    {
        $this->app['url']->setSessionResolver(fn () => $this->app['session']->driver());

        $this->app['session']->setPreviousUrl('https://eventschedule.test/acme/edit');
        $this->assertSame('https://eventschedule.test/acme', CancelButton::getBackUrl());

        $this->app['session']->setPreviousUrl('https://eventschedule.test/acme/schedule/add/update');
        $this->assertSame('https://eventschedule.test/acme/schedule', CancelButton::getBackUrl());

        $this->app['session']->setPreviousUrl('https://eventschedule.test/acme/schedule');
        $this->assertSame('https://eventschedule.test/acme/schedule', CancelButton::getBackUrl());
    }

    public function test_the_platform_tables_are_as_they_are_today(): void
    {
        $tables = [];

        foreach (['SUBDOMAIN_PLATFORMS', 'PLATFORM_DOMAINS', 'PLATFORM_SVG_PATHS', 'PLATFORM_BRAND_NAMES', 'ASKED_PLATFORM_PAGES', 'ACCOUNT_HOST_PREFIXES', 'FACEBOOK_HOST_PREFIXES', 'FACEBOOK_SHARE_KINDS', 'ACCOUNT_TABS', 'LINKEDIN_PAGE_KINDS', 'REDIRECT_SHIM_PARAMS', 'TRACKING_PARAMS'] as $name) {
            $tables[$name] = md5(serialize((new \ReflectionClassConstant(in_array($name, ['REDIRECT_SHIM_PARAMS', 'TRACKING_PARAMS'], true) ? WebAddresses::class : SocialPlatforms::class, $name))->getValue()));
        }

        $this->assertSame([
            'SUBDOMAIN_PLATFORMS' => 'aa118c55c8de1cc817dcd79288d41029',
            'PLATFORM_DOMAINS' => 'b692c1a76efa36343488890062a82ac8',
            'PLATFORM_SVG_PATHS' => '5ed7c55491e93d76938df0e32ccc3ec4',
            'PLATFORM_BRAND_NAMES' => 'ef48e156418b0a82d8d0ddf5ed8b15ed',
            'ASKED_PLATFORM_PAGES' => '1afc473bcab62b89a45bb7158c883f70',
            'ACCOUNT_HOST_PREFIXES' => '07209eca0f6feac1dca673e8ec818307',
            'FACEBOOK_HOST_PREFIXES' => '406a330b84a0bfa454dca4909b586448',
            'FACEBOOK_SHARE_KINDS' => '1afde72cb083254e5689c8290d41d7e8',
            'ACCOUNT_TABS' => '1c7ff4049dc04883563f2ab084669ce4',
            'LINKEDIN_PAGE_KINDS' => 'c6e47863869891b1fb763378db179fb7',
            'REDIRECT_SHIM_PARAMS' => '36c5d42f4d86961626f2d8298010c065',
            'TRACKING_PARAMS' => 'c0c5a176d13451004ffb03d435cb59a5',
        ], $tables);
    }

    public function test_detect_platform_answers_as_it_does_today(): void
    {
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://www.facebook.com/band'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('facebook.com/band'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://m.facebook.com/band'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://l.facebook.com/l.php?u=x'));
        $this->assertSame('instagram', SocialPlatforms::detectPlatform('https://instagram.com/band/'));
        $this->assertSame('instagram', SocialPlatforms::detectPlatform('https://www.instagram.com/band/reels/'));
        $this->assertSame('instagram', SocialPlatforms::detectPlatform('https://www.instagram.com/p/abc/'));
        $this->assertSame('instagram', SocialPlatforms::detectPlatform('https://instagram.com'));
        $this->assertSame('twitter', SocialPlatforms::detectPlatform('https://x.com/band'));
        $this->assertSame('twitter', SocialPlatforms::detectPlatform('https://twitter.com/band/status/1'));
        $this->assertSame('linkedin', SocialPlatforms::detectPlatform('https://www.linkedin.com/company/acme'));
        $this->assertSame('linkedin', SocialPlatforms::detectPlatform('https://uk.linkedin.com/in/jane'));
        $this->assertSame('linkedin', SocialPlatforms::detectPlatform('https://www.linkedin.com/company/'));
        $this->assertSame('linkedin', SocialPlatforms::detectPlatform('https://www.linkedin.com/company/in/jane'));
        $this->assertSame('linkedin', SocialPlatforms::detectPlatform('https://www.linkedin.com/company/acme/about/'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://www.facebook.com/profile.php?id=123&ref=x'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://www.facebook.com/profile.php'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/share/abc123'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/share/p/abc'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/p/Name-100063712345678'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/pages'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://web.facebook.com/band'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://developers.facebook.com/band'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/permalink.php?story_fbid=1'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/band/events'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/band/posts/1'));
        $this->assertSame('youtube', SocialPlatforms::detectPlatform('https://youtube.com/@band'));
        $this->assertSame('spotify', SocialPlatforms::detectPlatform('https://open.spotify.com/artist/1'));
        $this->assertSame('bandcamp', SocialPlatforms::detectPlatform('https://band.bandcamp.com'));
        $this->assertSame('whatsapp', SocialPlatforms::detectPlatform('https://chat.whatsapp.com/abc'));
        $this->assertSame('website', SocialPlatforms::detectPlatform('https://www.example.com/about'));
        $this->assertSame('website', SocialPlatforms::detectPlatform('example.org'));
        $this->assertSame('website', SocialPlatforms::detectPlatform(''));
        $this->assertSame('website', SocialPlatforms::detectPlatform('   '));
        $this->assertSame('twitter', SocialPlatforms::detectPlatform('https://x.com/@band'));
        $this->assertSame('twitter', SocialPlatforms::detectPlatform('https://x.com/band/media'));
        $this->assertSame('instagram', SocialPlatforms::detectPlatform('instagram.com/band?igsh=xyz'));
        $this->assertSame('instagram', SocialPlatforms::detectPlatform('https://www.instagram.com/band/?igsh=1#frag'));
        $this->assertSame('calendar', SocialPlatforms::detectPlatform('https://calendar.google.com/calendar/u/0?cid=1'));
        $this->assertSame('soundcloud', SocialPlatforms::detectPlatform('https://soundcloud.com/band'));
        $this->assertSame('tiktok', SocialPlatforms::detectPlatform('https://www.tiktok.com/@band'));
        $this->assertSame('website', SocialPlatforms::detectPlatform('https://linktr.ee/band'));
        $this->assertSame('website', SocialPlatforms::detectPlatform('https://evilfacebook.com/band'));
        $this->assertSame('website', SocialPlatforms::detectPlatform('https://facebook.com.evil.com/band'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('HTTPS://WWW.FACEBOOK.COM/Band'));
        $this->assertSame('twitter', SocialPlatforms::detectPlatform('https://mobile.twitter.com/band'));
        $this->assertSame('linkedin', SocialPlatforms::detectPlatform('https://www.linkedin.com/school/mit'));
        $this->assertSame('facebook', SocialPlatforms::detectPlatform('https://facebook.com/people/Jane/1'));
    }

    public function test_asked_account_platform_answers_as_it_does_today(): void
    {
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://www.facebook.com/band'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('facebook.com/band'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://m.facebook.com/band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://l.facebook.com/l.php?u=x'));
        $this->assertSame('instagram', SocialPlatforms::askedAccountPlatform('https://instagram.com/band/'));
        $this->assertSame('instagram', SocialPlatforms::askedAccountPlatform('https://www.instagram.com/band/reels/'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.instagram.com/p/abc/'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://instagram.com'));
        $this->assertSame('twitter', SocialPlatforms::askedAccountPlatform('https://x.com/band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://twitter.com/band/status/1'));
        $this->assertSame('linkedin', SocialPlatforms::askedAccountPlatform('https://www.linkedin.com/company/acme'));
        $this->assertSame('linkedin', SocialPlatforms::askedAccountPlatform('https://uk.linkedin.com/in/jane'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.linkedin.com/company/'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.linkedin.com/company/in/jane'));
        $this->assertSame('linkedin', SocialPlatforms::askedAccountPlatform('https://www.linkedin.com/company/acme/about/'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://www.facebook.com/profile.php?id=123&ref=x'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.facebook.com/profile.php'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://facebook.com/share/abc123'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://facebook.com/share/p/abc'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://facebook.com/p/Name-100063712345678'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://facebook.com/pages'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://web.facebook.com/band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://developers.facebook.com/band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://facebook.com/permalink.php?story_fbid=1'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://facebook.com/band/events'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://facebook.com/band/posts/1'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://youtube.com/@band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://open.spotify.com/artist/1'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://band.bandcamp.com'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://chat.whatsapp.com/abc'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.example.com/about'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('example.org'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform(''));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('   '));
        $this->assertSame('twitter', SocialPlatforms::askedAccountPlatform('https://x.com/@band'));
        $this->assertSame('twitter', SocialPlatforms::askedAccountPlatform('https://x.com/band/media'));
        $this->assertSame('instagram', SocialPlatforms::askedAccountPlatform('instagram.com/band?igsh=xyz'));
        $this->assertSame('instagram', SocialPlatforms::askedAccountPlatform('https://www.instagram.com/band/?igsh=1#frag'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://calendar.google.com/calendar/u/0?cid=1'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://soundcloud.com/band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.tiktok.com/@band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://linktr.ee/band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://evilfacebook.com/band'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://facebook.com.evil.com/band'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('HTTPS://WWW.FACEBOOK.COM/Band'));
        $this->assertSame('twitter', SocialPlatforms::askedAccountPlatform('https://mobile.twitter.com/band'));
        $this->assertSame('linkedin', SocialPlatforms::askedAccountPlatform('https://www.linkedin.com/school/mit'));
        $this->assertSame('facebook', SocialPlatforms::askedAccountPlatform('https://facebook.com/people/Jane/1'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform(null));
    }

    public function test_tidy_asked_link_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.facebook.com/band', SocialPlatforms::tidyAskedLink('https://www.facebook.com/band'));
        $this->assertSame('facebook.com/band', SocialPlatforms::tidyAskedLink('facebook.com/band'));
        $this->assertSame('https://m.facebook.com/band', SocialPlatforms::tidyAskedLink('https://m.facebook.com/band'));
        $this->assertSame('https://l.facebook.com/l.php?u=x', SocialPlatforms::tidyAskedLink('https://l.facebook.com/l.php?u=x'));
        $this->assertSame('https://instagram.com/band', SocialPlatforms::tidyAskedLink('https://instagram.com/band/'));
        $this->assertSame('https://www.instagram.com/band', SocialPlatforms::tidyAskedLink('https://www.instagram.com/band/reels/'));
        $this->assertSame('https://www.instagram.com/p/abc/', SocialPlatforms::tidyAskedLink('https://www.instagram.com/p/abc/'));
        $this->assertSame('https://instagram.com', SocialPlatforms::tidyAskedLink('https://instagram.com'));
        $this->assertSame('https://x.com/band', SocialPlatforms::tidyAskedLink('https://x.com/band'));
        $this->assertSame('https://twitter.com/band/status/1', SocialPlatforms::tidyAskedLink('https://twitter.com/band/status/1'));
        $this->assertSame('https://www.linkedin.com/company/acme', SocialPlatforms::tidyAskedLink('https://www.linkedin.com/company/acme'));
        $this->assertSame('https://uk.linkedin.com/in/jane', SocialPlatforms::tidyAskedLink('https://uk.linkedin.com/in/jane'));
        $this->assertSame('https://www.linkedin.com/company/', SocialPlatforms::tidyAskedLink('https://www.linkedin.com/company/'));
        $this->assertSame('https://www.linkedin.com/company/in/jane', SocialPlatforms::tidyAskedLink('https://www.linkedin.com/company/in/jane'));
        $this->assertSame('https://www.linkedin.com/company/acme', SocialPlatforms::tidyAskedLink('https://www.linkedin.com/company/acme/about/'));
        $this->assertSame('https://www.facebook.com/profile.php?id=123', SocialPlatforms::tidyAskedLink('https://www.facebook.com/profile.php?id=123&ref=x'));
        $this->assertSame('https://www.facebook.com/profile.php', SocialPlatforms::tidyAskedLink('https://www.facebook.com/profile.php'));
        $this->assertSame('https://facebook.com/share/abc123', SocialPlatforms::tidyAskedLink('https://facebook.com/share/abc123'));
        $this->assertSame('https://facebook.com/share/p/abc', SocialPlatforms::tidyAskedLink('https://facebook.com/share/p/abc'));
        $this->assertSame('https://facebook.com/p/Name-100063712345678', SocialPlatforms::tidyAskedLink('https://facebook.com/p/Name-100063712345678'));
        $this->assertSame('https://facebook.com/pages', SocialPlatforms::tidyAskedLink('https://facebook.com/pages'));
        $this->assertSame('https://web.facebook.com/band', SocialPlatforms::tidyAskedLink('https://web.facebook.com/band'));
        $this->assertSame('https://developers.facebook.com/band', SocialPlatforms::tidyAskedLink('https://developers.facebook.com/band'));
        $this->assertSame('https://facebook.com/permalink.php?story_fbid=1', SocialPlatforms::tidyAskedLink('https://facebook.com/permalink.php?story_fbid=1'));
        $this->assertSame('https://facebook.com/band', SocialPlatforms::tidyAskedLink('https://facebook.com/band/events'));
        $this->assertSame('https://facebook.com/band/posts/1', SocialPlatforms::tidyAskedLink('https://facebook.com/band/posts/1'));
        $this->assertSame('https://youtube.com/@band', SocialPlatforms::tidyAskedLink('https://youtube.com/@band'));
        $this->assertSame('https://open.spotify.com/artist/1', SocialPlatforms::tidyAskedLink('https://open.spotify.com/artist/1'));
        $this->assertSame('https://band.bandcamp.com', SocialPlatforms::tidyAskedLink('https://band.bandcamp.com'));
        $this->assertSame('https://chat.whatsapp.com/abc', SocialPlatforms::tidyAskedLink('https://chat.whatsapp.com/abc'));
        $this->assertSame('https://www.example.com/about', SocialPlatforms::tidyAskedLink('https://www.example.com/about'));
        $this->assertSame('example.org', SocialPlatforms::tidyAskedLink('example.org'));
        $this->assertSame('', SocialPlatforms::tidyAskedLink(''));
        $this->assertSame('', SocialPlatforms::tidyAskedLink('   '));
        $this->assertSame('https://x.com/@band', SocialPlatforms::tidyAskedLink('https://x.com/@band'));
        $this->assertSame('https://x.com/band', SocialPlatforms::tidyAskedLink('https://x.com/band/media'));
        $this->assertSame('instagram.com/band?igsh=xyz', SocialPlatforms::tidyAskedLink('instagram.com/band?igsh=xyz'));
        $this->assertSame('https://www.instagram.com/band', SocialPlatforms::tidyAskedLink('https://www.instagram.com/band/?igsh=1#frag'));
        $this->assertSame('https://calendar.google.com/calendar/u/0?cid=1', SocialPlatforms::tidyAskedLink('https://calendar.google.com/calendar/u/0?cid=1'));
        $this->assertSame('https://soundcloud.com/band', SocialPlatforms::tidyAskedLink('https://soundcloud.com/band'));
        $this->assertSame('https://www.tiktok.com/@band', SocialPlatforms::tidyAskedLink('https://www.tiktok.com/@band'));
        $this->assertSame('https://linktr.ee/band', SocialPlatforms::tidyAskedLink('https://linktr.ee/band'));
        $this->assertSame('https://evilfacebook.com/band', SocialPlatforms::tidyAskedLink('https://evilfacebook.com/band'));
        $this->assertSame('https://facebook.com.evil.com/band', SocialPlatforms::tidyAskedLink('https://facebook.com.evil.com/band'));
        $this->assertSame('HTTPS://WWW.FACEBOOK.COM/Band', SocialPlatforms::tidyAskedLink('HTTPS://WWW.FACEBOOK.COM/Band'));
        $this->assertSame('https://mobile.twitter.com/band', SocialPlatforms::tidyAskedLink('https://mobile.twitter.com/band'));
        $this->assertSame('https://www.linkedin.com/school/mit', SocialPlatforms::tidyAskedLink('https://www.linkedin.com/school/mit'));
        $this->assertSame('https://facebook.com/people/Jane/1', SocialPlatforms::tidyAskedLink('https://facebook.com/people/Jane/1'));
    }

    public function test_get_unique_platforms_answers_as_it_does_today(): void
    {
        $this->assertSame([0 => 'facebook', 1 => 'instagram', 2 => 'youtube', 3 => 'whatsapp', 4 => 'pinterest', 5 => 'skype', 6 => 'snapchat', 7 => 'spotify', 8 => 'soundcloud', 9 => 'twitter', 10 => 'vimeo', 11 => 'linkedin', 12 => 'tiktok', 13 => 'telegram', 14 => 'threads', 15 => 'discord', 16 => 'twitch', 17 => 'github', 18 => 'bandcamp', 19 => 'calendar', 20 => 'charidy'], SocialPlatforms::getUniquePlatforms());
    }

    public function test_link_slug_answers_as_it_does_today(): void
    {
        $this->assertSame('facebook', ShortLinks::linkSlug(['url' => 'https://facebook.com/x']));
        $this->assertSame('', ShortLinks::linkSlug((object) ['url' => 'https://example.com']));
        $this->assertSame('hello-world', ShortLinks::linkSlug(['url' => 'https://x.com/a', 'slug' => ' Hello World ']));
        $this->assertSame('', ShortLinks::linkSlug(['slug' => '']));
        $this->assertSame('', ShortLinks::linkSlug(['url' => 7]));
        $this->assertSame('slwm', ShortLinks::linkSlug(['url' => 'https://example.com', 'slug' => 'שלום']));
    }

    public function test_short_link_slugs_answers_as_it_does_today(): void
    {
        $this->assertSame([0 => 'facebook', 1 => 'promee', 2 => 'other', 3 => '', 4 => 'my-insta'], ShortLinks::shortLinkSlugs([0 => ['url' => 'https://facebook.com/band'], 1 => ['url' => 'https://promee.co.il/x'], 2 => ['url' => 'https://other.promee.co.il'], 3 => ['url' => ''], 4 => ['url' => 'https://insta.example.org', 'slug' => 'My Insta!']]));
        // b291dd4b5: a second link on a platform no longer takes the platform's name (it opened the first link)
        $this->assertSame([0 => 'facebook', 1 => '', 2 => ''], ShortLinks::shortLinkSlugs([0 => (object) ['url' => 'https://www.facebook.com/a'], 1 => (object) ['url' => 'https://facebook.com/b'], 2 => (object) ['url' => 'https://tickets.example.com']], [0 => 'tickets']));
        $this->assertSame([0 => 'facebook', 1 => 'facebook'], ShortLinks::shortLinkSlugs([0 => ['url' => 'https://foo.example.com', 'slug' => 'facebook'], 1 => ['url' => 'https://facebook.com/x']], []));
        $this->assertSame([0 => '', 1 => 'a-very-long-domain-name-that-g'], ShortLinks::shortLinkSlugs([0 => ['url' => 5], 1 => ['url' => 'https://a-very-long-domain-name-that-goes-on-and-on-forever.com']], [0 => 'Edit']));
        $this->assertSame([0 => 'whatsapp', 1 => 'chat'], ShortLinks::shortLinkSlugs(new \ArrayIterator([['url' => 'https://chat.whatsapp.com/x'], ['url' => 'https://chat.example.com']]), []));
    }

    public function test_normalize_link_slug_answers_as_it_does_today(): void
    {
        $this->assertSame('', ShortLinks::normalizeLinkSlug(null));
        $this->assertSame('', ShortLinks::normalizeLinkSlug(''));
        $this->assertSame('hello-world', ShortLinks::normalizeLinkSlug('  Hello World  '));
        $this->assertSame('slwm-wlm', ShortLinks::normalizeLinkSlug('שלום עולם'));
        $this->assertSame('ab-ab-ab-ab-ab-ab-ab-ab-ab-ab', ShortLinks::normalizeLinkSlug('ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-'));
        $this->assertSame('abcdefghijklmnopqrstuvwxyzabc', ShortLinks::normalizeLinkSlug('abcdefghijklmnopqrstuvwxyzabc-def'));
        $this->assertSame('', ShortLinks::normalizeLinkSlug('---'));
        $this->assertSame('a-b-c', ShortLinks::normalizeLinkSlug('A_B c'));
    }

    public function test_suggest_link_slug_answers_as_it_does_today(): void
    {
        $this->assertSame('facebook', ShortLinks::suggestLinkSlug('https://facebook.com/x', []));
        $this->assertSame('facebook-2', ShortLinks::suggestLinkSlug('https://facebook.com/x', [0 => 'facebook']));
        $this->assertSame('facebook-3', ShortLinks::suggestLinkSlug('https://facebook.com/x', [0 => 'facebook', 1 => 'facebook-2']));
        $this->assertSame('promee', ShortLinks::suggestLinkSlug('https://promee.co.il', []));
        $this->assertSame('whatsapp', ShortLinks::suggestLinkSlug('https://chat.whatsapp.com/a', []));
        $this->assertSame('', ShortLinks::suggestLinkSlug('', []));
        $this->assertSame('', ShortLinks::suggestLinkSlug('https://promee.co.il', [0 => 'promee', 1 => 'promee-2', 2 => 'promee-3', 3 => 'promee-4', 4 => 'promee-5', 5 => 'promee-6', 6 => 'promee-7', 7 => 'promee-8', 8 => 'promee-9', 9 => 'promee-10', 10 => 'promee-11', 11 => 'promee-12', 12 => 'promee-13', 13 => 'promee-14', 14 => 'promee-15', 15 => 'promee-16', 16 => 'promee-17', 17 => 'promee-18', 18 => 'promee-19', 19 => 'promee-20', 20 => 'promee-21', 21 => 'promee-22', 22 => 'promee-23', 23 => 'promee-24', 24 => 'promee-25', 25 => 'promee-26', 26 => 'promee-27', 27 => 'promee-28', 28 => 'promee-29', 29 => 'promee-30', 30 => 'promee-31', 31 => 'promee-32', 32 => 'promee-33', 33 => 'promee-34', 34 => 'promee-35', 35 => 'promee-36', 36 => 'promee-37', 37 => 'promee-38', 38 => 'promee-39', 39 => 'promee-40', 40 => 'promee-41', 41 => 'promee-42', 42 => 'promee-43', 43 => 'promee-44', 44 => 'promee-45', 45 => 'promee-46', 46 => 'promee-47', 47 => 'promee-48', 48 => 'promee-49', 49 => 'promee-50', 50 => 'promee-51', 51 => 'promee-52', 52 => 'promee-53', 53 => 'promee-54', 54 => 'promee-55', 55 => 'promee-56', 56 => 'promee-57', 57 => 'promee-58', 58 => 'promee-59', 59 => 'promee-60', 60 => 'promee-61', 61 => 'promee-62', 62 => 'promee-63', 63 => 'promee-64', 64 => 'promee-65', 65 => 'promee-66', 66 => 'promee-67', 67 => 'promee-68', 68 => 'promee-69', 69 => 'promee-70', 70 => 'promee-71', 71 => 'promee-72', 72 => 'promee-73', 73 => 'promee-74', 74 => 'promee-75', 75 => 'promee-76', 76 => 'promee-77', 77 => 'promee-78', 78 => 'promee-79', 79 => 'promee-80', 80 => 'promee-81', 81 => 'promee-82', 82 => 'promee-83', 83 => 'promee-84', 84 => 'promee-85', 85 => 'promee-86', 86 => 'promee-87', 87 => 'promee-88', 88 => 'promee-89', 89 => 'promee-90', 90 => 'promee-91', 91 => 'promee-92', 92 => 'promee-93', 93 => 'promee-94', 94 => 'promee-95', 95 => 'promee-96', 96 => 'promee-97', 97 => 'promee-98', 98 => 'promee-99']));
    }

    public function test_get_platform_brand_name_answers_as_it_does_today(): void
    {
        $this->assertSame('X', SocialPlatforms::getPlatformBrandName('twitter'));
        $this->assertSame('SoundCloud', SocialPlatforms::getPlatformBrandName('soundcloud'));
        $this->assertSame('Website', SocialPlatforms::getPlatformBrandName('website'));
        $this->assertSame('Unknownthing', SocialPlatforms::getPlatformBrandName('unknownthing'));
        $this->assertSame('', SocialPlatforms::getPlatformBrandName(''));
    }

    public function test_shown_answers_as_it_does_today(): void
    {
        $this->assertSame('example.com/a', WebAddresses::shown('https://www.example.com/a/?fbclid=1'));
        $this->assertSame('example.com', WebAddresses::shown('http://example.com/#x'));
        $this->assertSame('example.com', WebAddresses::shown('www.example.com/'));
        $this->assertSame('example.com/a/b', WebAddresses::shown('https://example.com/a/b/'));
        $this->assertSame('', WebAddresses::shown(''));
        $this->assertSame('x.com', WebAddresses::shown('https://x.com/?a b'));
    }

    public function test_clean_answers_as_it_does_today(): void
    {
        $this->assertSame('example.com', WebAddresses::clean('https://www.example.com/'));
        $this->assertSame('example.com/a', WebAddresses::clean('http://example.com/a/'));
        $this->assertSame('x.com', WebAddresses::clean('www.x.com'));
        $this->assertSame('ftp://www.x.com', WebAddresses::clean('ftp://www.x.com/'));
        $this->assertSame('www.x.com', WebAddresses::clean('https://www.www.x.com//'));
        $this->assertSame('example.com?q=1', WebAddresses::clean('example.com?q=1/'));
    }

    public function test_unwrap_redirect_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', WebAddresses::unwrapRedirect('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', WebAddresses::unwrapRedirect('http://example.com/path/?a=1#x'));
        $this->assertSame('example.com', WebAddresses::unwrapRedirect('example.com'));
        $this->assertSame('www.example.com/tickets', WebAddresses::unwrapRedirect('www.example.com/tickets'));
        $this->assertSame('javascript:alert(1)', WebAddresses::unwrapRedirect('javascript:alert(1)'));
        $this->assertSame('JAVASCRIPT:alert(1)', WebAddresses::unwrapRedirect('JAVASCRIPT:alert(1)'));
        $this->assertSame('java	script:alert(1)', WebAddresses::unwrapRedirect('java	script:alert(1)'));
        $this->assertSame('https://example.com', WebAddresses::unwrapRedirect(' https://example.com '));
        $this->assertSame('mailto:a@b.com', WebAddresses::unwrapRedirect('mailto:a@b.com'));
        $this->assertSame('tel:+1 555', WebAddresses::unwrapRedirect('tel:+1 555'));
        $this->assertSame('mailto:', WebAddresses::unwrapRedirect('mailto:'));
        $this->assertSame('data:text/html,x', WebAddresses::unwrapRedirect('data:text/html,x'));
        $this->assertSame('Zoom 884 1234', WebAddresses::unwrapRedirect('Zoom 884 1234'));
        $this->assertSame('info@venue.com', WebAddresses::unwrapRedirect('info@venue.com'));
        $this->assertSame('https://münchen.de/x', WebAddresses::unwrapRedirect('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', WebAddresses::unwrapRedirect('https://127.0.0.1/'));
        $this->assertSame('localhost:8000', WebAddresses::unwrapRedirect('localhost:8000'));
        $this->assertSame('https://localhost/', WebAddresses::unwrapRedirect('https://localhost/'));
        $this->assertSame('pw.998877', WebAddresses::unwrapRedirect('pw.998877'));
        $this->assertSame('//example.com/x', WebAddresses::unwrapRedirect('//example.com/x'));
        $this->assertSame('example.com:8080/room', WebAddresses::unwrapRedirect('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', WebAddresses::unwrapRedirect('https://EXAMPLE.com./'));
        $this->assertSame(null, WebAddresses::unwrapRedirect(''));
        $this->assertSame(null, WebAddresses::unwrapRedirect(null));
        $this->assertSame('https://', WebAddresses::unwrapRedirect('https://'));
        $this->assertSame('ftp://example.com/', WebAddresses::unwrapRedirect('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', WebAddresses::unwrapRedirect('https://xn--mnchen-3ya.de/'));
        $this->assertSame("https://example.com/\nx", WebAddresses::unwrapRedirect("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', WebAddresses::unwrapRedirect('https://user@example.com/'));
        $this->assertSame('user@example.com/x', WebAddresses::unwrapRedirect('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?utm_source=x&b=2', WebAddresses::unwrapRedirect('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://example.com/?a=1', WebAddresses::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://example.com/x', WebAddresses::unwrapRedirect('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', WebAddresses::unwrapRedirect('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', WebAddresses::unwrapRedirect('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag', WebAddresses::unwrapRedirect('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/?fbclid=1', WebAddresses::unwrapRedirect('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1#top', WebAddresses::unwrapRedirect('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?UTM_Medium=x&keep=1', WebAddresses::unwrapRedirect('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/?&&gclid=1&&', WebAddresses::unwrapRedirect('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', WebAddresses::unwrapRedirect('https://example.com/#?fbclid=1'));
        $this->assertSame('example.com/?fbclid=1', WebAddresses::unwrapRedirect('example.com/?fbclid=1'));
        $this->assertSame('https://example.com', WebAddresses::unwrapRedirect('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://a.com', WebAddresses::unwrapRedirect('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_normalize_website_url_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', WebAddresses::normalizeWebsiteUrl('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', WebAddresses::normalizeWebsiteUrl('http://example.com/path/?a=1#x'));
        $this->assertSame('example.com', WebAddresses::normalizeWebsiteUrl('example.com'));
        $this->assertSame('www.example.com/tickets', WebAddresses::normalizeWebsiteUrl('www.example.com/tickets'));
        $this->assertSame('javascript:alert(1)', WebAddresses::normalizeWebsiteUrl('javascript:alert(1)'));
        $this->assertSame('JAVASCRIPT:alert(1)', WebAddresses::normalizeWebsiteUrl('JAVASCRIPT:alert(1)'));
        $this->assertSame('java	script:alert(1)', WebAddresses::normalizeWebsiteUrl('java	script:alert(1)'));
        $this->assertSame('https://example.com', WebAddresses::normalizeWebsiteUrl(' https://example.com '));
        $this->assertSame('mailto:a@b.com', WebAddresses::normalizeWebsiteUrl('mailto:a@b.com'));
        $this->assertSame('tel:+1 555', WebAddresses::normalizeWebsiteUrl('tel:+1 555'));
        $this->assertSame('mailto:', WebAddresses::normalizeWebsiteUrl('mailto:'));
        $this->assertSame('data:text/html,x', WebAddresses::normalizeWebsiteUrl('data:text/html,x'));
        $this->assertSame('Zoom 884 1234', WebAddresses::normalizeWebsiteUrl('Zoom 884 1234'));
        $this->assertSame('info@venue.com', WebAddresses::normalizeWebsiteUrl('info@venue.com'));
        $this->assertSame('https://münchen.de/x', WebAddresses::normalizeWebsiteUrl('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', WebAddresses::normalizeWebsiteUrl('https://127.0.0.1/'));
        $this->assertSame('localhost:8000', WebAddresses::normalizeWebsiteUrl('localhost:8000'));
        $this->assertSame('https://localhost/', WebAddresses::normalizeWebsiteUrl('https://localhost/'));
        $this->assertSame('pw.998877', WebAddresses::normalizeWebsiteUrl('pw.998877'));
        $this->assertSame('//example.com/x', WebAddresses::normalizeWebsiteUrl('//example.com/x'));
        $this->assertSame('example.com:8080/room', WebAddresses::normalizeWebsiteUrl('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', WebAddresses::normalizeWebsiteUrl('https://EXAMPLE.com./'));
        $this->assertSame(null, WebAddresses::normalizeWebsiteUrl(''));
        $this->assertSame(null, WebAddresses::normalizeWebsiteUrl(null));
        $this->assertSame('https://', WebAddresses::normalizeWebsiteUrl('https://'));
        $this->assertSame('ftp://example.com/', WebAddresses::normalizeWebsiteUrl('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', WebAddresses::normalizeWebsiteUrl('https://xn--mnchen-3ya.de/'));
        $this->assertSame("https://example.com/\nx", WebAddresses::normalizeWebsiteUrl("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', WebAddresses::normalizeWebsiteUrl('https://user@example.com/'));
        $this->assertSame('user@example.com/x', WebAddresses::normalizeWebsiteUrl('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?b=2', WebAddresses::normalizeWebsiteUrl('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://example.com/?a=1', WebAddresses::normalizeWebsiteUrl('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://example.com/x', WebAddresses::normalizeWebsiteUrl('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', WebAddresses::normalizeWebsiteUrl('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', WebAddresses::normalizeWebsiteUrl('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?a.b=2&a=1&a=2&x[]=1#frag', WebAddresses::normalizeWebsiteUrl('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/', WebAddresses::normalizeWebsiteUrl('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/#top', WebAddresses::normalizeWebsiteUrl('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?keep=1', WebAddresses::normalizeWebsiteUrl('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/', WebAddresses::normalizeWebsiteUrl('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', WebAddresses::normalizeWebsiteUrl('https://example.com/#?fbclid=1'));
        $this->assertSame('example.com/?fbclid=1', WebAddresses::normalizeWebsiteUrl('example.com/?fbclid=1'));
        $this->assertSame('https://example.com', WebAddresses::normalizeWebsiteUrl('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://a.com', WebAddresses::normalizeWebsiteUrl('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_safe_href_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', WebAddresses::safeHref('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', WebAddresses::safeHref('http://example.com/path/?a=1#x'));
        $this->assertSame('https://example.com', WebAddresses::safeHref('example.com'));
        $this->assertSame('https://www.example.com/tickets', WebAddresses::safeHref('www.example.com/tickets'));
        $this->assertSame(null, WebAddresses::safeHref('javascript:alert(1)'));
        $this->assertSame(null, WebAddresses::safeHref('JAVASCRIPT:alert(1)'));
        $this->assertSame(null, WebAddresses::safeHref('java	script:alert(1)'));
        $this->assertSame('https://example.com', WebAddresses::safeHref(' https://example.com '));
        $this->assertSame(null, WebAddresses::safeHref('mailto:a@b.com'));
        $this->assertSame(null, WebAddresses::safeHref('tel:+1 555'));
        $this->assertSame(null, WebAddresses::safeHref('mailto:'));
        $this->assertSame(null, WebAddresses::safeHref('data:text/html,x'));
        $this->assertSame(null, WebAddresses::safeHref('Zoom 884 1234'));
        $this->assertSame(null, WebAddresses::safeHref('info@venue.com'));
        $this->assertSame('https://münchen.de/x', WebAddresses::safeHref('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', WebAddresses::safeHref('https://127.0.0.1/'));
        $this->assertSame(null, WebAddresses::safeHref('localhost:8000'));
        $this->assertSame('https://localhost/', WebAddresses::safeHref('https://localhost/'));
        $this->assertSame(null, WebAddresses::safeHref('pw.998877'));
        $this->assertSame('https://example.com/x', WebAddresses::safeHref('//example.com/x'));
        $this->assertSame('https://example.com:8080/room', WebAddresses::safeHref('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', WebAddresses::safeHref('https://EXAMPLE.com./'));
        $this->assertSame(null, WebAddresses::safeHref(''));
        $this->assertSame(null, WebAddresses::safeHref(null));
        $this->assertSame(null, WebAddresses::safeHref(42));
        $this->assertSame(null, WebAddresses::safeHref('https://'));
        $this->assertSame(null, WebAddresses::safeHref('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', WebAddresses::safeHref('https://xn--mnchen-3ya.de/'));
        $this->assertSame(null, WebAddresses::safeHref("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', WebAddresses::safeHref('https://user@example.com/'));
        $this->assertSame(null, WebAddresses::safeHref('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?utm_source=x&b=2', WebAddresses::safeHref('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT', WebAddresses::safeHref('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://www.google.com/url?q=https://example.com/x&sa=D', WebAddresses::safeHref('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', WebAddresses::safeHref('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', WebAddresses::safeHref('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag', WebAddresses::safeHref('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/?fbclid=1', WebAddresses::safeHref('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1#top', WebAddresses::safeHref('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?UTM_Medium=x&keep=1', WebAddresses::safeHref('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/?&&gclid=1&&', WebAddresses::safeHref('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', WebAddresses::safeHref('https://example.com/#?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1', WebAddresses::safeHref('example.com/?fbclid=1'));
        $this->assertSame('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com', WebAddresses::safeHref('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://www.google.co.uk/url?url=https://a.com', WebAddresses::safeHref('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_safe_action_href_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', WebAddresses::safeActionHref('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', WebAddresses::safeActionHref('http://example.com/path/?a=1#x'));
        $this->assertSame('https://example.com', WebAddresses::safeActionHref('example.com'));
        $this->assertSame('https://www.example.com/tickets', WebAddresses::safeActionHref('www.example.com/tickets'));
        $this->assertSame(null, WebAddresses::safeActionHref('javascript:alert(1)'));
        $this->assertSame(null, WebAddresses::safeActionHref('JAVASCRIPT:alert(1)'));
        $this->assertSame(null, WebAddresses::safeActionHref('java	script:alert(1)'));
        $this->assertSame('https://example.com', WebAddresses::safeActionHref(' https://example.com '));
        $this->assertSame('mailto:a@b.com', WebAddresses::safeActionHref('mailto:a@b.com'));
        $this->assertSame('tel:+1 555', WebAddresses::safeActionHref('tel:+1 555'));
        $this->assertSame(null, WebAddresses::safeActionHref('mailto:'));
        $this->assertSame(null, WebAddresses::safeActionHref('data:text/html,x'));
        $this->assertSame(null, WebAddresses::safeActionHref('Zoom 884 1234'));
        $this->assertSame(null, WebAddresses::safeActionHref('info@venue.com'));
        $this->assertSame('https://münchen.de/x', WebAddresses::safeActionHref('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', WebAddresses::safeActionHref('https://127.0.0.1/'));
        $this->assertSame(null, WebAddresses::safeActionHref('localhost:8000'));
        $this->assertSame('https://localhost/', WebAddresses::safeActionHref('https://localhost/'));
        $this->assertSame(null, WebAddresses::safeActionHref('pw.998877'));
        $this->assertSame('https://example.com/x', WebAddresses::safeActionHref('//example.com/x'));
        $this->assertSame('https://example.com:8080/room', WebAddresses::safeActionHref('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', WebAddresses::safeActionHref('https://EXAMPLE.com./'));
        $this->assertSame(null, WebAddresses::safeActionHref(''));
        $this->assertSame(null, WebAddresses::safeActionHref(null));
        $this->assertSame(null, WebAddresses::safeActionHref(42));
        $this->assertSame(null, WebAddresses::safeActionHref('https://'));
        $this->assertSame(null, WebAddresses::safeActionHref('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', WebAddresses::safeActionHref('https://xn--mnchen-3ya.de/'));
        $this->assertSame(null, WebAddresses::safeActionHref("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', WebAddresses::safeActionHref('https://user@example.com/'));
        $this->assertSame(null, WebAddresses::safeActionHref('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?utm_source=x&b=2', WebAddresses::safeActionHref('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT', WebAddresses::safeActionHref('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://www.google.com/url?q=https://example.com/x&sa=D', WebAddresses::safeActionHref('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', WebAddresses::safeActionHref('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', WebAddresses::safeActionHref('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag', WebAddresses::safeActionHref('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/?fbclid=1', WebAddresses::safeActionHref('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1#top', WebAddresses::safeActionHref('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?UTM_Medium=x&keep=1', WebAddresses::safeActionHref('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/?&&gclid=1&&', WebAddresses::safeActionHref('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', WebAddresses::safeActionHref('https://example.com/#?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1', WebAddresses::safeActionHref('example.com/?fbclid=1'));
        $this->assertSame('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com', WebAddresses::safeActionHref('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://www.google.co.uk/url?url=https://a.com', WebAddresses::safeActionHref('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_link_host_answers_as_it_does_today(): void
    {
        $this->assertSame('www.example.com', WebAddresses::linkHost('https://www.example.com/'));
        $this->assertSame('example.com', WebAddresses::linkHost('http://example.com/path/?a=1#x'));
        $this->assertSame('example.com', WebAddresses::linkHost('example.com'));
        $this->assertSame('www.example.com', WebAddresses::linkHost('www.example.com/tickets'));
        $this->assertSame('', WebAddresses::linkHost('javascript:alert(1)'));
        $this->assertSame('', WebAddresses::linkHost('JAVASCRIPT:alert(1)'));
        $this->assertSame('', WebAddresses::linkHost('java	script:alert(1)'));
        $this->assertSame('example.com', WebAddresses::linkHost(' https://example.com '));
        $this->assertSame('', WebAddresses::linkHost('mailto:a@b.com'));
        $this->assertSame('', WebAddresses::linkHost('tel:+1 555'));
        $this->assertSame('', WebAddresses::linkHost('mailto:'));
        $this->assertSame('', WebAddresses::linkHost('data:text/html,x'));
        $this->assertSame('', WebAddresses::linkHost('Zoom 884 1234'));
        $this->assertSame('', WebAddresses::linkHost('info@venue.com'));
        $this->assertSame('münchen.de', WebAddresses::linkHost('https://münchen.de/x'));
        $this->assertSame('', WebAddresses::linkHost('https://127.0.0.1/'));
        $this->assertSame('', WebAddresses::linkHost('localhost:8000'));
        $this->assertSame('', WebAddresses::linkHost('https://localhost/'));
        $this->assertSame('', WebAddresses::linkHost('pw.998877'));
        $this->assertSame('example.com', WebAddresses::linkHost('//example.com/x'));
        $this->assertSame('example.com', WebAddresses::linkHost('example.com:8080/room'));
        $this->assertSame('example.com', WebAddresses::linkHost('https://EXAMPLE.com./'));
        $this->assertSame('', WebAddresses::linkHost(''));
        $this->assertSame('', WebAddresses::linkHost(null));
        $this->assertSame('', WebAddresses::linkHost(42));
        $this->assertSame('', WebAddresses::linkHost('https://'));
        $this->assertSame('', WebAddresses::linkHost('ftp://example.com/'));
        $this->assertSame('xn--mnchen-3ya.de', WebAddresses::linkHost('https://xn--mnchen-3ya.de/'));
        $this->assertSame('', WebAddresses::linkHost("https://example.com/\nx"));
        $this->assertSame('example.com', WebAddresses::linkHost('https://user@example.com/'));
        $this->assertSame('', WebAddresses::linkHost('user@example.com/x'));
        $this->assertSame('example.co.uk', WebAddresses::linkHost('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('l.facebook.com', WebAddresses::linkHost('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('www.google.com', WebAddresses::linkHost('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('google.com', WebAddresses::linkHost('https://google.com/search?q=https://example.com'));
        $this->assertSame('l.facebook.com', WebAddresses::linkHost('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('example.com', WebAddresses::linkHost('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('example.com', WebAddresses::linkHost('https://example.com/?fbclid=1'));
        $this->assertSame('example.com', WebAddresses::linkHost('https://example.com/?fbclid=1#top'));
        $this->assertSame('example.com', WebAddresses::linkHost('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('example.com', WebAddresses::linkHost('https://example.com/?&&gclid=1&&'));
        $this->assertSame('example.com', WebAddresses::linkHost('https://example.com/#?fbclid=1'));
        $this->assertSame('example.com', WebAddresses::linkHost('example.com/?fbclid=1'));
        $this->assertSame('l.instagram.com', WebAddresses::linkHost('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('www.google.co.uk', WebAddresses::linkHost('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_get_brand_answers_as_it_does_today(): void
    {
        $this->assertSame('Facebook', SocialPlatforms::getBrand('https://www.facebook.com/band'));
        $this->assertSame('Bandcamp', SocialPlatforms::getBrand('https://band.bandcamp.com/album'));
        $this->assertSame('Linktr', SocialPlatforms::getBrand('https://linktr.ee/x'));
        $this->assertSame('Example', SocialPlatforms::getBrand('example.org'));
        $this->assertSame('Shop', SocialPlatforms::getBrand('https://shop.example.com'));
        $this->assertSame('Substack', SocialPlatforms::getBrand('https://band.substack.com'));
        $this->assertSame('Https://www', SocialPlatforms::getBrand('HTTPS://WWW.X.COM'));
    }

    public function test_get_handle_answers_as_it_does_today(): void
    {
        $this->assertSame('@band', SocialPlatforms::getHandle('https://www.facebook.com/band'));
        $this->assertSame('@band', SocialPlatforms::getHandle('https://band.bandcamp.com/album'));
        $this->assertSame('@band', SocialPlatforms::getHandle('https://x.com/@band/'));
        $this->assertSame('', SocialPlatforms::getHandle('https://example.com'));
        $this->assertSame('@b', SocialPlatforms::getHandle('https://example.com/a/b//'));
        $this->assertSame('', SocialPlatforms::getHandle('https://calendar.google.com/x'));
        $this->assertSame('@band', SocialPlatforms::getHandle('https://band.substack.com'));
    }

    public function test_get_you_tube_thumbnail_answers_as_it_does_today(): void
    {
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/watch?v=short'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        // YouTube Music plays the same videos under the same ids (NewsletterVideoLinkTest).
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('https://vimeo.com/123'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('not a url'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail(''));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('https://youtu.be/'));
        $this->assertSame(null, YouTubeLinks::getYouTubeThumbnail('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_extract_you_tube_video_id_answers_as_it_does_today(): void
    {
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/watch?v=short'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('https://vimeo.com/123'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('not a url'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId(''));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('https://youtu.be/'));
        $this->assertSame(null, YouTubeLinks::extractYouTubeVideoId('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_get_you_tube_embed_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/watch?v=short'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('https://vimeo.com/123'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('not a url'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed(''));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('https://youtu.be/'));
        $this->assertSame(false, YouTubeLinks::getYouTubeEmbed('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_get_canonical_you_tube_url_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=short'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('https://vimeo.com/123'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('not a url'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl(''));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('https://youtu.be/'));
        $this->assertSame(null, YouTubeLinks::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_convert_urls_to_links_answers_as_it_does_today(): void
    {
        $this->assertSame('See <a href="https://example.com/a?b=1" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://example.com/a?b=1</a> now', TextLinks::convertUrlsToLinks('See https://example.com/a?b=1 now'));
        $this->assertSame('<p>Go to <a href="http://example.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">http://example.com</a></p>', TextLinks::convertUrlsToLinks('<p>Go to http://example.com</p>'));
        $this->assertSame('<a href="https://x.com">https://x.com</a> and <a href="https://y.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://y.com</a>', TextLinks::convertUrlsToLinks('<a href="https://x.com">https://x.com</a> and https://y.com'));
        $this->assertSame('<img alt="https://evil.com/&quot;onerror" src="x"> <a href="https://ok.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://ok.com</a>', TextLinks::convertUrlsToLinks('<img alt="https://evil.com/&quot;onerror" src="x"> https://ok.com'));
        $this->assertSame('<a href="ftp://files.example.com/a.zip" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">ftp://files.example.com/a.zip</a>', TextLinks::convertUrlsToLinks('ftp://files.example.com/a.zip'));
        $this->assertSame('href="https://quoted.com"', TextLinks::convertUrlsToLinks('href="https://quoted.com"'));
        $this->assertSame('', TextLinks::convertUrlsToLinks(''));
        $this->assertSame('', TextLinks::convertUrlsToLinks(null));
        $this->assertSame('<p>One <a href="https://a.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://a.com</a><br>two <a href="https://b.com." target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://b.com.</a></p>', TextLinks::convertUrlsToLinks('<p>One https://a.com<br>two https://b.com.</p>'));
        $this->assertSame('<A HREF="x">https://in.com</A> <a href="https://out.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://out.com</a>', TextLinks::convertUrlsToLinks('<A HREF="x">https://in.com</A> https://out.com'));
        $this->assertSame('<a>unclosed https://c.com', TextLinks::convertUrlsToLinks('<a>unclosed https://c.com'));
        $this->assertSame('<a href="https://a.com/&quot;x&quot;" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://a.com/&quot;x&quot;</a><b>', TextLinks::convertUrlsToLinks('https://a.com/"x"<b>'));
        $this->assertSame('Text with <a href="https://example.com/" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://example.com/</a><script>', TextLinks::convertUrlsToLinks('Text with https://example.com/<script>'));
        $this->assertSame('mixed <a href="HTTPS://UPPER.COM" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">HTTPS://UPPER.COM</a> ok', TextLinks::convertUrlsToLinks('mixed HTTPS://UPPER.COM ok'));
        $this->assertSame('line <a href="https://nl.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://nl.com</a>	tab', TextLinks::convertUrlsToLinks('line https://nl.com	tab'));
        $this->assertSame('</a> <a href="https://stray.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://stray.com</a>', TextLinks::convertUrlsToLinks('</a> https://stray.com'));
    }

    public function test_detect_platform_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('facebook', SocialPlatforms::detectPlatform(' facebook.com/band'));
        $this->assertSame('instagram', SocialPlatforms::detectPlatform('  instagram.com/x  '));
    }

    public function test_asked_account_platform_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('instagram', SocialPlatforms::askedAccountPlatform('  https://instagram.com/band  '));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.instagram.com/EXPLORE'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.instagram.com/Reels'));
        $this->assertSame(null, SocialPlatforms::askedAccountPlatform('https://www.linkedin.com/company/IN/jane'));
        $this->assertSame('linkedin', SocialPlatforms::askedAccountPlatform('https://www.linkedin.com/IN/jane'));
    }

    public function test_short_link_slugs_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame([0 => 'promee', 1 => '', 2 => 'other'], ShortLinks::shortLinkSlugs([0 => ['url' => 'https://promee.co.il/a'], 1 => ['url' => 'https://promee.co.il/b'], 2 => ['url' => 'https://other.example.com']], []));
        $this->assertSame([0 => ''], ShortLinks::shortLinkSlugs([0 => ['url' => 'https://promee.co.il/a']], [0 => 'Promee']));
        $this->assertSame([0 => 'promee', 1 => 'facebook'], ShortLinks::shortLinkSlugs([0 => ['url' => 'https://promee.co.il/a'], 1 => ['url' => 'https://facebook.com/x']], [0 => 'FACEBOOK']));
    }

    public function test_clean_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('example.com/box', WebAddresses::clean('https://www.example.com/box/'));
        $this->assertSame('example.com/x_', WebAddresses::clean('example.com/x_'));
    }

    public function test_unwrap_redirect_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('https://a.com/', WebAddresses::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fa.com%252F'));
        $this->assertSame('https://a.com/', WebAddresses::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fl.facebook.com%252Fl.php%253Fu%253Dhttps%25253A%25252F%25252Fa.com%25252F'));
        $this->assertSame('https://l.facebook.com/l.php?u=https%3A%2F%2Fa.com%2F', WebAddresses::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fl.facebook.com%252Fl.php%253Fu%253Dhttps%25253A%25252F%25252Fl.facebook.com%25252Fl.php%25253Fu%25253Dhttps%2525253A%2525252F%2525252Fa.com%2525252F'));
        $this->assertSame('https://a.com', WebAddresses::unwrapRedirect('https://L.FACEBOOK.COM/l.php?u=https%3A%2F%2Fa.com'));
        $this->assertSame('https://a.com', WebAddresses::unwrapRedirect('https://l.facebook.com/url?u=https://a.com'));
        $this->assertSame('https://a.com', WebAddresses::unwrapRedirect('https://www.google.de/url?q=https://a.com'));
        $this->assertSame('https://b.com', WebAddresses::unwrapRedirect('https://google.com/url?url=https://b.com'));
        $this->assertSame('https://google.com/other?q=https://b.com', WebAddresses::unwrapRedirect('https://google.com/other?q=https://b.com'));
    }

    public function test_link_host_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('xyz.com', WebAddresses::linkHost('xyz.com/a'));
        $this->assertSame('', WebAddresses::linkHost('_x.example.com'));
        $this->assertSame('site.ax', WebAddresses::linkHost('https://site.ax/'));
        $this->assertSame('box.example.com', WebAddresses::linkHost('https://box.example.com.'));
        $this->assertSame('x.com', WebAddresses::linkHost('x.com'));
    }

    public function test_safe_href_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('https://xyz.com/a', WebAddresses::safeHref('xyz.com/a'));
        $this->assertSame(null, WebAddresses::safeHref('news:example.com'));
        $this->assertSame(null, WebAddresses::safeHref('a.b:c/x.com'));
        $this->assertSame(null, WebAddresses::safeHref('evil.com:pass@good.com'));
        $this->assertSame(null, WebAddresses::safeHref('web+foo://example.com'));
    }

    public function test_get_brand_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('Bandcamp', SocialPlatforms::getBrand('https://BAND.BANDCAMP.COM/x'));
        $this->assertSame('Substack', SocialPlatforms::getBrand('HTTPS://Band.Substack.com'));
    }

    public function test_get_handle_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('@BAND', SocialPlatforms::getHandle('https://BAND.BANDCAMP.COM/x'));
        $this->assertSame('@band', SocialPlatforms::getHandle('https://band.bandcamp.com/x'));
    }
}
