<?php

namespace App\Http\Controllers;

use App\Models\Turf;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Automated sitemap for the public facing routes of the SPA.
     */
    public function index(): Response
    {
        $base = rtrim(config('app.url'), '/');

        $entries = [
            ['loc' => $base.'/', 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => $base.'/turfs', 'changefreq' => 'daily', 'priority' => '0.9'],
            ['loc' => $base.'/how-to-book', 'changefreq' => 'monthly', 'priority' => '0.6'],
        ];

        try {
            Turf::with('fields')->where('is_approved', true)
                ->whereHas('fields')
                ->orderBy('id')
                ->get()
                ->each(function ($turf) use (&$entries, $base) {
                    $entries[] = [
                        'loc' => $base.'/turfs/'.$turf->id,
                        'lastmod' => collect([$turf->updated_at, ...$turf->fields->pluck('updated_at')->all()])->filter()->max()?->toIso8601String(),
                        'changefreq' => 'weekly',
                        'priority' => '0.8',
                    ];
                    foreach ($turf->fields as $field) $entries[] = ['loc' => $base.'/turfs/'.$turf->id.'/fields/'.$field->id,
                        'lastmod' => $field->updated_at?->toIso8601String(), 'changefreq' => 'weekly', 'priority' => '0.7'];
                });
            // Shareable profile pages for every listed complex, including listing-only venues.
            Turf::publiclyListed()->whereNotNull('slug')->orderBy('id')->get(['id', 'slug', 'updated_at'])
                ->each(function ($turf) use (&$entries, $base) {
                    $entries[] = ['loc' => $base.'/c/'.$turf->slug, 'lastmod' => $turf->updated_at?->toIso8601String(), 'changefreq' => 'weekly', 'priority' => '0.8'];
                });
        } catch (\Throwable $e) {
            // Database unavailable: still serve the static portion of the sitemap.
        }

        $rows = collect($entries)->map(fn (array $entry) => implode('', [
            '  <url>',
            '<loc>'.e($entry['loc']).'</loc>',
            isset($entry['lastmod']) ? '<lastmod>'.e($entry['lastmod']).'</lastmod>' : '',
            '<changefreq>'.$entry['changefreq'].'</changefreq>',
            '<priority>'.$entry['priority'].'</priority>',
            '</url>',
        ]))->implode("\n");

        $xml = implode("\n", [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            $rows,
            '</urlset>',
        ]);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * robots.txt with private/authenticated paths disallowed.
     */
    public function robots(): Response
    {
        $base = rtrim(config('app.url'), '/');
        $publicListingResources = [];
        try {
            foreach (Turf::where('is_approved', true)->whereHas('fields')->pluck('id') as $id) {
                $publicListingResources[] = 'Allow: /api/turfs/'.$id.'$';
                $publicListingResources[] = 'Allow: /api/turfs/'.$id.'/slots?';
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // Static crawl policy remains available if the database is offline.
        }

        $body = implode("\n", [
            'User-agent: *',
            'Disallow: /api/',
            // Public resources needed to render indexable React pages.
            // Everything else under /api remains disallowed.
            'Allow: /api/turfs$',
            'Allow: /api/turfs?',
            'Allow: /api/sports$',
            'Allow: /api/complexes/',
            'Allow: /api/featured-complexes$',
            ...$publicListingResources,
            'Disallow: /dashboard',
            'Disallow: /admin',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /verify-email',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /bookings',
            'Disallow: /profile',
            'Disallow: /reports',
            '',
            'Sitemap: '.$base.'/sitemap.xml',
            '',
        ]);

        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
