<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\TestIsolation;
use Tests\TestCase;

class PublicHomepageTest extends TestCase
{
    // May query checks sa public pages dahil expected na public content lang ang ma-render kahit may operational records.

    public function test_frontend_directory_resolves_resources_and_public_views(): void
    {
        $this->assertSame(base_path('Backend'), app_path());
        $this->assertSame(base_path('Frontend'), resource_path());
        $this->assertSame(
            realpath(resource_path('views/welcome.blade.php')),
            realpath(view('welcome')->getPath()),
        );
        $this->assertDirectoryExists(resource_path('views/flux'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        // No RefreshDatabase: these public/guest checks must not need a schema,
        // migrations, or even a single database query.
        DB::connection()->beforeExecuting(function (): void {
            throw new RuntimeException('Public homepage and guest checks must not query records.');
        });
        Vite::useHotFile($this->app->storagePath('framework/testing/unused-homepage.hot'));
        URL::forceRootUrl('http://rlcp-homepage.test');
        config(['public-activity' => [
            'title' => null,
            'description' => null,
            'poster_url' => null,
            'join_url' => null,
            'post_url' => null,
        ]]);
    }

    public function test_home_displays_the_public_landing_page_without_the_story_slider(): void
    {
        $response = $this->get(route('home'))->assertOk()->assertViewIs('public.home')
            ->assertSeeTextInOrder([
                'Driven by faith. Powered by innovation.',
                'Risen Lord Church Management System',
                'The staff dashboard in your pocket',
                'Beneficiary records',
                'Activity attendance',
                'Assistance tracking',
                'How We Help',
                'Education & Learning',
                'Health & Well-being',
                'Faith & Community',
                'Our Impact',
                'How to Apply',
                'Preparation checklist',
                'Frequently Asked Questions',
            ])
            ->assertDontSeeText('Stories & Activities')
            ->assertSee('<figure class="landing-hero__art">', false)
            ->assertSee('management-system-banner.webp')
            ->assertSee('staff-dashboard-phone.png')
            ->assertSee('id="staff-login-dialog"', false);

        $directory = getenv('HOMEPAGE_UI_FIXTURES');
        if (is_string($directory) && $directory !== '') {
            TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
            file_put_contents($directory.'/landing.html', $response->getContent());
        }
    }

    public function test_homepage_renders_public_content_without_querying_operational_records(): void
    {
        $response = $this->get(route('about'));

        $response->assertOk()->assertViewIs('public.about')->assertSeeInOrder([
            'Start an Application',
            'About Risen Lord Church',
            'A Community That Cares,', 'A Future Filled With Hope',
            'Our Story', 'Our Mission', 'Our Vision',
            'Our Programs', 'Growing Together', 'Life in',
            'Let’s Connect With Our Community', 'Activities',
            'No public announcements just yet.', 'Back to top',
        ])->assertDontSee('data-flux-sidebar', false)
            ->assertDontSee('wire:snapshot', false);

        Mail::assertNothingSent();
        Mail::assertNothingQueued();

        // Optional fixtures for offline browser checks contain public markup only.
        $directory = getenv('HOMEPAGE_UI_FIXTURES');
        if (is_string($directory) && $directory !== '') {
            TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
            file_put_contents($directory.'/homepage.html', $response->getContent());
        }
    }

    public function test_public_footer_links_to_the_visitor_sitemap(): void
    {
        $this->get(route('about'))->assertOk()->assertSee('href="'.route('sitemap').'"', false)
            ->assertDontSeeText('For Staff')->assertDontSeeText('Apply as Caseworker');

        $page = $this->get(route('sitemap'))->assertOk()->assertViewIs('public.sitemap')
            ->assertSeeInOrder(['Site Map', 'About RLCP', 'Programs', 'Community Activities', 'Start an Application', 'Contact']);
        $document = new DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new DOMXPath($document);
        $links = array_map(
            fn ($link) => $link->getAttribute('href'),
            iterator_to_array($xpath->query('//main//nav//a')),
        );

        $this->assertSame([
            route('home'),
            route('about'),
            route('programs'),
            route('public.activities.index'),
            route('program-application', ['public' => 1]),
            route('public.contact'),
        ], $links);
    }

    public function test_about_page_exposes_the_photo_banner_responsive_images_and_a_social_preview(): void
    {
        $this->get(route('about'))->assertOk()
            ->assertSee('property="og:image"', false)
            ->assertSee('rlcp-social-preview.jpg')
            ->assertSee('class="about-location"', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertSee('rlcp-exterior.webp')
            ->assertSee('https://www.google.com/maps/dir/?api=1&amp;destination=', false)
            ->assertSee('Lakandula Drive, Purok 1, Binitayan')
            ->assertSee('learning-480.webp')
            ->assertSee('learning-960.webp')
            ->assertDontSee('Herobanner.png')
            ->assertDontSee(route('launch-review.privacy'))
            ->assertDontSee(route('launch-review.terms'));
    }

    public function test_unknown_route_has_the_branded_404_and_a_home_link(): void
    {
        $this->get('/missing-launch-review-example')->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Back to homepage');
    }

    public function test_crawler_files_list_only_indexable_public_pages(): void
    {
        $robots = $this->get('/robots.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Disallow: /dashboard')
            ->assertSee('Sitemap: '.route('sitemap.xml'));

        $this->assertStringNotContainsString('Disallow: /community/activities', $robots->getContent());

        $response = $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());

        $this->assertNotFalse($xml);
        $this->assertSame(['' => 'http://www.sitemaps.org/schemas/sitemap/0.9'], $xml->getDocNamespaces());
        $this->assertSame([route('home'), route('about'), route('sitemap')], array_map('strval', $xml->xpath('/*/*/*')));
    }

    public function test_activity_popup_leaves_the_public_site_the_day_after_the_event(): void
    {
        config([
            'public-activity.title' => 'Community Prayer Night',
            'public-activity.description' => 'Join us for an evening of prayer.',
            'public-activity.poster_url' => 'https://example.org/prayer-night.jpg',
            'public-activity.join_url' => 'https://example.org/prayer-night/signup',
            'public-activity.starts_on' => '2026-12-17',
            'public-activity.ends_on' => '2026-12-18',
        ]);

        // 11:59 PM on the last day in Manila is still the afternoon before in UTC.
        $this->travelTo(Carbon::parse('2026-12-18 23:59', 'Asia/Manila'));
        $this->get(route('about'))->assertOk()->assertSee('data-public-activity-popup', false)
            ->assertSee('Dec 17, 2026 – Dec 18, 2026');

        $this->travelTo(Carbon::parse('2026-12-19 00:01', 'Asia/Manila'));
        $this->get(route('about'))->assertOk()->assertDontSee('data-public-activity-popup', false)
            ->assertDontSee('Community Prayer Night');
    }

    public function test_activity_popup_renders_configured_public_content_and_optional_post_link(): void
    {
        config([
            'public-activity.title' => 'Community Prayer Night',
            'public-activity.description' => 'Join us for an evening of prayer.',
            'public-activity.poster_url' => 'https://example.org/prayer-night.jpg',
            'public-activity.join_url' => 'https://example.org/prayer-night/signup',
        ]);

        $this->get(route('about'))->assertOk()
            ->assertSee('data-public-activity-popup', false)
            ->assertSee('Community Prayer Night')
            ->assertSee('Join us for an evening of prayer.')
            ->assertSee('src="https://example.org/prayer-night.jpg"', false)
            ->assertSee('href="https://example.org/prayer-night/signup"', false)
            ->assertDontSee('More details on social media');

        config(['public-activity.post_url' => 'https://example.org/posts/prayer-night']);

        $this->get(route('about'))->assertOk()
            ->assertSee('href="https://example.org/posts/prayer-night"', false)
            ->assertSee('More details on social media');
    }

    public function test_activity_popup_embeds_the_featured_post_with_two_new_tab_links(): void
    {
        $announcement = require config_path('public-activity.php');
        $postUrl = $announcement['featured_post_url'];
        config([
            'public-activity.featured_post_url' => $postUrl,
            'public-activity.join_url' => 'https://example.org/signup',
        ]);

        $response = $this->get(route('about'))->assertOk()
            ->assertSee('data-public-activity-popup', false)
            ->assertSeeInOrder(['Upcoming Church Event', 'See the latest announcement from Risen Lord Church.', '<iframe', 'View Facebook Post'], false)
            ->assertDontSee('Show embedded post')
            ->assertDontSee('https://example.org/signup', false)
            ->assertDontSee('public-activity-popup__poster', false)
            ->assertSee('src="https://www.facebook.com/plugins/post.php?href='.rawurlencode($postUrl).'&amp;show_text=true&amp;width=500"', false)
            ->assertSee('class="public-activity-popup__preview-link" href="'.$postUrl.'" target="_blank"', false);

        $this->assertMatchesRegularExpression(
            '/class="public-activity-popup__cta" href="'.preg_quote($postUrl, '/').'"\s+target="_blank" rel="noopener noreferrer"/',
            $response->getContent(),
        );
    }

    public function test_activity_popup_is_hidden_without_a_valid_join_url(): void
    {
        config([
            'public-activity.title' => 'Community Prayer Night',
            'public-activity.description' => 'Join us for an evening of prayer.',
            'public-activity.poster_url' => 'https://example.org/prayer-night.jpg',
            'public-activity.join_url' => 'javascript:alert(1)',
        ]);

        $this->get(route('about'))->assertOk()
            ->assertDontSee('data-public-activity-popup', false);
    }

    public function test_every_link_and_image_has_a_real_public_destination(): void
    {
        $html = $this->get(route('about'))->assertOk()->getContent();
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $ids = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            if ($element->hasAttribute('id')) {
                $id = $element->getAttribute('id');
                $this->assertNotContains($id, $ids, 'IDs must be unique.');
                $ids[] = $id;
            }
        }
        foreach ($document->getElementsByTagName('a') as $link) {
            $href = $link->getAttribute('href');
            if (str_starts_with($href, '#')) {
                $this->assertNotSame('#', $href);
                $this->assertContains(substr($href, 1), $ids, 'An anchor must target a real homepage section.');
            } elseif ($href === route('about').'#staff-login') {
                $this->assertTrue($link->hasAttribute('data-staff-login-open'));
                $this->assertContains('staff-login-dialog', $ids);
            } else {
                $this->assertContains($href, [route('home'), route('login'), route('register'), route('password.request'), route('program-application', ['public' => 1]), route('about'), route('programs'), route('public.activities.index'), route('public.contact'), route('sitemap'), route('registration.policy', ['policy' => 'privacy']), route('registration.policy', ['policy' => 'terms']), 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode('Lakandula Drive, Purok 1, Binitayan, Daraga, Albay 4500, Philippines')]);
            }
        }
        foreach ($document->getElementsByTagName('img') as $image) {
            $path = parse_url($image->getAttribute('src'), PHP_URL_PATH);
            $path = rawurldecode($path);
            $this->assertTrue(str_starts_with($path, '/images/Image assets/') || str_starts_with($path, '/images/homepage/') || str_starts_with($path, '/images/about/') || $path === '/images/branding/rlc-logo.png');
            $this->assertFileExists(public_path($path));
            $this->assertTrue($image->hasAttribute('alt'));
            if (! str_starts_with($path, '/images/Image assets/') && $image->getAttribute('class') !== 'staff-login-logo') {
                $this->assertGreaterThan(0, (int) $image->getAttribute('width'));
                $this->assertGreaterThan(0, (int) $image->getAttribute('height'));
            }
        }
        $this->assertCount(1, $document->getElementsByTagName('h1'));
        $this->assertCount(3, $document->getElementsByTagName('form'));
        $this->assertSame(route('registration.request'), $document->getElementsByTagName('form')->item(0)->getAttribute('action'));
        $this->assertSame(route('login.store'), $document->getElementsByTagName('form')->item(1)->getAttribute('action'));
        $this->assertSame(route('password.email'), $document->getElementsByTagName('form')->item(2)->getAttribute('action'));
    }

    public function test_public_application_is_an_explicit_draft_without_an_intake_endpoint(): void
    {
        Queue::fake();
        $response = $this->get(route('program-application', ['public' => 1]))->assertOk()->assertViewIs('public.application')
            ->assertSee('Sample preview')->assertSee('Applications are not open')
            ->assertSee('Nothing is sent, saved, or emailed.')
            ->assertSee('form-action', false)->assertSee('method="dialog"', false)
            ->assertSee('<fieldset disabled', false)
            ->assertDontSee('action="/ppi-applications"', false)->assertDontSee('name="submission_key"', false)
            ->assertDontSee('data-flux-sidebar', false);
        $directory = getenv('HOMEPAGE_UI_FIXTURES');
        if (is_string($directory) && $directory !== '') {
            TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
            file_put_contents($directory.'/application.html', $response->getContent());
        }
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_about_starts_with_the_public_hero_without_record_access(): void
    {
        Queue::fake();
        $response = $this->get('/about')->assertOk()->assertViewIs('public.about')
            ->assertSeeTextInOrder(['About Risen Lord Church', 'Back to top'])
            ->assertDontSee('about-shortcuts')
            ->assertDontSee('Serving Our Community.')
            ->assertDontSee('Community photo')
            ->assertDontSee('pending RLCP approval')
            ->assertDontSee('<iframe', false)->assertDontSee('<video', false)
            ->assertSee('id="staff-login-dialog"', false)->assertDontSee('mailto:', false)->assertDontSee('tel:', false)
            ->assertDontSee('data-flux-sidebar', false);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->assertCount(1, $document->getElementsByTagName('h1'));
        $xpath = new DOMXPath($document);
        $this->assertCount(0, $xpath->query('//article[@class="about-post"]'));
        $this->assertCount(0, (new DOMXPath($document))->query('//main//form'));
        foreach ((new DOMXPath($document))->query('//img[not(ancestor::dialog) and not(ancestor::main)]') as $image) {
            $this->assertSame('/images/branding/rlc-logo.png', parse_url($image->getAttribute('src'), PHP_URL_PATH));
            $this->assertTrue($image->hasAttribute('alt'));
            $this->assertNotEmpty($image->parentNode->getAttribute('aria-label'));
        }
        $directory = getenv('HOMEPAGE_UI_FIXTURES');
        if (is_string($directory) && $directory !== '') {
            TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
            file_put_contents($directory.'/about.html', $response->getContent());
            file_put_contents($directory.'/staff-email-challenge.html', view('public.about', [
                'staffAuthPanel' => 'email-code',
                'staffEmailVerification' => ['email' => 'j***@example.test', 'resendIn' => 2],
            ])->render());
        }
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_public_page_links_open_the_page_and_identify_the_current_destination(): void
    {
        foreach (['home', 'program-application', 'about', 'programs', 'public.activities.index'] as $page) {
            $response = $this->get(route($page))->assertOk();
            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $navigation = (new DOMXPath($document))->query('//nav[@aria-label="Main navigation"]/a');
            $current = [];
            foreach ($navigation as $link) {
                if ($link->hasAttribute('aria-current')) {
                    $current[] = trim($link->textContent);
                }
            }
            $this->assertSame([match ($page) {
                'home' => 'Home', 'about' => 'About', 'programs' => 'Programs', 'public.activities.index' => 'Activities', default => 'Start an Application',
            }], $current);
            foreach ($document->getElementsByTagName('a') as $link) {
                if (in_array(trim($link->textContent), ['About', 'About RLCP'], true)) {
                    $this->assertSame(route('about'), $link->getAttribute('href'));
                }
                if (trim($link->textContent) === 'Programs') {
                    $this->assertSame(route('programs'), $link->getAttribute('href'));
                }
                if (trim($link->textContent) === 'Activities') {
                    $this->assertSame(route('public.activities.index'), $link->getAttribute('href'));
                }
            }
        }
    }

    public function test_programs_renders_draft_content_and_native_article_previews_without_records(): void
    {
        Queue::fake();
        $response = $this->get('/programs')->assertOk()->assertViewIs('public.programs')
            ->assertSeeTextInOrder(['Risen Lord Programs', 'Explore how our proposed programs',
                'How We Support Growth', 'Learning & Development', 'Family & Community Care',
                'Faith & Formation', 'Stories & Insights', 'Start an Application'])
            ->assertSee('Content pending RLCP approval.')
            ->assertSee('These are proposed categories for this preview, not confirmed RLCP programs.')
            ->assertSee('Online applications are not open yet.')
            ->assertSee('id="staff-login-dialog"', false)->assertDontSee('mailto:', false)->assertDontSee('tel:', false)
            ->assertDontSee('data-flux-sidebar', false);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->assertCount(1, $document->getElementsByTagName('h1'));
        $previews = (new DOMXPath($document))->query('//main//details');
        $this->assertCount(3, $previews);
        $this->assertCount(0, (new DOMXPath($document))->query('//main//form'));
        foreach ($previews as $preview) {
            $this->assertStringContainsString('Read Article', $preview->textContent);
        }
        $banner = (new DOMXPath($document))->query('//section[@aria-labelledby="programs-title"]/img');
        $this->assertCount(1, $banner);
        $this->assertStringEndsWith('programs-leadership-camp.webp', $banner->item(0)->getAttribute('src'));
        foreach ((new DOMXPath($document))->query('//img[not(ancestor::dialog or ancestor::main or ancestor::section[@aria-labelledby="programs-title"])]') as $image) {
            $this->assertSame('/images/branding/rlc-logo.png', parse_url($image->getAttribute('src'), PHP_URL_PATH));
        }
        $directory = getenv('HOMEPAGE_UI_FIXTURES');
        if (is_string($directory) && $directory !== '') {
            TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
            file_put_contents($directory.'/programs.html', $response->getContent());
        }
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_public_application_rejects_submissions_without_dispatching_anything(): void
    {
        Queue::fake();
        $this->post(route('program-application'), ['guardian' => 'Synthetic Guardian'])->assertStatus(403);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_contact_page_shows_public_channels_and_only_configured_office_details(): void
    {
        config()->set([
            'public-contact.address' => null,
            'public-contact.email' => null,
            'public-contact.phone' => null,
            'public-contact.hours' => null,
        ]);

        $response = $this->get(route('public.contact'))->assertOk()
            ->assertSeeTextInOrder(['Contact RLCP', 'Daraga, Albay, Philippines', 'Application help'])
            ->assertSee('https://www.facebook.com/risenlordchurchofficial/', false)
            ->assertSeeText('application reference number')
            ->assertDontSee('mailto:', false)
            ->assertDontSee('tel:', false)
            ->assertDontSeeText('Get directions');

        $directory = getenv('HOMEPAGE_UI_FIXTURES');
        if (is_string($directory) && $directory !== '') {
            TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
            file_put_contents($directory.'/contact.html', $response->getContent());
        }

        config()->set([
            'public-contact.address' => '123 Sample Street, Daraga, Albay',
            'public-contact.email' => 'office@example.test',
            'public-contact.phone' => '+63 (912) 345-6789',
            'public-contact.hours' => 'Monday to Friday, 9 AM to 5 PM',
        ]);

        $this->get(route('public.contact'))->assertOk()
            ->assertSeeText('123 Sample Street, Daraga, Albay')
            ->assertSeeText('Get directions')
            ->assertSee('mailto:office@example.test', false)
            ->assertSee('tel:+639123456789', false)
            ->assertSeeText('Monday to Friday, 9 AM to 5 PM');
    }

    public function test_public_activities_shows_stories_and_shared_contact_navigation(): void
    {
        $response = $this->get(route('public.activities.index'))->assertOk()->assertViewIs('public.activities')
            ->assertSeeTextInOrder(['Risen Lord Activities', 'Featured Activities', '32 Years of Faithfulness'])
            ->assertDontSeeText('Stories & Activities')
            ->assertDontSee('No public activities to share yet.')
            ->assertDontSee('Attendance records');

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        $this->assertCount(0, $xpath->query('//*[@id="story-grid"]'));
        $this->assertCount(7, $xpath->query('//*[@data-feature]'));
        $posts = json_decode($xpath->query('//dialog/@data-stories')->item(0)->nodeValue, true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(31, $posts);
        $this->assertSame('https://www.facebook.com/share/p/1CTZSKNbUH/', $posts[0]['url']);
        $this->assertSame('https://www.facebook.com/photo.php?fbid=122307221054015911&type=3', $posts[1]['url']);
        foreach ($posts as $post) {
            $this->assertFileExists(public_path('images/about-posts/'.$post['image']));
        }
        $contact = $xpath->query('//nav[@aria-label="Main navigation"]/a[normalize-space()="Contact"]');
        $this->assertCount(1, $contact);
        $this->assertSame(route('public.contact'), $contact->item(0)->getAttribute('href'));

        $directory = getenv('HOMEPAGE_UI_FIXTURES');
        if (is_string($directory) && $directory !== '') {
            TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
            file_put_contents($directory.'/activities.html', $response->getContent());
        }
    }

    public function test_public_activities_cannot_select_or_open_an_operational_activity(): void
    {
        $this->get('/community/activities?filter=all&activity_id=1&is_public=1&page=2')->assertOk()
            ->assertSeeText('Featured Activities')
            ->assertDontSee('View Details')->assertDontSee('Attendance records');
        $this->get('/community/activities/1')->assertNotFound();
        $this->get('/activities/1')->assertRedirect(route('login'));
        $this->getJson('/activities/1')->assertUnauthorized();
    }

    public function test_floating_recovery_uses_public_assets_without_loading_the_staff_bundle(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $publicCss = $manifest['Frontend/css/public-home.css']['file'];
        $publicJs = $manifest['Frontend/js/public-home.js']['file'];
        $staffCss = $manifest['Frontend/css/app.css']['file'];
        $staffJs = $manifest['Frontend/js/app.js']['file'];

        $this->get(route('about'))->assertOk()
            ->assertSee($publicCss, false)->assertSee($publicJs, false)
            ->assertDontSee($staffCss, false)->assertDontSee($staffJs, false);

        $this->get(route('password.request'))->assertOk()
            ->assertSee($publicCss, false)->assertSee($publicJs, false)
            ->assertDontSee($staffCss, false)->assertDontSee($staffJs, false)
            ->assertSee('data-auth-initial="forgot"', false);
        $this->get(route('register'))->assertOk()
            ->assertSee($manifest['Frontend/css/registration.css']['file'], false)
            ->assertSee($manifest['Frontend/js/registration-ui.js']['file'], false)
            ->assertDontSee($staffCss, false)->assertDontSee($staffJs, false)
            ->assertDontSee($publicCss, false)->assertDontSee($publicJs, false);
    }

    #[DataProvider('staffUrls')]
    public function test_existing_staff_endpoints_still_require_login(string $url): void
    {
        $this->get($url)->assertRedirect(route('login'));
        $this->getJson($url)->assertUnauthorized();
    }

    public static function staffUrls(): array
    {
        return [
            ['/dashboard'], ['/activities'], ['/activities/create'], ['/activities/1'],
            ['/attendance'], ['/assistance'], ['/beneficiaries'], ['/beneficiaries/1/photo'],
            ['/dashboard/notifications'], ['/account/notifications'],
        ];
    }
}
