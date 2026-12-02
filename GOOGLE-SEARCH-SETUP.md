# Google Search setup

Prepared 2 November 2026. SEO improvements are local until the next coordinated deployment. The owner supplied Google's HTML verification file `googlea4f684d707a64533.html`; its exact public route is prepared. Google ownership verification and sitemap submission have not been completed.

## Automated in the application

- `/sitemap.xml` reflects approved complexes with active fields and now includes their public field pages. Unapproved/archived listings are omitted. Login/signup pages are omitted because they are blocked from crawling. Listing last-modified dates use actual record timestamps; static pages omit dates rather than pretending to change on every request.
- `/robots.txt` advertises the sitemap so crawlers can discover it automatically. No discontinued sitemap-ping endpoint or inappropriate Google Indexing API is used.
- Public home, directory, booking-guide, complex and field routes include useful text, ordinary links, canonical URLs, description and Open Graph metadata in the original HTML, before React loads. This is a server-rendered public summary, not full React SSR. It is shown identically to browsers and crawlers, and React replaces it with the interactive page. Approved public information only; no customer identity, private contact, payment or booking records.
- Unapproved, archived or mismatched listing URLs return HTTP 404 with noindex. Private/auth pages include noindex metadata. The canonical URL uses configured APP_URL and excludes tracking query parameters.
- The server marks its metadata for React Helmet management; SPA navigation replaces metadata instead of leaving duplicate titles or stale noindex tags. Client Seo always supplies the current robots policy.
- Optional `GOOGLE_SITE_VERIFICATION` is rendered as a public HTML verification meta tag. No Google client secret, password or billing is required for this tag.

## One-time Google account step

No Google Search Console or Hostinger account is connected to the agent. Do not send account passwords, one-time codes, session cookies or OAuth secrets in chat.

1. Sign into https://search.google.com/search-console in your own browser.
2. Add **URL-prefix** `https://sportevo.games/`.
3. Select **HTML tag** verification and copy its public `google-site-verification` meta tag. Its content value can be added to private production configuration as `GOOGLE_SITE_VERIFICATION` and rendered by the site. The token is intended to be public; keep the tag installed after verification.
4. After deployment, click **Verify** in Search Console.
5. In **Sitemaps**, submit `https://sportevo.games/sitemap.xml` once. Google can then revisit the dynamic sitemap as listings change; individual new approved listings do not need a manual submission.

For a Domain property covering subdomains/protocols, choose DNS TXT verification instead. Only add the exact record Google provides; keep mail/DNS records intact. The HTML method above applies to the URL-prefix property only.

Indexing and search position remain Google's decisions. These improvements neither promise immediate inclusion nor rank SportEvo for every search. The Indexing API is for eligible job/livestream pages, not general sports listings.

## Checks

The 207-test backend suite passed (1,990 assertions). The final five targeted SEO tests passed (30 assertions), including the added exact verification-file/no-redirect check, initial public HTML, contact privacy, approved/archived/mismatched visibility, escaping, canonical URLs, field coverage and stable lastmod. Chromium and WebKit passed no-JavaScript content and metadata uniqueness/private-to-public SPA transitions. A browser check caught stale duplicate robots tags; removing server tags at React boot and always setting the client robots policy resolved it. No verification or ranking success is claimed without confirmation from Search Console.

Official references: https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap and https://support.google.com/webmasters/answer/9008080.

## Soft 404 follow-up, 2 November

Local visual follow-up: the server summary previously flashed as plain text before React loaded. Its critical styles now live inline in the document head and are scoped to `.sportevo-initial`, with a green/coral header, readable responsive heading, navigation and complex cards. The real public content and links remain visible to all visitors and crawlers; it is not hidden or replaced with a crawler-only page. Six targeted SEO tests (47 assertions) still pass. Chromium checks at 390/1440 confirm styling and no overflow even when JavaScript and bundled CSS are unavailable. WebKit could not open a page during this check (browser closed); that particular visual check remains unverified. This visual follow-up has not yet been uploaded.

The owner's Search Console screenshots confirm verification, sitemap Success with ten discovered URLs, homepage already indexed and a new crawl request accepted. `/turfs` was rejected in a live test as Soft 404. Public HTTP checks returned 200, correct canonical and index/follow; those checks alone did not prove Google could render the directory.

The app's robots.txt blocked all `/api/` resources. React replaced the server summary and fetched `/api/turfs`, leaving the directory dependent on a crawler-blocked resource. This is a concrete rendering weakness consistent with Google's result; the exact Google-rendered content has not been inspected.

The repair adds specific robots Allow rules for the public directory, sports catalogue, featured list and each approved complex's public detail/slot reads. Account/admin APIs remain disallowed and all API authentication/ownership rules remain enforced. Robots cache lifetime is five minutes; Google may retain its own cached policy longer.

The unfiltered `/turfs` page also embeds its first page of approved listings as escaped JSON for React's initial render. Explicit public columns include names, locations, field sports/rates, photos and public review aggregates. Email, phone, receiving number, manager identifiers, booking and private payment data are excluded. The payload is not a hidden crawler-only page: all visitors receive the same snapshot and it renders the normal cards. Background refresh still gets current data. A failed request retains these real cards with a refresh notice. Snapshot matching includes pathname/query so a filtered search cannot reuse unrelated initial results.

Six targeted SEO tests passed (47 assertions), including public payload privacy and robots exceptions. Chromium and WebKit simulate all APIs unavailable and check cards survive React boot, failed refresh, phone overflow and filtered-search isolation. Publishing a repair does not itself establish that Google has removed Soft 404; retest after activation and request indexing once Google reports the page eligible.
