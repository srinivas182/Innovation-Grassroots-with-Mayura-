# Mobile app: push, testing and store submission (Sprint 17)

## 1. Push credentials (once, with the client's accounts)

1. `cd mobile && npx eas-cli@latest init` with the client's Expo account: this writes the project ID into `app.json` (`extra.eas.projectId`), which push needs.
2. **Android (Firebase Cloud Messaging):** create a Firebase project for `za.co.grassrootsenterprise.app`, add an Android app, download `google-services.json` into `mobile/` and set `"android.googleServicesFile": "./google-services.json"` in `app.json`. In Firebase → Project settings → Service accounts, create a key and upload it in the Expo dashboard → Credentials → Android → FCM V1.
3. **iOS (Apple push):** `npx eas-cli@latest credentials` → iOS → Push notifications → create the key (EAS can create it in the client's Apple account).
4. **Server:** set `INTEGRATION_PUSH_DRIVER=expo`. If the Expo project turns on "enhanced push security", also set `EXPO_ACCESS_TOKEN`.
5. Check: sign in on a test phone, allow notifications, then in Admin → App testing the "Phones with notifications" count goes up; send yourself a notification (for example a support reply) and tap it.

## 2. Test builds for the pilot cohort (decision 3)

```bash
cd mobile
npx eas-cli@latest build --profile testing --platform all
npx eas-cli@latest submit --profile testing --platform ios       # to TestFlight
npx eas-cli@latest submit --profile testing --platform android   # to Play internal testing
```

- Fill in `ascAppId` and `appleTeamId` in `eas.json` once the app exists in App Store Connect, and put the Play service-account key at `mobile/secrets/play-service-account.json` (never committed).
- App Store Connect → TestFlight: add an external testing group, turn on the public link, and submit the build for beta review (usually a day).
- Play Console → Testing → Internal testing: create the tester list or use the opt-in link.
- Admin → App testing: paste both links, add a note on what to try, and press "Invite the pilot cohort and staff". Testers see the install steps at `/app`; problems go through "Report a problem" like the rest of acceptance testing.

## 3. Public listing (Sprint 18 launch)

```bash
npx eas-cli@latest build --profile production --platform all
npx eas-cli@latest submit --profile production --platform all
```

Android is submitted as a draft to the production track so it is published at launch, not before. On iOS, choose "Manually release this version".

## Store listing (draft for the client to approve)

- **Name:** Grassroots Enterprise
- **Subtitle (iOS, 30 characters):** Learn, build and invest in SA
- **Short description (Android, 80 characters):** Courses, mentors and milestone-based investing for South African founders.
- **Description:** Grassroots Enterprise brings South Africa's young founders, mentors and investors together. Learn with short courses that work offline and on little data. Founders track their goals, monthly updates and milestones. Mentors see their sessions and recommend milestone releases. Investors follow their investments in licensed escrow, see each milestone, and vote when one is missed. Money is held by licensed partners; signing and paying happen on the secure website.
- **Category:** Education (primary), Finance (secondary). **Keywords:** startups, mentorship, angel investing, South Africa, entrepreneurship, courses.
- **What's new (1.0):** The first release: offline learning, founder and mentor homes, investor milestone tracking and votes, and notifications for what needs you.

## Release checklist

1. Spec items for the release are ticked; CI (including the `mobile` job) is green on main.
2. `version` raised in `mobile/app.json`; release notes written.
3. A testing build has been through the pilot cohort with no open blocker or major problem in Admin → Acceptance testing.
4. Privacy answers in both stores match `store-readiness.md`; account deletion works from the app (Settings → Delete my account).
5. If old apps must stop, raise `MOBILE_MINIMUM_VERSION` only after the new version is live in both stores.
