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
- [ ] Versioned JSON API at `/api/v1` with its own rate limits and JSON errors; the minimum supported app version is returned so old apps can ask people to update
- [ ] Sign in with email and password (the same lock-out as the website); each device gets its own token, stored only as a hash, that lapses after 90 days without use; sign out, and a list of signed-in devices that people can sign out from the website
- [ ] The same account checks as the website: verified mobile number, guardian consent for under-18s, suspended accounts stopped
- [ ] `me`: name, roles and what each role's home shows
- [ ] ★ Secure hand-off: the app opens any website page signed in, through a one-time link that works once within 60 seconds
- **Done when:** the app can sign in, know who someone is, and open the website signed in

### S16.2 · Learning, founder and mentor API
- [ ] Courses the person can take, with progress; ★ a course download (lessons, summaries, quiz questions without answers) for offline use, with a version so the app downloads only changes
- [ ] Complete a lesson or answer a quiz (marked on the server, 70% passes; answers given offline are sent when back online), with the certificate when a course is finished
- [ ] Founders: team goals with their traffic light, ventures with monthly-update status and the milestone tracker
- [ ] Mentors: upcoming sessions, teams, and milestones waiting for their recommendation
- [ ] Notifications: list, unread count, mark read
- **Done when:** a learner, founder and mentor can do their daily tasks through the API

### S16.3 · Investor API
- [ ] Pitch feed with filters and a small summary per pitch (no data-room documents)
- [ ] Portfolio with estimated values; escrow payments with the milestone tracker and what was released
- [ ] ★ Vote on a missed milestone, confirmed on the phone with fingerprint or face (the app sends that it was confirmed; the vote is audit-logged with the device)
- [ ] The investor check (category, questions, optional net worth) in the app
- [ ] Commit, sign and pay through the secure hand-off to the website
- **Done when:** an investor can follow and act on their investments from the app

### S16.4 · The app
- [ ] Expo app (iOS and Android) in `mobile/`: sign in, token in the phone's secure storage, fingerprint or face to unlock, sign out
- [ ] A home per role: learner (courses, offline), founder (goals, ventures, milestones), mentor (sessions, recommendations), investor (feed, portfolio, escrow, votes, investor check); several roles switch with tabs
- [ ] ★ Offline: courses and the pitch feed stay readable; completed lessons and quiz answers wait in a queue and are sent when back online
- [ ] ★ Data saver: no images and no video until tapped; on by default on a metered connection
- [ ] Anything not native opens the website signed in
- [ ] Accessible: screen-reader labels, text that grows with the phone's setting, touch targets at least 44 points
- **Done when:** every role can do its daily tasks on a phone, including without signal

### S16.5 · Quality and release readiness
- [ ] Mobile checks in CI: TypeScript, lint and unit tests (API client, offline queue, data saver, role homes)
- [ ] EAS build profiles (development, preview, production) and app identifiers; no secrets in the app
- [ ] Store readiness: privacy answers for both stores, screenshots list, test accounts for Apple's review, and the client's account steps
- **Done when:** the app can be built for both stores as soon as the client's accounts exist
