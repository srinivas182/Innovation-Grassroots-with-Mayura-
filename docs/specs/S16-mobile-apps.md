# Sprint 16 specification: Native mobile apps (iOS and Android), first release

**Weeks 33–34 · 5 PRs.** Review approved 8 Dec 2026 ("continue and complete sprint 16") with the recommended decisions:

1. **Technology:** React Native with Expo (TypeScript), in `mobile/` in this repository. Native screens, not a website in an app shell; it shares the platform's TypeScript habits and builds both stores from one code base with EAS.
2. **First release:** all four roles (learner, founder, mentor, investor), each with its own home. Investors follow milestones and vote in the app, confirmed with fingerprint or face. Signing a commitment letter, FICA uploads and payments open the secure web page from the app (one-time sign-in link), because the lawyer is reviewing the one-time-code signature and those flows stay in one place.
3. **Store accounts (client action, start now):** Apple Developer Program as an organisation (needs a D-U-N-S number, which can take weeks) and a Google Play developer account. Push notifications and store submission are Sprint 17.
4. **Data:** data-saver mode and offline lessons and pitches now; zero-rating deals with the networks are a later commercial decision for the client.

## Market leaders

| Leader | What their app does | Where it falls short |
|---|---|---|
| OurCrowd | Notifies investors of new deals; due diligence one tap away | Accredited investors only, commitments from $10 000 |
| Crowdcube | Portfolio and share certificates; Touch ID or passcode to confirm an investment; offline browsing of pitches | Android came years after iOS, though most investor activity was already on mobile |
| Republic Europe (Seedrs) | One-touch login, push, investor discussions and updates | Investors only: founders and mentors are not served |
| EasyEquities (South Africa) | Low-cost investing for over a million South Africans; data-free inside Capitec's app | Reviews call it web views in an app shell, and some accounts can only be managed on the website |

What we build better (★): one app for every role; native screens for the daily tasks; fingerprint or face to confirm money decisions; offline lessons and pitches and a data-saver mode for South African data costs; investors act in the app (milestone tracker, votes, investor check), not only browse; and a versioned API so S17 can add push without changing the app's foundations.

---

### S16.1 · Mobile API foundation
- [x] Versioned JSON API at `/api/v1` with its own rate limits and JSON errors; the minimum supported app version is returned so old apps can ask people to update
- [x] Sign in with email and password (the same lock-out as the website); each device gets its own token, stored only as a hash, that lapses after 90 days without use; sign out, and a list of signed-in devices that people can sign out from the website
- [x] The same account checks as the website: verified mobile number, guardian consent for under-18s, suspended accounts stopped
- [x] `me`: name, roles and what each role's home shows
- [x] ★ Secure hand-off: the app opens any website page signed in, through a one-time link that works once within 60 seconds
- **Done when:** the app can sign in, know who someone is, and open the website signed in

### S16.2 · Learning, founder and mentor API
- [x] Courses the person can take, with progress; ★ a course download (lessons, summaries, quiz questions without answers) for offline use, with a version so the app downloads only changes
- [x] Complete a lesson or answer a quiz (marked on the server, 70% passes; answers given offline are sent when back online), with the certificate when a course is finished
- [x] Founders: team goals with their traffic light, ventures with monthly-update status and the milestone tracker
- [x] Mentors: upcoming sessions, teams, and milestones waiting for their recommendation
- [x] Notifications: list, unread count, mark read
- **Done when:** a learner, founder and mentor can do their daily tasks through the API

### S16.3 · Investor API
- [x] Pitch feed with filters and a small summary per pitch (no data-room documents)
- [x] Portfolio with estimated values; escrow payments with the milestone tracker and what was released
- [x] ★ Vote on a missed milestone, confirmed on the phone with fingerprint or face (the app sends that it was confirmed; the vote is audit-logged with the device)
- [x] The investor check (category, questions, optional net worth) in the app
- [x] Commit, sign and pay through the secure hand-off to the website
- **Done when:** an investor can follow and act on their investments from the app

### S16.4 · The app
- [x] Expo app (iOS and Android) in `mobile/`: sign in, token in the phone's secure storage, fingerprint or face to unlock, sign out
- [x] A home per role: learner (courses, offline), founder (goals, ventures, milestones), mentor (sessions, recommendations), investor (feed, portfolio, escrow, votes, investor check); several roles switch with tabs
- [x] ★ Offline: courses and the pitch feed stay readable; completed lessons and quiz answers wait in a queue and are sent when back online
- [x] ★ Data saver: no images and no video until tapped; on by default on a metered connection
- [x] Anything not native opens the website signed in
- [x] Accessible: screen-reader labels, text that grows with the phone's setting, touch targets at least 44 points
- **Done when:** every role can do its daily tasks on a phone, including without signal

### S16.5 · Quality and release readiness
- [x] Mobile checks in CI: TypeScript, lint and unit tests (API client, offline queue, data saver, role homes)
- [x] EAS build profiles (development, preview, production) and app identifiers; no secrets in the app
- [x] Store readiness: privacy answers for both stores, screenshots list, test accounts for Apple's review, and the client's account steps
- **Done when:** the app can be built for both stores as soon as the client's accounts exist

## Verification (8 Dec 2026)

Every item above was checked against the merged code (#72, #73, #74, #77 and #76; #75 was merged into its stacked base by mistake and reopened as #77):

- S16.1: `routes/api.php` (`/api/v1`, `ApiGuards` for the minimum app version and module switches, JSON errors), `AuthController` (the website's lock-out), `DeviceToken` (SHA-256 hash only, 90 idle days, revocable), `AuthenticateDevice` (verified mobile, guardian consent, suspension), `MeController` (homes and counts), `HandoffController` (one use within 60 seconds, paths on this site only), Settings → Signed-in phones (`MobileApiTest`).
- S16.2: `LearningController` (courses the person may take, ETag course download without quiz answers, server-side marking and offline answers), `FounderController`, `MentorController` (including recommending), `NotificationController` and the shared low-data setting (`DailyApiTest`).
- S16.3: `InvestorController` (feed, pitch, portfolio with estimates, escrow tracker, votes that require the phone's confirmation and are logged with the device, the investor check through `InvestorProtection::submit`); committing, signing and paying open the website (`InvestorApiTest`).
- S16.4: the Expo app in `mobile/` (secure token storage, fingerprint or face lock, tabs per home, offline cache and queue, data saver, hand-off, screen-reader labels and 44-point targets); unit tests for the client, cache, queue, data saver, homes and tracker; both platforms bundle.
- S16.5: the `mobile` CI job (audit, types, lint, format, Jest, both bundles), `eas.json` profiles, `mobile/README.md` and `docs/mobile/store-readiness.md`.

Note for the lawyer: a vote is "confirmed" by the phone's own fingerprint, face or passcode check, which the server cannot see; the server records that the app confirmed it and from which signed-in phone. Commitment letters are still signed only with the one-time code on the website.

