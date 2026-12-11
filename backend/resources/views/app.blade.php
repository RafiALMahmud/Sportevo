<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    @if (config('seo.google_site_verification'))
      <meta name="google-site-verification" content="{{ config('seo.google_site_verification') }}" />
    @endif
    <title data-rh="true">{{ $seo['title'] ?? 'SportEvo - Turf Booking Platform' }}</title>
    <meta data-rh="true" name="description" content="{{ $seo['description'] ?? 'Find sports complexes across Bangladesh on SportEvo.' }}" />
    <meta data-rh="true" name="robots" content="{{ ($seo['index'] ?? false) ? 'index, follow' : 'noindex, follow' }}" />
    <link data-rh="true" rel="canonical" href="{{ $seo['canonical'] ?? url()->current() }}" />
    <meta data-rh="true" property="og:title" content="{{ $seo['title'] ?? 'SportEvo' }}" />
    <meta data-rh="true" property="og:description" content="{{ $seo['description'] ?? '' }}" />
    <meta data-rh="true" property="og:url" content="{{ $seo['canonical'] ?? url()->current() }}" />
    <meta data-rh="true" property="og:type" content="website" />
    <meta data-rh="true" property="og:site_name" content="SportEvo" />
    @if (! empty($seo['image']))<meta data-rh="true" property="og:image" content="{{ $seo['image'] }}" />
    <meta data-rh="true" name="twitter:card" content="summary_large_image" />@endif
    <style>
      body{margin:0}
      .sportevo-initial{box-sizing:border-box;min-height:100svh;margin:0;background:radial-gradient(ellipse at 90% 10%,#164833 0,transparent 55%),#07150f;color:#e8f6ed;font-family:Manrope,system-ui,sans-serif;padding:28px max(24px,calc((100vw - 1200px)/2));line-height:1.65}
      .sportevo-initial *{box-sizing:border-box}.sportevo-initial a{color:inherit;text-decoration:none}.sportevo-initial a:focus-visible{outline:3px solid #ff987e;outline-offset:5px}
      .sportevo-initial header{display:flex;justify-content:space-between;align-items:center;gap:20px;border-bottom:1px solid #315441;padding-bottom:24px;margin-bottom:64px}.sportevo-initial .initial-brand{font-size:28px;font-weight:800;letter-spacing:-1px}.sportevo-initial .initial-brand span{color:#ff987e}
      .sportevo-initial nav{display:flex;flex-wrap:wrap;gap:12px}.sportevo-initial nav a{display:inline-flex;padding:10px 16px;border:1px solid #51745f;border-radius:10px;font-size:14px;font-weight:600}.sportevo-initial nav a:hover{background:#24503a}
      .sportevo-initial h1{font-size:clamp(30px,4.5vw,54px);font-weight:800;letter-spacing:-1.4px;line-height:1.15;max-width:900px;margin:0 0 24px}.sportevo-initial .initial-description{max-width:760px;color:#bed4c7;font-size:18px;margin:0 0 24px}.sportevo-initial .initial-detail{color:#bed4c7;margin:8px 0}
      .sportevo-initial ul{list-style:none;margin:40px 0 0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}.sportevo-initial li{border:1px solid #365b46;border-radius:16px;background:#10271c;padding:22px}.sportevo-initial li a{font-size:19px;font-weight:700;color:#a6e9c6;display:block}.sportevo-initial li a:hover{color:#ff987e}.sportevo-initial li p{font-size:14px;color:#b2cabb;margin:10px 0 0;overflow-wrap:anywhere}
      @media(max-width:640px){.sportevo-initial{padding:22px 20px}.sportevo-initial header{align-items:flex-start;flex-direction:column;margin-bottom:40px}.sportevo-initial ul{grid-template-columns:1fr;margin-top:28px}.sportevo-initial h1{letter-spacing:-.6px}.sportevo-initial .initial-description{font-size:16px}}
    </style>
    @if (is_file(public_path('build/manifest.json')))
      @vite('index.html')
    @endif
  </head>
  <body>
    @if (!empty($directory))
      <script id="public-directory-data" type="application/json" nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($directory, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
    @endif
    <div id="root">@if ($seo['index'] ?? false)
      <main class="sportevo-initial">
        <header><a class="initial-brand" href="/">Sport<span>Evo</span></a><nav aria-label="Explore SportEvo"><a href="/turfs">All complexes</a><a href="/how-to-book">How to book</a></nav></header>
        <h1>{{ $seo['title'] }}</h1>
        <p class="initial-description">{{ $seo['description'] }}</p>
        @foreach ($seo['details'] as $detail)<p class="initial-detail">{{ $detail }}</p>@endforeach
        @if (count($seo['links']))<ul>@foreach ($seo['links'] as $link)
          <li><a href="{{ $link['url'] }}">{{ $link['name'] }}</a><p>{{ $link['detail'] }}</p></li>
        @endforeach</ul>@endif
      </main>
    @endif</div>
    <noscript>Enable JavaScript to use SportEvo.</noscript>
    @unless (is_file(public_path('build/manifest.json')))
      <p>Build the local frontend with <code>npm run build:local</code> from the frontend directory.</p>
    @endunless
  </body>
</html>
