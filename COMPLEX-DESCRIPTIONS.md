# Complex descriptions and facilities

Implemented locally on 4 November 2026. Not yet published.

Owners can enter two separate kinds of information at registration and later through the **Description & facilities** popup, opened from the owner management dashboard or field schedule. The editor has been removed from Profile:

- One optional description box (5,000 characters) accepts Bangla, English or mixed text. The backend detects Bengali script and automatically queues English translation for Bangla/mixed text. English-only text needs no translation. Visitors select the version with the navbar language menu.
- Selected available facilities. Defaults are choices, not automatically claimed amenities: Parking, Changing Room, Gallery, Washroom, Drinking water, Floodlights, Seating area, Cafeteria, Prayer room and First aid.
- **+ Add facility** accepts additional Bangla/English labels, up to 30 selected facilities and 80 characters per name. Existing entries can be unchecked. Default labels are localized; custom labels remain as entered.

Approved public complex and field pages display an About this complex card and facilities. The current language selects the corresponding description, with the original used when translation is unavailable. Automatic English is labelled as translated. All user text renders as plain escaped text. Public initial HTML includes the description and facilities for search visibility; other listing/bootstrap payloads are unchanged.

## Free automatic English translation

The owner requested automatic translation without billing. The default provider is **MyMemory**: no card, API key or paid account is required. Its anonymous quota is currently 5,000 characters/day, shared according to provider policies (hosting IP usage can affect availability). This is a limited external service, not unlimited or guaranteed translation. No `set`/translation-contribution API is called, and no user email, phone, payment data, credentials or end-user IP is sent. Only public description text and language pair are sent to its HTTPS GET API. The form explains external processing. There is no separate English box or translation checkbox in the owner interface.

Saving Bangla queues encrypted jobs after the write commits. Each job translates at most 480 UTF-8 bytes, preferring word boundaries, and queues the next segment. This respects the provider's 500-byte request limit and keeps each job shorter than the existing mail-worker timeout. Completed segments are cached for seven days; English is published only when all segments finish. Jobs check the current source and automatic-translation setting, so edits/manual overrides cannot be overwritten by an old job. There are three attempts with delayed retries, safe generic errors, and an owner retry action. Archived complexes are skipped.

If quota or provider availability prevents translation, Bangla stays saved and visible. Owners can retry. Saving an unchanged original preserves completed translation. Replacing the source clears stale English; replacing Bangla with English or clearing the box removes obsolete versions. Legacy separate-field API inputs remain compatible. Existing receiving accounts, prices, quotes and booking/payment workflows are unchanged.

`DESCRIPTION_TRANSLATION_PROVIDER` defaults to `mymemory`; no environment changes are needed for that provider. The earlier optional Google Cloud path remains explicitly selectable as `google` and requires private `GOOGLE_TRANSLATE_API_KEY`, enabled Cloud Translation API and billing; it is not the chosen/default service and is not used automatically as fallback.

References: [MyMemory API](https://mymemory.translated.net/doc/spec.php), [free usage limits](https://mymemory.translated.net/doc/usagelimits.php), [terms](https://mymemory.translated.net/terms-and-conditions).

## Deployment and validation

The additive migration is `2026_11_04_000001_add_complex_descriptions_and_facilities.php`. The coordinated Hostinger helper applies it before caching/switching public assets. Frontend-only upload is insufficient. Existing encryption keys and private configuration must remain intact. The existing database queue worker handles translation; no persistent extra service is installed.

The subsequent popup change uses a native modal dialog on phones and desktops, with a scrollable form, body scroll lock, Close/Escape/backdrop dismissal and focus restored to its trigger. Saving/retrying keeps feedback inside the popup and prevents dismissal while the request is active. Public About cards and the registration form are unchanged. No additional backend or schema change is required for the popup itself.

The backend suite passed **217 tests / 2,118 assertions**. Tests cover validation and duplicate facility names, ownership, optional/manual descriptions, missing credentials for the optional Google path, queued registration, mocked translation success/failure, stale/manual edit protection, no private fields sent, and free-provider long Unicode segmentation. A live translation of an invented Bangla sentence returned a correct English result without a key; real owner descriptions were not used in that external check. Chromium/WebKit browser fixtures passed for owner editing, Bangla custom facilities, language fallback and 390/1440 layouts with light/dark themes. Build and lint pass with existing warnings.

## Homepage search shortcut

**Find a field** now targets `#complex-search`, the actual homepage form below the sports showcase, instead of the earlier `#complexes` section heading. It stays on `/`, scrolls below the sticky navbar, focuses the search input and respects reduced-motion preference. Directory navigation and the owner's login destination remain unchanged.
