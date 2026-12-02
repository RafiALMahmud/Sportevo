<?php

use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

// SEO endpoints (must be registered before the SPA catch-all)
Route::get('/googlea4f684d707a64533.html', fn () => response()->file(resource_path('seo/googlea4f684d707a64533.html'), ['Content-Type' => 'text/html; charset=UTF-8']));
Route::get('/sitemap.xml', [SitemapController::class, 'index']);
Route::get('/robots.txt', [SitemapController::class, 'robots']);

// SPA shell for every other path
Route::get('/{any}', \App\Http\Controllers\PublicPageController::class)->where('any', '.*');
