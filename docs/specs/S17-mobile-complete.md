# Sprint 17 specification: Mobile apps complete, push notifications, store submission

**Weeks 35–36 · 4 PRs.** Review approved 8 Dec 2026 ("continue with ur recommendations") with the recommended decisions:

1. **Push service:** Expo's push service (one integration for Apple and Google, free). It needs the client's Firebase project for Android and an Apple push key, both uploaded to the client's Expo account.
2. **What is pushed:** urgent money and vote alerts are always pushed; everything else follows each person's notification settings, where push is now a channel next to email, SMS and WhatsApp. Quiet hours move to 21:00–07:00, and urgent money alerts still come through by push during them.
3. **Release timing:** the pilot cohort tests through TestFlight and Google Play internal testing in this sprint; public listing happens at the Sprint 18 launch.
4. **Store accounts:** submission can only run once the client's Apple, Google and Expo accounts exist; everything else is ready before then.

## Market leaders

| Leader | What their notifications do | Where they fall short |
|---|---|---|
| Crowdcube | A push each time a new pitch goes live; offline browsing | Alerts are about selling new deals, not about decisions on money already invested |
| OurCrowd | Pushes new deal launches and major portfolio updates | Same: marketing first; nothing asks the investor to act on their own money |
| Republic Europe (Seedrs) | Push, discussions and updates | Investors only; founders and mentors get nothing |

What we build better (★): push for decisions first (votes, milestone decisions, money due, sessions, late updates); one set of preferences across push, email, SMS and WhatsApp with quiet hours; push first and WhatsApp only when no phone received it, so urgent alerts cost less and still arrive; a tap opens the right screen; account deletion inside the app (Apple requires it); and testing with the pilot cohort before public listing.

---

### S17.1 · Push delivery
- [x] The app registers each phone for push; signing out or the phone uninstalling the app stops it
- [x] Push is a notification channel (Expo push service, with a fake driver for tests); each push carries the screen to open
- [x] ★ Urgent alerts go by push first and by WhatsApp only when no phone took the push (safeguarding alerts always go by WhatsApp too)
- **Done when:** a notification reaches every signed-in phone that allows push, and urgent alerts are never lost

### S17.2 · Preferences and quiet hours
- [x] Push is in the notification settings on the website and in the app, per category; the defaults add push to every category
- [x] Quiet hours 21:00–07:00: email, SMS, WhatsApp and push wait until 07:00, except safeguarding alerts and urgent money alerts by push
- [x] The app reads and changes the same settings
- **Done when:** people control push the same way everywhere, and nights are quiet

### S17.3 · The app, complete
- [x] Asks for push permission after sign-in with a plain explanation, and registers the phone; a setting to turn push off for this phone
- [x] ★ Tapping a notification opens the matching screen (payment and vote, milestone review, pitch, course, ventures) or the website
- [x] Notification settings screen (categories × channels, quiet hours)
- [x] ★ Delete my account from the app, through the platform's POPIA deletion request
- **Done when:** a notification leads straight to the action, and the app meets Apple's account-deletion rule

### S17.4 · Testing and store submission readiness
- [x] EAS submit profiles for TestFlight and Google Play internal testing; push credentials steps documented
- [x] ★ Admin → App testing: the TestFlight and Play testing links, and inviting the pilot cohort (and staff) to test in one step
- [x] Store listing text, release notes and the submission checklist
- **Done when:** the first build can go to testers the day the client's accounts exist

## Verification (8 Dec 2026)

Every item above was checked against the merged code (#79 to #82):

- S17.1: `PUT /api/v1/push` and `DeviceToken::pushTargets` (signed out, idle or uninstalled phones stop), `PushGateway` with the Expo driver and a fake, push as a `Notifier` channel carrying the path, urgent alerts pushed first with WhatsApp only when no phone took the push, safeguarding always by WhatsApp (`PushTest`).
- S17.2: `NotificationSettings` shared by Settings → Notifications and `/api/v1/me/notification-settings`, push in every category's defaults, quiet hours 21:00–07:00 with held alerts sent at 07:00 and urgent money alerts still pushed (`NotificationPreferencesTest`).
- S17.3: the push explanation and permission, the push address kept current, `targetFor` for taps (`links.test.ts`), the app's settings screen, and Delete my account through the POPIA deletion request (`AccountDeletionTest`); both platforms bundle in CI.
- S17.4: Admin → App testing and `/app` (`AppTestingTest`), EAS `testing` and `submit` profiles, `docs/mobile/release.md` with push credentials, test and production submission, the listing draft and the release checklist.

Store submission itself waits for the client's Apple, Google, Expo and Firebase accounts (decision 4).

