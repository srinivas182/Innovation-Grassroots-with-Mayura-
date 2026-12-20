<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\FundingReportEdition;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Page;
use App\Modules\Ecosystem\Models\Story;
use App\Modules\Ecosystem\Support\Faqs;
use App\Modules\Ecosystem\Support\ImpactMetrics;
use App\Modules\Ecosystem\Support\PlatformGoals;
use App\Modules\Ecosystem\Support\Seo;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Platform\Billing\Pricing;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public website (SH-01), impact dashboard (SH-10), robots.txt and sitemap. */
class PublicSiteController extends Controller
{
    public function landing(ImpactMetrics $metrics): Response
    {
        $faqs = Faqs::landing();

        return Inertia::render('public/landing', [
            'impact' => $metrics->totals(),
            'faqs' => $faqs,
            'pricing' => Pricing::all(),
            // S20 Real published stories only; the section is hidden when there are none.
            'stories' => StoryController::latest(3),
        ])->withViewData(['meta' => Seo::page(
            Seo::SITE_NAME,
            'From idea to investment, guided by mentors who have done it. Free South African courses, vetted mentors and mentor-approved pitches to investors.',
            [Seo::organization(), Seo::website(), Seo::faqPage($faqs)],
        )]);
    }

    public function help(Request $request): Response
    {
        $email = (string) config('launch.legal.support_email');

        return Inertia::render('public/help', [
            'faqs' => Faqs::landing(),
            'email' => $email !== '' && ! str_ends_with($email, '@example.com') ? $email : null,
            'signedIn' => $request->user() !== null,
        ])->withViewData(['meta' => Seo::page('Help', 'Answers to common questions and how to reach the Grassroots Enterprise team.')]);
    }

    public function impact(Request $request, ImpactMetrics $metrics): Response
    {
        $filters = $request->validate([
            'province' => ['nullable', Rule::enum(Province::class)],
            'sector' => ['nullable', Rule::in(ProfileWizardController::SECTORS)],
        ]);

        return Inertia::render('public/impact', [
            'impact' => $metrics->totals($filters),
            'filters' => ['province' => $filters['province'] ?? '', 'sector' => $filters['sector'] ?? ''],
            'provinces' => Province::options(),
            'sectors' => ProfileWizardController::SECTORS,
            'updatedEvery' => ImpactMetrics::CACHE_SECONDS / 60,
            // S8-A1 goals the administrators chose to show publicly.
            'goals' => PlatformGoals::progress(publicOnly: true),
        ])->withViewData(['meta' => Seo::page(
            'Impact dashboard',
            'Live, verified totals from Grassroots Enterprise: mentors, teams, learners, projects funded and investment raised in South Africa.',
            [Seo::organization()],
        )]);
    }

    public function robots(): HttpResponse
    {
        $lines = config('app.search_indexing')
            ? ['User-agent: *', 'Disallow: /dashboard', 'Disallow: /settings', 'Disallow: /learn', 'Disallow: /ventures', 'Disallow: /documents', 'Disallow: /admin', 'Disallow: /guardian', 'Disallow: /funding', 'Disallow: /organisations', 'Disallow: /cohorts', 'Disallow: /join', 'Disallow: /judging', 'Allow: /', '', 'Sitemap: '.url('/sitemap.xml')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): HttpResponse
    {
        $urls = [url('/'), route('ecosystem.impact'), route('register'), route('login')];
        foreach (Page::whereNotNull('published_at')->orderBy('slug')->get() as $page) {
            $urls[] = $page->publicUrl();
        }
        // S7-D: stories, live venture pages and funding report editions.
        $urls[] = route('ecosystem.stories.index');
        foreach (Story::whereNotNull('published_at')->latest('published_at')->pluck('slug') as $slug) {
            $urls[] = route('ecosystem.stories.show', $slug);
        }
        $urls[] = route('ecosystem.startups.index');
        foreach (Venture::where('status', VentureStatus::Live->value)->orderBy('slug')->pluck('slug') as $slug) {
            $urls[] = route('ecosystem.startups.show', $slug);
        }
        $urls[] = route('ecosystem.report.index');
        foreach (FundingReportEdition::latest('quarter')->pluck('quarter') as $quarter) {
            $urls[] = route('ecosystem.report.show', $quarter);
        }
        $urls[] = route('ecosystem.challenges.index');
        foreach (Challenge::whereNotNull('published_at')->whereHas('organisation', fn ($q) => $q->whereNotNull('verified_at'))->orderBy('slug')->pluck('slug') as $slug) {
            $urls[] = route('ecosystem.challenges.show', $slug);
        }
        foreach (Organisation::whereNotNull('verified_at')->orderBy('slug')->pluck('slug') as $slug) {
            $urls[] = route('ecosystem.organisations.show', $slug);
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u).'</loc></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
