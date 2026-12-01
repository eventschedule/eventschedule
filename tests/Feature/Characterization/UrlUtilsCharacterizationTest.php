<?php

namespace Tests\Feature\Characterization;

use App\Utils\UrlUtils;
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

        $this->assertSame(hash_hmac('sha256', $email, config('app.key')), UrlUtils::signEmail($email));
        $this->assertTrue(UrlUtils::verifyEmailSignature($encoded, $sig));
        $this->assertFalse(UrlUtils::verifyEmailSignature($encoded, $sig.'0'));
        $this->assertFalse(UrlUtils::verifyEmailSignature($email, $sig));
        $this->assertSame(route('user.unsubscribe', ['email' => $encoded, 'sig' => $sig]), UrlUtils::userUnsubscribeUrl($email));
        $this->assertSame(route('user.unsubscribe', ['email' => $encoded, 'sig' => $sig, 'lang' => 'he']), UrlUtils::userUnsubscribeUrl($email, 'he'));
        $this->assertSame(route('user.unsubscribe', ['email' => $encoded, 'sig' => $sig]), UrlUtils::userUnsubscribeUrl($email, ''));
        $this->assertSame(route('role.unsubscribe.one_click', ['email' => $encoded, 'sig' => $sig]), UrlUtils::roleUnsubscribeOneClickUrl($email));
    }

    public function test_reserved_path_slugs_are_the_first_segments_routes_own_in_a_schedules_space(): void
    {
        $slugs = UrlUtils::reservedPathSlugs();

        foreach (['edit', 'followers'] as $slug) {
            $this->assertContains($slug, $slugs);
        }

        foreach (['', 'login', 'pricing', '{slug}'] as $slug) {
            $this->assertNotContains($slug, $slugs);
        }

        $this->assertSame($slugs, array_values(array_unique($slugs)));
        $this->assertSame($slugs, array_map('strtolower', $slugs));
        $this->assertSame($slugs, UrlUtils::reservedPathSlugs());
    }

    public function test_social_icons_fall_back_to_the_website_icon(): void
    {
        $this->assertNotSame('', UrlUtils::getSocialSvgPath('website'));
        $this->assertSame(UrlUtils::getSocialSvgPath('website'), UrlUtils::getSocialSvgPath('nothing-like-it'));
        $this->assertNotSame(UrlUtils::getSocialSvgPath('website'), UrlUtils::getSocialSvgPath('facebook'));
        $this->assertNotSame(UrlUtils::getSocialSvgPath('instagram'), UrlUtils::getSocialSvgPath('facebook'));
    }

    public function test_the_back_url_drops_the_edit_add_and_update_steps_of_the_previous_address(): void
    {
        $this->app['url']->setSessionResolver(fn () => $this->app['session']->driver());

        $this->app['session']->setPreviousUrl('https://eventschedule.test/acme/edit');
        $this->assertSame('https://eventschedule.test/acme', UrlUtils::getBackUrl());

        $this->app['session']->setPreviousUrl('https://eventschedule.test/acme/schedule/add/update');
        $this->assertSame('https://eventschedule.test/acme/schedule', UrlUtils::getBackUrl());

        $this->app['session']->setPreviousUrl('https://eventschedule.test/acme/schedule');
        $this->assertSame('https://eventschedule.test/acme/schedule', UrlUtils::getBackUrl());
    }

    public function test_the_platform_tables_are_as_they_are_today(): void
    {
        $tables = [];

        foreach (['SUBDOMAIN_PLATFORMS', 'PLATFORM_DOMAINS', 'PLATFORM_SVG_PATHS', 'PLATFORM_BRAND_NAMES', 'ASKED_PLATFORM_PAGES', 'ACCOUNT_HOST_PREFIXES', 'FACEBOOK_HOST_PREFIXES', 'FACEBOOK_SHARE_KINDS', 'ACCOUNT_TABS', 'LINKEDIN_PAGE_KINDS', 'REDIRECT_SHIM_PARAMS', 'TRACKING_PARAMS'] as $name) {
            $tables[$name] = md5(serialize((new \ReflectionClassConstant(UrlUtils::class, $name))->getValue()));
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
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://www.facebook.com/band'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('facebook.com/band'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://m.facebook.com/band'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://l.facebook.com/l.php?u=x'));
        $this->assertSame('instagram', UrlUtils::detectPlatform('https://instagram.com/band/'));
        $this->assertSame('instagram', UrlUtils::detectPlatform('https://www.instagram.com/band/reels/'));
        $this->assertSame('instagram', UrlUtils::detectPlatform('https://www.instagram.com/p/abc/'));
        $this->assertSame('instagram', UrlUtils::detectPlatform('https://instagram.com'));
        $this->assertSame('twitter', UrlUtils::detectPlatform('https://x.com/band'));
        $this->assertSame('twitter', UrlUtils::detectPlatform('https://twitter.com/band/status/1'));
        $this->assertSame('linkedin', UrlUtils::detectPlatform('https://www.linkedin.com/company/acme'));
        $this->assertSame('linkedin', UrlUtils::detectPlatform('https://uk.linkedin.com/in/jane'));
        $this->assertSame('linkedin', UrlUtils::detectPlatform('https://www.linkedin.com/company/'));
        $this->assertSame('linkedin', UrlUtils::detectPlatform('https://www.linkedin.com/company/in/jane'));
        $this->assertSame('linkedin', UrlUtils::detectPlatform('https://www.linkedin.com/company/acme/about/'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://www.facebook.com/profile.php?id=123&ref=x'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://www.facebook.com/profile.php'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/share/abc123'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/share/p/abc'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/p/Name-100063712345678'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/pages'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://web.facebook.com/band'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://developers.facebook.com/band'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/permalink.php?story_fbid=1'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/band/events'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/band/posts/1'));
        $this->assertSame('youtube', UrlUtils::detectPlatform('https://youtube.com/@band'));
        $this->assertSame('spotify', UrlUtils::detectPlatform('https://open.spotify.com/artist/1'));
        $this->assertSame('bandcamp', UrlUtils::detectPlatform('https://band.bandcamp.com'));
        $this->assertSame('whatsapp', UrlUtils::detectPlatform('https://chat.whatsapp.com/abc'));
        $this->assertSame('website', UrlUtils::detectPlatform('https://www.example.com/about'));
        $this->assertSame('website', UrlUtils::detectPlatform('example.org'));
        $this->assertSame('website', UrlUtils::detectPlatform(''));
        $this->assertSame('website', UrlUtils::detectPlatform('   '));
        $this->assertSame('twitter', UrlUtils::detectPlatform('https://x.com/@band'));
        $this->assertSame('twitter', UrlUtils::detectPlatform('https://x.com/band/media'));
        $this->assertSame('instagram', UrlUtils::detectPlatform('instagram.com/band?igsh=xyz'));
        $this->assertSame('instagram', UrlUtils::detectPlatform('https://www.instagram.com/band/?igsh=1#frag'));
        $this->assertSame('calendar', UrlUtils::detectPlatform('https://calendar.google.com/calendar/u/0?cid=1'));
        $this->assertSame('soundcloud', UrlUtils::detectPlatform('https://soundcloud.com/band'));
        $this->assertSame('tiktok', UrlUtils::detectPlatform('https://www.tiktok.com/@band'));
        $this->assertSame('website', UrlUtils::detectPlatform('https://linktr.ee/band'));
        $this->assertSame('website', UrlUtils::detectPlatform('https://evilfacebook.com/band'));
        $this->assertSame('website', UrlUtils::detectPlatform('https://facebook.com.evil.com/band'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('HTTPS://WWW.FACEBOOK.COM/Band'));
        $this->assertSame('twitter', UrlUtils::detectPlatform('https://mobile.twitter.com/band'));
        $this->assertSame('linkedin', UrlUtils::detectPlatform('https://www.linkedin.com/school/mit'));
        $this->assertSame('facebook', UrlUtils::detectPlatform('https://facebook.com/people/Jane/1'));
    }

    public function test_asked_account_platform_answers_as_it_does_today(): void
    {
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://www.facebook.com/band'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('facebook.com/band'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://m.facebook.com/band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://l.facebook.com/l.php?u=x'));
        $this->assertSame('instagram', UrlUtils::askedAccountPlatform('https://instagram.com/band/'));
        $this->assertSame('instagram', UrlUtils::askedAccountPlatform('https://www.instagram.com/band/reels/'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.instagram.com/p/abc/'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://instagram.com'));
        $this->assertSame('twitter', UrlUtils::askedAccountPlatform('https://x.com/band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://twitter.com/band/status/1'));
        $this->assertSame('linkedin', UrlUtils::askedAccountPlatform('https://www.linkedin.com/company/acme'));
        $this->assertSame('linkedin', UrlUtils::askedAccountPlatform('https://uk.linkedin.com/in/jane'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.linkedin.com/company/'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.linkedin.com/company/in/jane'));
        $this->assertSame('linkedin', UrlUtils::askedAccountPlatform('https://www.linkedin.com/company/acme/about/'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://www.facebook.com/profile.php?id=123&ref=x'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.facebook.com/profile.php'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://facebook.com/share/abc123'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://facebook.com/share/p/abc'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://facebook.com/p/Name-100063712345678'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://facebook.com/pages'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://web.facebook.com/band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://developers.facebook.com/band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://facebook.com/permalink.php?story_fbid=1'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://facebook.com/band/events'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://facebook.com/band/posts/1'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://youtube.com/@band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://open.spotify.com/artist/1'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://band.bandcamp.com'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://chat.whatsapp.com/abc'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.example.com/about'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('example.org'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform(''));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('   '));
        $this->assertSame('twitter', UrlUtils::askedAccountPlatform('https://x.com/@band'));
        $this->assertSame('twitter', UrlUtils::askedAccountPlatform('https://x.com/band/media'));
        $this->assertSame('instagram', UrlUtils::askedAccountPlatform('instagram.com/band?igsh=xyz'));
        $this->assertSame('instagram', UrlUtils::askedAccountPlatform('https://www.instagram.com/band/?igsh=1#frag'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://calendar.google.com/calendar/u/0?cid=1'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://soundcloud.com/band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.tiktok.com/@band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://linktr.ee/band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://evilfacebook.com/band'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://facebook.com.evil.com/band'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('HTTPS://WWW.FACEBOOK.COM/Band'));
        $this->assertSame('twitter', UrlUtils::askedAccountPlatform('https://mobile.twitter.com/band'));
        $this->assertSame('linkedin', UrlUtils::askedAccountPlatform('https://www.linkedin.com/school/mit'));
        $this->assertSame('facebook', UrlUtils::askedAccountPlatform('https://facebook.com/people/Jane/1'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform(null));
    }

    public function test_tidy_asked_link_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.facebook.com/band', UrlUtils::tidyAskedLink('https://www.facebook.com/band'));
        $this->assertSame('facebook.com/band', UrlUtils::tidyAskedLink('facebook.com/band'));
        $this->assertSame('https://m.facebook.com/band', UrlUtils::tidyAskedLink('https://m.facebook.com/band'));
        $this->assertSame('https://l.facebook.com/l.php?u=x', UrlUtils::tidyAskedLink('https://l.facebook.com/l.php?u=x'));
        $this->assertSame('https://instagram.com/band', UrlUtils::tidyAskedLink('https://instagram.com/band/'));
        $this->assertSame('https://www.instagram.com/band', UrlUtils::tidyAskedLink('https://www.instagram.com/band/reels/'));
        $this->assertSame('https://www.instagram.com/p/abc/', UrlUtils::tidyAskedLink('https://www.instagram.com/p/abc/'));
        $this->assertSame('https://instagram.com', UrlUtils::tidyAskedLink('https://instagram.com'));
        $this->assertSame('https://x.com/band', UrlUtils::tidyAskedLink('https://x.com/band'));
        $this->assertSame('https://twitter.com/band/status/1', UrlUtils::tidyAskedLink('https://twitter.com/band/status/1'));
        $this->assertSame('https://www.linkedin.com/company/acme', UrlUtils::tidyAskedLink('https://www.linkedin.com/company/acme'));
        $this->assertSame('https://uk.linkedin.com/in/jane', UrlUtils::tidyAskedLink('https://uk.linkedin.com/in/jane'));
        $this->assertSame('https://www.linkedin.com/company/', UrlUtils::tidyAskedLink('https://www.linkedin.com/company/'));
        $this->assertSame('https://www.linkedin.com/company/in/jane', UrlUtils::tidyAskedLink('https://www.linkedin.com/company/in/jane'));
        $this->assertSame('https://www.linkedin.com/company/acme', UrlUtils::tidyAskedLink('https://www.linkedin.com/company/acme/about/'));
        $this->assertSame('https://www.facebook.com/profile.php?id=123', UrlUtils::tidyAskedLink('https://www.facebook.com/profile.php?id=123&ref=x'));
        $this->assertSame('https://www.facebook.com/profile.php', UrlUtils::tidyAskedLink('https://www.facebook.com/profile.php'));
        $this->assertSame('https://facebook.com/share/abc123', UrlUtils::tidyAskedLink('https://facebook.com/share/abc123'));
        $this->assertSame('https://facebook.com/share/p/abc', UrlUtils::tidyAskedLink('https://facebook.com/share/p/abc'));
        $this->assertSame('https://facebook.com/p/Name-100063712345678', UrlUtils::tidyAskedLink('https://facebook.com/p/Name-100063712345678'));
        $this->assertSame('https://facebook.com/pages', UrlUtils::tidyAskedLink('https://facebook.com/pages'));
        $this->assertSame('https://web.facebook.com/band', UrlUtils::tidyAskedLink('https://web.facebook.com/band'));
        $this->assertSame('https://developers.facebook.com/band', UrlUtils::tidyAskedLink('https://developers.facebook.com/band'));
        $this->assertSame('https://facebook.com/permalink.php?story_fbid=1', UrlUtils::tidyAskedLink('https://facebook.com/permalink.php?story_fbid=1'));
        $this->assertSame('https://facebook.com/band', UrlUtils::tidyAskedLink('https://facebook.com/band/events'));
        $this->assertSame('https://facebook.com/band/posts/1', UrlUtils::tidyAskedLink('https://facebook.com/band/posts/1'));
        $this->assertSame('https://youtube.com/@band', UrlUtils::tidyAskedLink('https://youtube.com/@band'));
        $this->assertSame('https://open.spotify.com/artist/1', UrlUtils::tidyAskedLink('https://open.spotify.com/artist/1'));
        $this->assertSame('https://band.bandcamp.com', UrlUtils::tidyAskedLink('https://band.bandcamp.com'));
        $this->assertSame('https://chat.whatsapp.com/abc', UrlUtils::tidyAskedLink('https://chat.whatsapp.com/abc'));
        $this->assertSame('https://www.example.com/about', UrlUtils::tidyAskedLink('https://www.example.com/about'));
        $this->assertSame('example.org', UrlUtils::tidyAskedLink('example.org'));
        $this->assertSame('', UrlUtils::tidyAskedLink(''));
        $this->assertSame('', UrlUtils::tidyAskedLink('   '));
        $this->assertSame('https://x.com/@band', UrlUtils::tidyAskedLink('https://x.com/@band'));
        $this->assertSame('https://x.com/band', UrlUtils::tidyAskedLink('https://x.com/band/media'));
        $this->assertSame('instagram.com/band?igsh=xyz', UrlUtils::tidyAskedLink('instagram.com/band?igsh=xyz'));
        $this->assertSame('https://www.instagram.com/band', UrlUtils::tidyAskedLink('https://www.instagram.com/band/?igsh=1#frag'));
        $this->assertSame('https://calendar.google.com/calendar/u/0?cid=1', UrlUtils::tidyAskedLink('https://calendar.google.com/calendar/u/0?cid=1'));
        $this->assertSame('https://soundcloud.com/band', UrlUtils::tidyAskedLink('https://soundcloud.com/band'));
        $this->assertSame('https://www.tiktok.com/@band', UrlUtils::tidyAskedLink('https://www.tiktok.com/@band'));
        $this->assertSame('https://linktr.ee/band', UrlUtils::tidyAskedLink('https://linktr.ee/band'));
        $this->assertSame('https://evilfacebook.com/band', UrlUtils::tidyAskedLink('https://evilfacebook.com/band'));
        $this->assertSame('https://facebook.com.evil.com/band', UrlUtils::tidyAskedLink('https://facebook.com.evil.com/band'));
        $this->assertSame('HTTPS://WWW.FACEBOOK.COM/Band', UrlUtils::tidyAskedLink('HTTPS://WWW.FACEBOOK.COM/Band'));
        $this->assertSame('https://mobile.twitter.com/band', UrlUtils::tidyAskedLink('https://mobile.twitter.com/band'));
        $this->assertSame('https://www.linkedin.com/school/mit', UrlUtils::tidyAskedLink('https://www.linkedin.com/school/mit'));
        $this->assertSame('https://facebook.com/people/Jane/1', UrlUtils::tidyAskedLink('https://facebook.com/people/Jane/1'));
    }

    public function test_get_unique_platforms_answers_as_it_does_today(): void
    {
        $this->assertSame([0 => 'facebook', 1 => 'instagram', 2 => 'youtube', 3 => 'whatsapp', 4 => 'pinterest', 5 => 'skype', 6 => 'snapchat', 7 => 'spotify', 8 => 'soundcloud', 9 => 'twitter', 10 => 'vimeo', 11 => 'linkedin', 12 => 'tiktok', 13 => 'telegram', 14 => 'threads', 15 => 'discord', 16 => 'twitch', 17 => 'github', 18 => 'bandcamp', 19 => 'calendar', 20 => 'charidy'], UrlUtils::getUniquePlatforms());
    }

    public function test_link_slug_answers_as_it_does_today(): void
    {
        $this->assertSame('facebook', UrlUtils::linkSlug(['url' => 'https://facebook.com/x']));
        $this->assertSame('', UrlUtils::linkSlug((object) ['url' => 'https://example.com']));
        $this->assertSame('hello-world', UrlUtils::linkSlug(['url' => 'https://x.com/a', 'slug' => ' Hello World ']));
        $this->assertSame('', UrlUtils::linkSlug(['slug' => '']));
        $this->assertSame('', UrlUtils::linkSlug(['url' => 7]));
        $this->assertSame('slwm', UrlUtils::linkSlug(['url' => 'https://example.com', 'slug' => 'שלום']));
    }

    public function test_short_link_slugs_answers_as_it_does_today(): void
    {
        $this->assertSame([0 => 'facebook', 1 => 'promee', 2 => 'other', 3 => '', 4 => 'my-insta'], UrlUtils::shortLinkSlugs([0 => ['url' => 'https://facebook.com/band'], 1 => ['url' => 'https://promee.co.il/x'], 2 => ['url' => 'https://other.promee.co.il'], 3 => ['url' => ''], 4 => ['url' => 'https://insta.example.org', 'slug' => 'My Insta!']]));
        $this->assertSame([0 => 'facebook', 1 => 'facebook', 2 => ''], UrlUtils::shortLinkSlugs([0 => (object) ['url' => 'https://www.facebook.com/a'], 1 => (object) ['url' => 'https://facebook.com/b'], 2 => (object) ['url' => 'https://tickets.example.com']], [0 => 'tickets']));
        $this->assertSame([0 => 'facebook', 1 => 'facebook'], UrlUtils::shortLinkSlugs([0 => ['url' => 'https://foo.example.com', 'slug' => 'facebook'], 1 => ['url' => 'https://facebook.com/x']], []));
        $this->assertSame([0 => '', 1 => 'a-very-long-domain-name-that-g'], UrlUtils::shortLinkSlugs([0 => ['url' => 5], 1 => ['url' => 'https://a-very-long-domain-name-that-goes-on-and-on-forever.com']], [0 => 'Edit']));
        $this->assertSame([0 => 'whatsapp', 1 => 'chat'], UrlUtils::shortLinkSlugs(new \ArrayIterator([['url' => 'https://chat.whatsapp.com/x'], ['url' => 'https://chat.example.com']]), []));
    }

    public function test_normalize_link_slug_answers_as_it_does_today(): void
    {
        $this->assertSame('', UrlUtils::normalizeLinkSlug(null));
        $this->assertSame('', UrlUtils::normalizeLinkSlug(''));
        $this->assertSame('hello-world', UrlUtils::normalizeLinkSlug('  Hello World  '));
        $this->assertSame('slwm-wlm', UrlUtils::normalizeLinkSlug('שלום עולם'));
        $this->assertSame('ab-ab-ab-ab-ab-ab-ab-ab-ab-ab', UrlUtils::normalizeLinkSlug('ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-ab-'));
        $this->assertSame('abcdefghijklmnopqrstuvwxyzabc', UrlUtils::normalizeLinkSlug('abcdefghijklmnopqrstuvwxyzabc-def'));
        $this->assertSame('', UrlUtils::normalizeLinkSlug('---'));
        $this->assertSame('a-b-c', UrlUtils::normalizeLinkSlug('A_B c'));
    }

    public function test_suggest_link_slug_answers_as_it_does_today(): void
    {
        $this->assertSame('facebook', UrlUtils::suggestLinkSlug('https://facebook.com/x', []));
        $this->assertSame('facebook-2', UrlUtils::suggestLinkSlug('https://facebook.com/x', [0 => 'facebook']));
        $this->assertSame('facebook-3', UrlUtils::suggestLinkSlug('https://facebook.com/x', [0 => 'facebook', 1 => 'facebook-2']));
        $this->assertSame('promee', UrlUtils::suggestLinkSlug('https://promee.co.il', []));
        $this->assertSame('whatsapp', UrlUtils::suggestLinkSlug('https://chat.whatsapp.com/a', []));
        $this->assertSame('', UrlUtils::suggestLinkSlug('', []));
        $this->assertSame('', UrlUtils::suggestLinkSlug('https://promee.co.il', [0 => 'promee', 1 => 'promee-2', 2 => 'promee-3', 3 => 'promee-4', 4 => 'promee-5', 5 => 'promee-6', 6 => 'promee-7', 7 => 'promee-8', 8 => 'promee-9', 9 => 'promee-10', 10 => 'promee-11', 11 => 'promee-12', 12 => 'promee-13', 13 => 'promee-14', 14 => 'promee-15', 15 => 'promee-16', 16 => 'promee-17', 17 => 'promee-18', 18 => 'promee-19', 19 => 'promee-20', 20 => 'promee-21', 21 => 'promee-22', 22 => 'promee-23', 23 => 'promee-24', 24 => 'promee-25', 25 => 'promee-26', 26 => 'promee-27', 27 => 'promee-28', 28 => 'promee-29', 29 => 'promee-30', 30 => 'promee-31', 31 => 'promee-32', 32 => 'promee-33', 33 => 'promee-34', 34 => 'promee-35', 35 => 'promee-36', 36 => 'promee-37', 37 => 'promee-38', 38 => 'promee-39', 39 => 'promee-40', 40 => 'promee-41', 41 => 'promee-42', 42 => 'promee-43', 43 => 'promee-44', 44 => 'promee-45', 45 => 'promee-46', 46 => 'promee-47', 47 => 'promee-48', 48 => 'promee-49', 49 => 'promee-50', 50 => 'promee-51', 51 => 'promee-52', 52 => 'promee-53', 53 => 'promee-54', 54 => 'promee-55', 55 => 'promee-56', 56 => 'promee-57', 57 => 'promee-58', 58 => 'promee-59', 59 => 'promee-60', 60 => 'promee-61', 61 => 'promee-62', 62 => 'promee-63', 63 => 'promee-64', 64 => 'promee-65', 65 => 'promee-66', 66 => 'promee-67', 67 => 'promee-68', 68 => 'promee-69', 69 => 'promee-70', 70 => 'promee-71', 71 => 'promee-72', 72 => 'promee-73', 73 => 'promee-74', 74 => 'promee-75', 75 => 'promee-76', 76 => 'promee-77', 77 => 'promee-78', 78 => 'promee-79', 79 => 'promee-80', 80 => 'promee-81', 81 => 'promee-82', 82 => 'promee-83', 83 => 'promee-84', 84 => 'promee-85', 85 => 'promee-86', 86 => 'promee-87', 87 => 'promee-88', 88 => 'promee-89', 89 => 'promee-90', 90 => 'promee-91', 91 => 'promee-92', 92 => 'promee-93', 93 => 'promee-94', 94 => 'promee-95', 95 => 'promee-96', 96 => 'promee-97', 97 => 'promee-98', 98 => 'promee-99']));
    }

    public function test_get_platform_brand_name_answers_as_it_does_today(): void
    {
        $this->assertSame('X', UrlUtils::getPlatformBrandName('twitter'));
        $this->assertSame('SoundCloud', UrlUtils::getPlatformBrandName('soundcloud'));
        $this->assertSame('Website', UrlUtils::getPlatformBrandName('website'));
        $this->assertSame('Unknownthing', UrlUtils::getPlatformBrandName('unknownthing'));
        $this->assertSame('', UrlUtils::getPlatformBrandName(''));
    }

    public function test_shown_answers_as_it_does_today(): void
    {
        $this->assertSame('example.com/a', UrlUtils::shown('https://www.example.com/a/?fbclid=1'));
        $this->assertSame('example.com', UrlUtils::shown('http://example.com/#x'));
        $this->assertSame('example.com', UrlUtils::shown('www.example.com/'));
        $this->assertSame('example.com/a/b', UrlUtils::shown('https://example.com/a/b/'));
        $this->assertSame('', UrlUtils::shown(''));
        $this->assertSame('x.com', UrlUtils::shown('https://x.com/?a b'));
    }

    public function test_clean_answers_as_it_does_today(): void
    {
        $this->assertSame('example.com', UrlUtils::clean('https://www.example.com/'));
        $this->assertSame('example.com/a', UrlUtils::clean('http://example.com/a/'));
        $this->assertSame('x.com', UrlUtils::clean('www.x.com'));
        $this->assertSame('ftp://www.x.com', UrlUtils::clean('ftp://www.x.com/'));
        $this->assertSame('www.x.com', UrlUtils::clean('https://www.www.x.com//'));
        $this->assertSame('example.com?q=1', UrlUtils::clean('example.com?q=1/'));
    }

    public function test_unwrap_redirect_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', UrlUtils::unwrapRedirect('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', UrlUtils::unwrapRedirect('http://example.com/path/?a=1#x'));
        $this->assertSame('example.com', UrlUtils::unwrapRedirect('example.com'));
        $this->assertSame('www.example.com/tickets', UrlUtils::unwrapRedirect('www.example.com/tickets'));
        $this->assertSame('javascript:alert(1)', UrlUtils::unwrapRedirect('javascript:alert(1)'));
        $this->assertSame('JAVASCRIPT:alert(1)', UrlUtils::unwrapRedirect('JAVASCRIPT:alert(1)'));
        $this->assertSame('java	script:alert(1)', UrlUtils::unwrapRedirect('java	script:alert(1)'));
        $this->assertSame('https://example.com', UrlUtils::unwrapRedirect(' https://example.com '));
        $this->assertSame('mailto:a@b.com', UrlUtils::unwrapRedirect('mailto:a@b.com'));
        $this->assertSame('tel:+1 555', UrlUtils::unwrapRedirect('tel:+1 555'));
        $this->assertSame('mailto:', UrlUtils::unwrapRedirect('mailto:'));
        $this->assertSame('data:text/html,x', UrlUtils::unwrapRedirect('data:text/html,x'));
        $this->assertSame('Zoom 884 1234', UrlUtils::unwrapRedirect('Zoom 884 1234'));
        $this->assertSame('info@venue.com', UrlUtils::unwrapRedirect('info@venue.com'));
        $this->assertSame('https://münchen.de/x', UrlUtils::unwrapRedirect('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', UrlUtils::unwrapRedirect('https://127.0.0.1/'));
        $this->assertSame('localhost:8000', UrlUtils::unwrapRedirect('localhost:8000'));
        $this->assertSame('https://localhost/', UrlUtils::unwrapRedirect('https://localhost/'));
        $this->assertSame('pw.998877', UrlUtils::unwrapRedirect('pw.998877'));
        $this->assertSame('//example.com/x', UrlUtils::unwrapRedirect('//example.com/x'));
        $this->assertSame('example.com:8080/room', UrlUtils::unwrapRedirect('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', UrlUtils::unwrapRedirect('https://EXAMPLE.com./'));
        $this->assertSame(null, UrlUtils::unwrapRedirect(''));
        $this->assertSame(null, UrlUtils::unwrapRedirect(null));
        $this->assertSame('https://', UrlUtils::unwrapRedirect('https://'));
        $this->assertSame('ftp://example.com/', UrlUtils::unwrapRedirect('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', UrlUtils::unwrapRedirect('https://xn--mnchen-3ya.de/'));
        $this->assertSame("https://example.com/\nx", UrlUtils::unwrapRedirect("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', UrlUtils::unwrapRedirect('https://user@example.com/'));
        $this->assertSame('user@example.com/x', UrlUtils::unwrapRedirect('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?utm_source=x&b=2', UrlUtils::unwrapRedirect('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://example.com/?a=1', UrlUtils::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://example.com/x', UrlUtils::unwrapRedirect('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', UrlUtils::unwrapRedirect('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', UrlUtils::unwrapRedirect('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag', UrlUtils::unwrapRedirect('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/?fbclid=1', UrlUtils::unwrapRedirect('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1#top', UrlUtils::unwrapRedirect('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?UTM_Medium=x&keep=1', UrlUtils::unwrapRedirect('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/?&&gclid=1&&', UrlUtils::unwrapRedirect('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', UrlUtils::unwrapRedirect('https://example.com/#?fbclid=1'));
        $this->assertSame('example.com/?fbclid=1', UrlUtils::unwrapRedirect('example.com/?fbclid=1'));
        $this->assertSame('https://example.com', UrlUtils::unwrapRedirect('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://a.com', UrlUtils::unwrapRedirect('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_normalize_website_url_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', UrlUtils::normalizeWebsiteUrl('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', UrlUtils::normalizeWebsiteUrl('http://example.com/path/?a=1#x'));
        $this->assertSame('example.com', UrlUtils::normalizeWebsiteUrl('example.com'));
        $this->assertSame('www.example.com/tickets', UrlUtils::normalizeWebsiteUrl('www.example.com/tickets'));
        $this->assertSame('javascript:alert(1)', UrlUtils::normalizeWebsiteUrl('javascript:alert(1)'));
        $this->assertSame('JAVASCRIPT:alert(1)', UrlUtils::normalizeWebsiteUrl('JAVASCRIPT:alert(1)'));
        $this->assertSame('java	script:alert(1)', UrlUtils::normalizeWebsiteUrl('java	script:alert(1)'));
        $this->assertSame('https://example.com', UrlUtils::normalizeWebsiteUrl(' https://example.com '));
        $this->assertSame('mailto:a@b.com', UrlUtils::normalizeWebsiteUrl('mailto:a@b.com'));
        $this->assertSame('tel:+1 555', UrlUtils::normalizeWebsiteUrl('tel:+1 555'));
        $this->assertSame('mailto:', UrlUtils::normalizeWebsiteUrl('mailto:'));
        $this->assertSame('data:text/html,x', UrlUtils::normalizeWebsiteUrl('data:text/html,x'));
        $this->assertSame('Zoom 884 1234', UrlUtils::normalizeWebsiteUrl('Zoom 884 1234'));
        $this->assertSame('info@venue.com', UrlUtils::normalizeWebsiteUrl('info@venue.com'));
        $this->assertSame('https://münchen.de/x', UrlUtils::normalizeWebsiteUrl('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', UrlUtils::normalizeWebsiteUrl('https://127.0.0.1/'));
        $this->assertSame('localhost:8000', UrlUtils::normalizeWebsiteUrl('localhost:8000'));
        $this->assertSame('https://localhost/', UrlUtils::normalizeWebsiteUrl('https://localhost/'));
        $this->assertSame('pw.998877', UrlUtils::normalizeWebsiteUrl('pw.998877'));
        $this->assertSame('//example.com/x', UrlUtils::normalizeWebsiteUrl('//example.com/x'));
        $this->assertSame('example.com:8080/room', UrlUtils::normalizeWebsiteUrl('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', UrlUtils::normalizeWebsiteUrl('https://EXAMPLE.com./'));
        $this->assertSame(null, UrlUtils::normalizeWebsiteUrl(''));
        $this->assertSame(null, UrlUtils::normalizeWebsiteUrl(null));
        $this->assertSame('https://', UrlUtils::normalizeWebsiteUrl('https://'));
        $this->assertSame('ftp://example.com/', UrlUtils::normalizeWebsiteUrl('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', UrlUtils::normalizeWebsiteUrl('https://xn--mnchen-3ya.de/'));
        $this->assertSame("https://example.com/\nx", UrlUtils::normalizeWebsiteUrl("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', UrlUtils::normalizeWebsiteUrl('https://user@example.com/'));
        $this->assertSame('user@example.com/x', UrlUtils::normalizeWebsiteUrl('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?b=2', UrlUtils::normalizeWebsiteUrl('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://example.com/?a=1', UrlUtils::normalizeWebsiteUrl('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://example.com/x', UrlUtils::normalizeWebsiteUrl('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', UrlUtils::normalizeWebsiteUrl('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', UrlUtils::normalizeWebsiteUrl('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?a.b=2&a=1&a=2&x[]=1#frag', UrlUtils::normalizeWebsiteUrl('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/', UrlUtils::normalizeWebsiteUrl('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/#top', UrlUtils::normalizeWebsiteUrl('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?keep=1', UrlUtils::normalizeWebsiteUrl('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/', UrlUtils::normalizeWebsiteUrl('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', UrlUtils::normalizeWebsiteUrl('https://example.com/#?fbclid=1'));
        $this->assertSame('example.com/?fbclid=1', UrlUtils::normalizeWebsiteUrl('example.com/?fbclid=1'));
        $this->assertSame('https://example.com', UrlUtils::normalizeWebsiteUrl('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://a.com', UrlUtils::normalizeWebsiteUrl('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_safe_href_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', UrlUtils::safeHref('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', UrlUtils::safeHref('http://example.com/path/?a=1#x'));
        $this->assertSame('https://example.com', UrlUtils::safeHref('example.com'));
        $this->assertSame('https://www.example.com/tickets', UrlUtils::safeHref('www.example.com/tickets'));
        $this->assertSame(null, UrlUtils::safeHref('javascript:alert(1)'));
        $this->assertSame(null, UrlUtils::safeHref('JAVASCRIPT:alert(1)'));
        $this->assertSame(null, UrlUtils::safeHref('java	script:alert(1)'));
        $this->assertSame('https://example.com', UrlUtils::safeHref(' https://example.com '));
        $this->assertSame(null, UrlUtils::safeHref('mailto:a@b.com'));
        $this->assertSame(null, UrlUtils::safeHref('tel:+1 555'));
        $this->assertSame(null, UrlUtils::safeHref('mailto:'));
        $this->assertSame(null, UrlUtils::safeHref('data:text/html,x'));
        $this->assertSame(null, UrlUtils::safeHref('Zoom 884 1234'));
        $this->assertSame(null, UrlUtils::safeHref('info@venue.com'));
        $this->assertSame('https://münchen.de/x', UrlUtils::safeHref('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', UrlUtils::safeHref('https://127.0.0.1/'));
        $this->assertSame(null, UrlUtils::safeHref('localhost:8000'));
        $this->assertSame('https://localhost/', UrlUtils::safeHref('https://localhost/'));
        $this->assertSame(null, UrlUtils::safeHref('pw.998877'));
        $this->assertSame('https://example.com/x', UrlUtils::safeHref('//example.com/x'));
        $this->assertSame('https://example.com:8080/room', UrlUtils::safeHref('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', UrlUtils::safeHref('https://EXAMPLE.com./'));
        $this->assertSame(null, UrlUtils::safeHref(''));
        $this->assertSame(null, UrlUtils::safeHref(null));
        $this->assertSame(null, UrlUtils::safeHref(42));
        $this->assertSame(null, UrlUtils::safeHref('https://'));
        $this->assertSame(null, UrlUtils::safeHref('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', UrlUtils::safeHref('https://xn--mnchen-3ya.de/'));
        $this->assertSame(null, UrlUtils::safeHref("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', UrlUtils::safeHref('https://user@example.com/'));
        $this->assertSame(null, UrlUtils::safeHref('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?utm_source=x&b=2', UrlUtils::safeHref('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT', UrlUtils::safeHref('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://www.google.com/url?q=https://example.com/x&sa=D', UrlUtils::safeHref('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', UrlUtils::safeHref('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', UrlUtils::safeHref('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag', UrlUtils::safeHref('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/?fbclid=1', UrlUtils::safeHref('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1#top', UrlUtils::safeHref('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?UTM_Medium=x&keep=1', UrlUtils::safeHref('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/?&&gclid=1&&', UrlUtils::safeHref('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', UrlUtils::safeHref('https://example.com/#?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1', UrlUtils::safeHref('example.com/?fbclid=1'));
        $this->assertSame('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com', UrlUtils::safeHref('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://www.google.co.uk/url?url=https://a.com', UrlUtils::safeHref('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_safe_action_href_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.example.com/', UrlUtils::safeActionHref('https://www.example.com/'));
        $this->assertSame('http://example.com/path/?a=1#x', UrlUtils::safeActionHref('http://example.com/path/?a=1#x'));
        $this->assertSame('https://example.com', UrlUtils::safeActionHref('example.com'));
        $this->assertSame('https://www.example.com/tickets', UrlUtils::safeActionHref('www.example.com/tickets'));
        $this->assertSame(null, UrlUtils::safeActionHref('javascript:alert(1)'));
        $this->assertSame(null, UrlUtils::safeActionHref('JAVASCRIPT:alert(1)'));
        $this->assertSame(null, UrlUtils::safeActionHref('java	script:alert(1)'));
        $this->assertSame('https://example.com', UrlUtils::safeActionHref(' https://example.com '));
        $this->assertSame('mailto:a@b.com', UrlUtils::safeActionHref('mailto:a@b.com'));
        $this->assertSame('tel:+1 555', UrlUtils::safeActionHref('tel:+1 555'));
        $this->assertSame(null, UrlUtils::safeActionHref('mailto:'));
        $this->assertSame(null, UrlUtils::safeActionHref('data:text/html,x'));
        $this->assertSame(null, UrlUtils::safeActionHref('Zoom 884 1234'));
        $this->assertSame(null, UrlUtils::safeActionHref('info@venue.com'));
        $this->assertSame('https://münchen.de/x', UrlUtils::safeActionHref('https://münchen.de/x'));
        $this->assertSame('https://127.0.0.1/', UrlUtils::safeActionHref('https://127.0.0.1/'));
        $this->assertSame(null, UrlUtils::safeActionHref('localhost:8000'));
        $this->assertSame('https://localhost/', UrlUtils::safeActionHref('https://localhost/'));
        $this->assertSame(null, UrlUtils::safeActionHref('pw.998877'));
        $this->assertSame('https://example.com/x', UrlUtils::safeActionHref('//example.com/x'));
        $this->assertSame('https://example.com:8080/room', UrlUtils::safeActionHref('example.com:8080/room'));
        $this->assertSame('https://EXAMPLE.com./', UrlUtils::safeActionHref('https://EXAMPLE.com./'));
        $this->assertSame(null, UrlUtils::safeActionHref(''));
        $this->assertSame(null, UrlUtils::safeActionHref(null));
        $this->assertSame(null, UrlUtils::safeActionHref(42));
        $this->assertSame(null, UrlUtils::safeActionHref('https://'));
        $this->assertSame(null, UrlUtils::safeActionHref('ftp://example.com/'));
        $this->assertSame('https://xn--mnchen-3ya.de/', UrlUtils::safeActionHref('https://xn--mnchen-3ya.de/'));
        $this->assertSame(null, UrlUtils::safeActionHref("https://example.com/\nx"));
        $this->assertSame('https://user@example.com/', UrlUtils::safeActionHref('https://user@example.com/'));
        $this->assertSame(null, UrlUtils::safeActionHref('user@example.com/x'));
        $this->assertSame('https://example.co.uk/a?utm_source=x&b=2', UrlUtils::safeActionHref('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT', UrlUtils::safeActionHref('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('https://www.google.com/url?q=https://example.com/x&sa=D', UrlUtils::safeActionHref('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('https://google.com/search?q=https://example.com', UrlUtils::safeActionHref('https://google.com/search?q=https://example.com'));
        $this->assertSame('https://l.facebook.com/l.php?u=javascript%3Aalert(1)', UrlUtils::safeActionHref('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag', UrlUtils::safeActionHref('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('https://example.com/?fbclid=1', UrlUtils::safeActionHref('https://example.com/?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1#top', UrlUtils::safeActionHref('https://example.com/?fbclid=1#top'));
        $this->assertSame('https://example.com/?UTM_Medium=x&keep=1', UrlUtils::safeActionHref('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('https://example.com/?&&gclid=1&&', UrlUtils::safeActionHref('https://example.com/?&&gclid=1&&'));
        $this->assertSame('https://example.com/#?fbclid=1', UrlUtils::safeActionHref('https://example.com/#?fbclid=1'));
        $this->assertSame('https://example.com/?fbclid=1', UrlUtils::safeActionHref('example.com/?fbclid=1'));
        $this->assertSame('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com', UrlUtils::safeActionHref('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('https://www.google.co.uk/url?url=https://a.com', UrlUtils::safeActionHref('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_link_host_answers_as_it_does_today(): void
    {
        $this->assertSame('www.example.com', UrlUtils::linkHost('https://www.example.com/'));
        $this->assertSame('example.com', UrlUtils::linkHost('http://example.com/path/?a=1#x'));
        $this->assertSame('example.com', UrlUtils::linkHost('example.com'));
        $this->assertSame('www.example.com', UrlUtils::linkHost('www.example.com/tickets'));
        $this->assertSame('', UrlUtils::linkHost('javascript:alert(1)'));
        $this->assertSame('', UrlUtils::linkHost('JAVASCRIPT:alert(1)'));
        $this->assertSame('', UrlUtils::linkHost('java	script:alert(1)'));
        $this->assertSame('example.com', UrlUtils::linkHost(' https://example.com '));
        $this->assertSame('', UrlUtils::linkHost('mailto:a@b.com'));
        $this->assertSame('', UrlUtils::linkHost('tel:+1 555'));
        $this->assertSame('', UrlUtils::linkHost('mailto:'));
        $this->assertSame('', UrlUtils::linkHost('data:text/html,x'));
        $this->assertSame('', UrlUtils::linkHost('Zoom 884 1234'));
        $this->assertSame('', UrlUtils::linkHost('info@venue.com'));
        $this->assertSame('münchen.de', UrlUtils::linkHost('https://münchen.de/x'));
        $this->assertSame('', UrlUtils::linkHost('https://127.0.0.1/'));
        $this->assertSame('', UrlUtils::linkHost('localhost:8000'));
        $this->assertSame('', UrlUtils::linkHost('https://localhost/'));
        $this->assertSame('', UrlUtils::linkHost('pw.998877'));
        $this->assertSame('example.com', UrlUtils::linkHost('//example.com/x'));
        $this->assertSame('example.com', UrlUtils::linkHost('example.com:8080/room'));
        $this->assertSame('example.com', UrlUtils::linkHost('https://EXAMPLE.com./'));
        $this->assertSame('', UrlUtils::linkHost(''));
        $this->assertSame('', UrlUtils::linkHost(null));
        $this->assertSame('', UrlUtils::linkHost(42));
        $this->assertSame('', UrlUtils::linkHost('https://'));
        $this->assertSame('', UrlUtils::linkHost('ftp://example.com/'));
        $this->assertSame('xn--mnchen-3ya.de', UrlUtils::linkHost('https://xn--mnchen-3ya.de/'));
        $this->assertSame('', UrlUtils::linkHost("https://example.com/\nx"));
        $this->assertSame('example.com', UrlUtils::linkHost('https://user@example.com/'));
        $this->assertSame('', UrlUtils::linkHost('user@example.com/x'));
        $this->assertSame('example.co.uk', UrlUtils::linkHost('https://example.co.uk/a?utm_source=x&b=2'));
        $this->assertSame('l.facebook.com', UrlUtils::linkHost('https://l.facebook.com/l.php?u=https%3A%2F%2Fexample.com%2F%3Fa%3D1&h=AT'));
        $this->assertSame('www.google.com', UrlUtils::linkHost('https://www.google.com/url?q=https://example.com/x&sa=D'));
        $this->assertSame('google.com', UrlUtils::linkHost('https://google.com/search?q=https://example.com'));
        $this->assertSame('l.facebook.com', UrlUtils::linkHost('https://l.facebook.com/l.php?u=javascript%3Aalert(1)'));
        $this->assertSame('example.com', UrlUtils::linkHost('https://example.com/?utm_source=fb&fbclid=1&a.b=2&a=1&a=2&x[]=1#frag'));
        $this->assertSame('example.com', UrlUtils::linkHost('https://example.com/?fbclid=1'));
        $this->assertSame('example.com', UrlUtils::linkHost('https://example.com/?fbclid=1#top'));
        $this->assertSame('example.com', UrlUtils::linkHost('https://example.com/?UTM_Medium=x&keep=1'));
        $this->assertSame('example.com', UrlUtils::linkHost('https://example.com/?&&gclid=1&&'));
        $this->assertSame('example.com', UrlUtils::linkHost('https://example.com/#?fbclid=1'));
        $this->assertSame('example.com', UrlUtils::linkHost('example.com/?fbclid=1'));
        $this->assertSame('l.instagram.com', UrlUtils::linkHost('https://l.instagram.com/?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fexample.com'));
        $this->assertSame('www.google.co.uk', UrlUtils::linkHost('https://www.google.co.uk/url?url=https://a.com'));
    }

    public function test_get_brand_answers_as_it_does_today(): void
    {
        $this->assertSame('Facebook', UrlUtils::getBrand('https://www.facebook.com/band'));
        $this->assertSame('Bandcamp', UrlUtils::getBrand('https://band.bandcamp.com/album'));
        $this->assertSame('Linktr', UrlUtils::getBrand('https://linktr.ee/x'));
        $this->assertSame('Example', UrlUtils::getBrand('example.org'));
        $this->assertSame('Shop', UrlUtils::getBrand('https://shop.example.com'));
        $this->assertSame('Substack', UrlUtils::getBrand('https://band.substack.com'));
        $this->assertSame('Https://www', UrlUtils::getBrand('HTTPS://WWW.X.COM'));
    }

    public function test_get_handle_answers_as_it_does_today(): void
    {
        $this->assertSame('@band', UrlUtils::getHandle('https://www.facebook.com/band'));
        $this->assertSame('@band', UrlUtils::getHandle('https://band.bandcamp.com/album'));
        $this->assertSame('@band', UrlUtils::getHandle('https://x.com/@band/'));
        $this->assertSame('', UrlUtils::getHandle('https://example.com'));
        $this->assertSame('@b', UrlUtils::getHandle('https://example.com/a/b//'));
        $this->assertSame('', UrlUtils::getHandle('https://calendar.google.com/x'));
        $this->assertSame('@band', UrlUtils::getHandle('https://band.substack.com'));
    }

    public function test_get_you_tube_thumbnail_answers_as_it_does_today(): void
    {
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://www.youtube.com/watch?v=short'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://vimeo.com/123'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('not a url'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail(''));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://www.youtube.com/'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('https://eventschedule.test/yt-thumb/dQw4w9WgXcQ', UrlUtils::getYouTubeThumbnail('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://youtu.be/'));
        $this->assertSame(null, UrlUtils::getYouTubeThumbnail('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_extract_you_tube_video_id_answers_as_it_does_today(): void
    {
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://www.youtube.com/watch?v=short'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://vimeo.com/123'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('not a url'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId(''));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://www.youtube.com/'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('dQw4w9WgXcQ', UrlUtils::extractYouTubeVideoId('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://youtu.be/'));
        $this->assertSame(null, UrlUtils::extractYouTubeVideoId('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_get_you_tube_embed_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://www.youtube.com/watch?v=short'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://vimeo.com/123'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('not a url'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed(''));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://www.youtube.com/'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', UrlUtils::getYouTubeEmbed('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://youtu.be/'));
        $this->assertSame(false, UrlUtils::getYouTubeEmbed('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_get_canonical_you_tube_url_answers_as_it_does_today(): void
    {
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://youtu.be/dQw4w9WgXcQ?si=1'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/live/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/v/dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/embed/dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=short'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQextra'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://music.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://vimeo.com/123'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('not a url'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl(''));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://WWW.YOUTUBE.COM/watch?v=dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/watch/dQw4w9WgXcQ'));
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/watch?feature=x&v=dQw4w9WgXcQ'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://youtu.be/'));
        $this->assertSame(null, UrlUtils::getCanonicalYouTubeUrl('https://www.youtube.com/watch?v=dQw4w9WgXc!'));
    }

    public function test_convert_urls_to_links_answers_as_it_does_today(): void
    {
        $this->assertSame('See <a href="https://example.com/a?b=1" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://example.com/a?b=1</a> now', UrlUtils::convertUrlsToLinks('See https://example.com/a?b=1 now'));
        $this->assertSame('<p>Go to <a href="http://example.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">http://example.com</a></p>', UrlUtils::convertUrlsToLinks('<p>Go to http://example.com</p>'));
        $this->assertSame('<a href="https://x.com">https://x.com</a> and <a href="https://y.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://y.com</a>', UrlUtils::convertUrlsToLinks('<a href="https://x.com">https://x.com</a> and https://y.com'));
        $this->assertSame('<img alt="https://evil.com/&quot;onerror" src="x"> <a href="https://ok.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://ok.com</a>', UrlUtils::convertUrlsToLinks('<img alt="https://evil.com/&quot;onerror" src="x"> https://ok.com'));
        $this->assertSame('<a href="ftp://files.example.com/a.zip" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">ftp://files.example.com/a.zip</a>', UrlUtils::convertUrlsToLinks('ftp://files.example.com/a.zip'));
        $this->assertSame('href="https://quoted.com"', UrlUtils::convertUrlsToLinks('href="https://quoted.com"'));
        $this->assertSame('', UrlUtils::convertUrlsToLinks(''));
        $this->assertSame('', UrlUtils::convertUrlsToLinks(null));
        $this->assertSame('<p>One <a href="https://a.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://a.com</a><br>two <a href="https://b.com." target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://b.com.</a></p>', UrlUtils::convertUrlsToLinks('<p>One https://a.com<br>two https://b.com.</p>'));
        $this->assertSame('<A HREF="x">https://in.com</A> <a href="https://out.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://out.com</a>', UrlUtils::convertUrlsToLinks('<A HREF="x">https://in.com</A> https://out.com'));
        $this->assertSame('<a>unclosed https://c.com', UrlUtils::convertUrlsToLinks('<a>unclosed https://c.com'));
        $this->assertSame('<a href="https://a.com/&quot;x&quot;" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://a.com/&quot;x&quot;</a><b>', UrlUtils::convertUrlsToLinks('https://a.com/"x"<b>'));
        $this->assertSame('Text with <a href="https://example.com/" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://example.com/</a><script>', UrlUtils::convertUrlsToLinks('Text with https://example.com/<script>'));
        $this->assertSame('mixed <a href="HTTPS://UPPER.COM" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">HTTPS://UPPER.COM</a> ok', UrlUtils::convertUrlsToLinks('mixed HTTPS://UPPER.COM ok'));
        $this->assertSame('line <a href="https://nl.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://nl.com</a>	tab', UrlUtils::convertUrlsToLinks('line https://nl.com	tab'));
        $this->assertSame('</a> <a href="https://stray.com" target="_blank" rel="noopener noreferrer nofollow" class="text-blue-600 dark:text-blue-400 hover:underline">https://stray.com</a>', UrlUtils::convertUrlsToLinks('</a> https://stray.com'));
    }

    public function test_detect_platform_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('facebook', UrlUtils::detectPlatform(' facebook.com/band'));
        $this->assertSame('instagram', UrlUtils::detectPlatform('  instagram.com/x  '));
    }

    public function test_asked_account_platform_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('instagram', UrlUtils::askedAccountPlatform('  https://instagram.com/band  '));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.instagram.com/EXPLORE'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.instagram.com/Reels'));
        $this->assertSame(null, UrlUtils::askedAccountPlatform('https://www.linkedin.com/company/IN/jane'));
        $this->assertSame('linkedin', UrlUtils::askedAccountPlatform('https://www.linkedin.com/IN/jane'));
    }

    public function test_short_link_slugs_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame([0 => 'promee', 1 => '', 2 => 'other'], UrlUtils::shortLinkSlugs([0 => ['url' => 'https://promee.co.il/a'], 1 => ['url' => 'https://promee.co.il/b'], 2 => ['url' => 'https://other.example.com']], []));
        $this->assertSame([0 => ''], UrlUtils::shortLinkSlugs([0 => ['url' => 'https://promee.co.il/a']], [0 => 'Promee']));
        $this->assertSame([0 => 'promee', 1 => 'facebook'], UrlUtils::shortLinkSlugs([0 => ['url' => 'https://promee.co.il/a'], 1 => ['url' => 'https://facebook.com/x']], [0 => 'FACEBOOK']));
    }

    public function test_clean_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('example.com/box', UrlUtils::clean('https://www.example.com/box/'));
        $this->assertSame('example.com/x_', UrlUtils::clean('example.com/x_'));
    }

    public function test_unwrap_redirect_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('https://a.com/', UrlUtils::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fa.com%252F'));
        $this->assertSame('https://a.com/', UrlUtils::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fl.facebook.com%252Fl.php%253Fu%253Dhttps%25253A%25252F%25252Fa.com%25252F'));
        $this->assertSame('https://l.facebook.com/l.php?u=https%3A%2F%2Fa.com%2F', UrlUtils::unwrapRedirect('https://l.facebook.com/l.php?u=https%3A%2F%2Fl.facebook.com%2Fl.php%3Fu%3Dhttps%253A%252F%252Fl.facebook.com%252Fl.php%253Fu%253Dhttps%25253A%25252F%25252Fl.facebook.com%25252Fl.php%25253Fu%25253Dhttps%2525253A%2525252F%2525252Fa.com%2525252F'));
        $this->assertSame('https://a.com', UrlUtils::unwrapRedirect('https://L.FACEBOOK.COM/l.php?u=https%3A%2F%2Fa.com'));
        $this->assertSame('https://a.com', UrlUtils::unwrapRedirect('https://l.facebook.com/url?u=https://a.com'));
        $this->assertSame('https://a.com', UrlUtils::unwrapRedirect('https://www.google.de/url?q=https://a.com'));
        $this->assertSame('https://b.com', UrlUtils::unwrapRedirect('https://google.com/url?url=https://b.com'));
        $this->assertSame('https://google.com/other?q=https://b.com', UrlUtils::unwrapRedirect('https://google.com/other?q=https://b.com'));
    }

    public function test_link_host_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('xyz.com', UrlUtils::linkHost('xyz.com/a'));
        $this->assertSame('', UrlUtils::linkHost('_x.example.com'));
        $this->assertSame('site.ax', UrlUtils::linkHost('https://site.ax/'));
        $this->assertSame('box.example.com', UrlUtils::linkHost('https://box.example.com.'));
        $this->assertSame('x.com', UrlUtils::linkHost('x.com'));
    }

    public function test_safe_href_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('https://xyz.com/a', UrlUtils::safeHref('xyz.com/a'));
        $this->assertSame(null, UrlUtils::safeHref('news:example.com'));
        $this->assertSame(null, UrlUtils::safeHref('a.b:c/x.com'));
        $this->assertSame(null, UrlUtils::safeHref('evil.com:pass@good.com'));
        $this->assertSame(null, UrlUtils::safeHref('web+foo://example.com'));
    }

    public function test_get_brand_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('Bandcamp', UrlUtils::getBrand('https://BAND.BANDCAMP.COM/x'));
        $this->assertSame('Substack', UrlUtils::getBrand('HTTPS://Band.Substack.com'));
    }

    public function test_get_handle_answers_as_it_does_today_for_more_inputs(): void
    {
        $this->assertSame('@BAND', UrlUtils::getHandle('https://BAND.BANDCAMP.COM/x'));
        $this->assertSame('@band', UrlUtils::getHandle('https://band.bandcamp.com/x'));
    }
}
