# Navbar notifications and owner management guide

## Role-specific notification wording — 4 November 2026

Local update, not yet published. New booking notifications follow the owner's handwritten workflow:

| Stage | Customer | Owner |
| --- | --- | --- |
| Booking requested | Booking request sent | New booking request |
| Accepted with required advance | Booking accepted; Advance payment required | Advance payment requested |
| Rejected | Booking rejected | Booking rejected |
| Customer submits a reference | Advance payment sent | Payment reference received |
| Owner verifies receipt (including direct confirmation) | Booking confirmed | Advance payment received; Booking confirmed |
| Advance waived or not required | Booking confirmed | Booking confirmed |

The customer payment-sent notice explains that the reference was delivered and receipt remains unverified. The owner reference notice instructs them to check their receiving account before confirming. Submitting a reference does not mark money received or confirm the booking. Waiver never creates a money-received notice. Rejected references say Payment reference needs correction; cancellation, completion and all existing support/moderation notifications remain intact. Admin/superadmin notifications continue for oversight. Multiple notices for acceptance/advance and verified receipt/confirmation are intentional and follow the distinct steps.

New explanatory messages appear in the navbar dropdown and use English/Bangla translations. Existing stored notification history/read states remain unchanged. No schema, credentials, payment rules, booking quotes or email behavior changes are required. Five targeted notification tests passed with 98 assertions, exercising real accept/reference/confirm/waive/reject endpoints, transaction/privacy rules and repeated-confirmation rejection. The full backend suite passed: **211 tests / 2,062 assertions**. Frontend build and lint passed (existing warnings). Chromium and WebKit checked all four roles at 320/390/1440, English/Bangla, dark/light, translated event labels and dropdown overflow; Bangla light-mode rendering was visually inspected.

Implemented locally on 2 November 2026. Not yet deployed to Hostinger.

Every signed-in role sees a navbar bell on desktop and phones. It shows the unread count and a dropdown of the latest 30 notifications. Clicking a notification marks it read and opens its relevant booking, schedule, support or administrative area. Mark all as read persists across sessions and devices. Escape and outside clicks dismiss the dropdown. New updates are fetched on opening and every 30 seconds while visible; polling does not renew the 45-minute idle session. This is an in-app inbox, not browser push or a WebSocket service.

Notifications begin with events occurring after activation; old activity is not retrospectively presented as new. Read state is stored on the server. The interface is English/Bangla and supports light/dark themes.

## Events and access

- Booking requests, acceptance, final confirmation, rejection, cancellation and completion: customer, owning manager and platform staff. An accepted booking awaiting advance is labelled accepted, not confirmed. Advance receipt/reference/status changes also notify these accounts.
- Cancellation requests and owner/commission decisions: related customer, owner and staff.
- Support reports and replies/status changes: reporter and staff. Contact messages/complaints: staff only. There is no new direct-message channel or automatic forwarding of private platform complaints to venue owners.
- Customer reviews: owning manager and staff.
- Complex registration/approval decisions: owner and staff.
- Featured-placement requests/payment references/decisions: owner and staff.

Notifications contain a translated event key, reference, status where applicable and internal destination. Customer contact information, complaint contents and payment numbers/references are not copied into notifications. Payloads are encrypted at rest with the existing application key. Creation follows Eloquent model events and participates in the originating transaction; rollback discards its notifications. Direct SQL updates do not emit model events. Unrelated model saves do not generate new notifications.

GET `/api/notifications` returns only the authenticated account's latest items and total unread count. POST `/api/notifications/{id}/read` checks ownership; POST `/api/notifications/read` acknowledges all that account's unread items. Guest access is denied. An account cannot acknowledge another account's notification.

## Owner guide

The owner navbar links to `/how-to-manage`. Owners opening `/how-to-book` are redirected there. Guests/customers retain the booking guide. The management guide is owner-only and has eleven selectable bilingual steps:

1. Register a complex and request approval.
2. Add/edit fields, sports, photos and optional team sizes.
3. Set per-slot/hourly and peak pricing.
4. Generate slots, including peak-only and midnight ranges.
5. Edit free slots, mark unavailable/offline booked and delete eligible unused slots.
6. Configure receiving accounts, advance amount and payment deadline.
7. Accept/reject requests and understand when the advance timer starts.
8. Verify actual receipt, review references, confirm or waive advances, and understand expiry.
9. Decide cancellations and distinguish customer refunds from commission reversal.
10. Complete eligible bookings and check commission/settings/reviews.
11. Use notifications, seek support and request featured promotion.

Previous/continue buttons, a reviewed-step progress indicator, links to the actual tools and a four-choice practice scenario make the guide interactive. Practice never calls booking/payment mutation endpoints. Guide progress lasts for the current mounted page; notification read state is permanent until the records are removed.

## Deployment and validation

New migration: `2026_11_02_000003_create_account_notifications.php`. The coordinated `scripts/update-hostinger-maps-auth.ps1` now applies it. Deploy this migration, observer/controller/model/provider/routes and frontend together. No new environment secrets or external services are required. A frontend-only upload is insufficient. Keep existing records, encryption keys and stored booking terms.

Backend suite: **203 tests / 1,963 assertions passed**, including recipient isolation, encrypted payloads, accepted-versus-confirmed labels, cancellation events, acknowledgement persistence, cross-account denial and rollback behavior. Frontend build passed after the machine recovered from temporary memory pressure; existing large 3D chunk warning remains. Chromium and WebKit passed for all four roles at 320/390/1440 pixels: navbar overflow, notification dropdown bounds/read/navigation, eleven selectable guide steps, Bangla content, practice scenario and Escape/focus return. Light-mode Bangla rendering was visually inspected. Browser fixtures use mocked APIs and do not create real bookings or send mail.
