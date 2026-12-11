<?php

namespace App\Http\Controllers;

use App\Models\Turf;
use Illuminate\Http\Request;

class PublicPageController extends Controller
{
    public function __invoke(Request $request)
    {
        $path = '/'.$request->path();
        if ($path === '//') $path = '/';
        $base = rtrim(config('app.url'), '/');
        $seo = ['title' => 'SportEvo — Sports complex booking in Bangladesh',
            'description' => 'Find sports complexes across Bangladesh. Explore football, cricket, badminton and more, check field availability and request a booking with SportEvo.',
            'canonical' => $base.($path === '/.' ? '/' : $path), 'index' => false, 'links' => [], 'details' => []];
        $status = 200;
        $directory = null;
        if (in_array($path, ['/', '/.','/turfs'], true)) {
            $seo['index'] = true;
            $seo['canonical'] = $base.($path === '/turfs' ? '/turfs' : '/');
            if ($path === '/turfs') $seo['title'] = 'Sports complexes and turfs in Bangladesh | SportEvo';
            try {
                $seo['links'] = Turf::where('is_approved', true)->whereHas('fields')->orderBy('id')->limit(30)->get(['id', 'name', 'location'])
                    ->map(fn ($t) => ['url' => '/turfs/'.$t->id, 'name' => $t->name, 'detail' => $t->location])->all();
                if ($path === '/turfs' && !$request->getQueryString()) {
                    $list = Turf::select(['id', 'name', 'location', 'price_per_slot', 'turf_manager_id', 'phone', 'slug'])->publiclyListed()
                        ->with(['fields' => fn ($q) => $q->select(['id', 'turf_id', 'name', 'pricing_mode', 'price_per_slot', 'price_per_hour'])->with('sports:id,name,slug'),
                            'photos' => fn ($q) => $q->limit(1), 'sports:id,name,slug'])
                        ->withCount(['reviews' => fn ($q) => $q->where('is_hidden', false)])
                        ->withAvg(['reviews' => fn ($q) => $q->where('is_hidden', false)], 'rating')
                        ->orderByRaw('CASE WHEN turf_manager_id IS NULL THEN 1 ELSE 0 END')->orderBy('id')->paginate(12);
                    // listing_only needs the owner id and listings show their phone; neither leaks for owned complexes.
                    $list->getCollection()->each(fn ($t) => $t->makeHidden($t->listing_only ? ['turf_manager_id'] : ['turf_manager_id', 'phone']));
                    $directory = ['data' => $list->items(), 'last_page' => $list->lastPage(), 'path' => '/turfs', 'query' => ''];
                }
            } catch (\Illuminate\Database\QueryException $e) {
                // Keep the public landing shell available during database setup/outages.
                // The browser API still reports its own availability errors normally.
                $seo['links'] = [];
            }
        } elseif ($path === '/how-to-book') {
            $seo['index'] = true;
            $seo['title'] = 'How to book a field | SportEvo';
            $seo['description'] = 'Choose a field and request a slot. After owner acceptance, pay any required advance and submit your reference. The owner verifies receipt to confirm your booking.';
        } elseif (preg_match('#^/c/([a-z0-9-]{1,120})$#', $path, $matches)) {
            $turf = Turf::publiclyListed()->where('slug', $matches[1])
                ->with(['fields.sports:id,name,slug', 'sports:id,name,slug', 'photos' => fn ($q) => $q->limit(1)])->first();
            if (! $turf) {
                $status = 404;
                $seo['title'] = 'Complex not found | SportEvo';
            } else {
                $profile = \App\Http\Controllers\Api\TurfController::profileData($turf);
                $sports = collect($profile['sports'])->pluck('name')->implode(', ');
                $seo['index'] = true;
                $seo['canonical'] = $profile['profile_url'];
                $seo['title'] = $turf->name.' | SportEvo';
                $seo['description'] = mb_substr($turf->name.' in '.$turf->location.'. '.($sports ? 'Sports: '.$sports.'. ' : '')
                    .($profile['listing_only'] ? 'Find the venue and call to book on SportEvo.' : 'See fields, prices and available slots and book on SportEvo.'), 0, 300);
                $seo['image'] = $profile['photo'] ? url($profile['photo']) : null;
                $seo['details'] = array_filter([$turf->location, $sports, $turf->description_en ?: $turf->description_bn]);
                $seo['links'] = $profile['book_path'] ? [['url' => $profile['book_path'], 'name' => 'View fields and book', 'detail' => $turf->name]] : [];
            }
        } elseif (preg_match('#^/turfs/(\d+)(?:/fields/(\d+))?$#', $path, $matches)) {
            $turf = Turf::with(['fields.sports'])->where('is_approved', true)->whereHas('fields')->find($matches[1]);
            $field = isset($matches[2]) ? $turf?->fields->firstWhere('id', (int) $matches[2]) : null;
            if (!$turf || (isset($matches[2]) && !$field)) {
                $status = 404;
                $seo['title'] = 'Complex or field not found | SportEvo';
                $seo['description'] = 'This listing is unavailable. Browse approved sports complexes on SportEvo.';
            } else {
                $seo['index'] = true;
                $seo['title'] = ($field ? $field->name.' at ' : '').$turf->name.' | SportEvo';
                $sports = ($field ? $field->sports : $turf->fields->flatMap->sports)->pluck('name')->unique()->implode(', ');
                $seo['description'] = mb_substr('Explore '.($field ? $field->name.' at ' : '').$turf->name.' in '.$turf->location.'. '.($sports ? 'Sports: '.$sports.'. ' : '').'View field photos, prices and available slots. Request your booking on SportEvo.', 0, 300);
                $seo['details'] = array_filter([$turf->location, $sports, $turf->description_en ?: $turf->description_bn,
                    $turf->facilities ? 'Facilities: '.implode(', ', $turf->facilities) : null]);
                $seo['links'] = $turf->fields->map(fn ($f) => ['url' => '/turfs/'.$turf->id.'/fields/'.$f->id, 'name' => $f->name, 'detail' => $f->sports->pluck('name')->implode(', ')])->all();
            }
        }
        return response()->view('app', compact('seo', 'directory'), $status)->header('Cache-Control', 'private, no-store');
    }
}
