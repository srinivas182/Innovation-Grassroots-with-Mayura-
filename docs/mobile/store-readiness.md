# Mobile app: store readiness (Sprint 16)

The app can be built for both stores as soon as the client's developer accounts exist. Push credentials, testing builds and submission steps: [release.md](release.md).

## Client actions (start now)

| Step | Who | Notes |
|---|---|---|
| D-U-N-S number for the company | Client | Free from Dun & Bradstreet; Apple needs it for an organisation account and it can take a few weeks |
| Apple Developer Program, as an organisation | Client | USD 99 a year; invite our team as "App Manager" |
| Google Play developer account, as an organisation | Client | Once-off USD 25; Google verifies the organisation; invite our team as admin |
| Expo account for builds | Us, owned by the client | Free tier is enough to start; the client owns the account |
| Confirm the app identifier | Client | Proposed `za.co.grassrootsenterprise.app` for both stores; it cannot change after the first release |
| App name, icon, colours | Client | "Grassroots Enterprise"; the icon is a placeholder until the brand files arrive |
| Privacy policy and support URLs | Client and lawyer | Both stores require them; the website's POPIA policy can be used |
| Firebase project for Android push | Client (we can set it up in their Google account) | Needed for push on Android; see release.md |

## Store questionnaires (our answers)

**Apple App Privacy / Google Data safety.** Data linked to the person: name, email and phone number (account); financial information (investments, escrow payments, net worth if they give it); user content (evidence text, quiz answers); identifiers (user ID). Used for app functionality and account management only. No tracking, no advertising, no data sold. Data is encrypted in transit (HTTPS) and the sign-in token is kept in the phone's secure storage. People can delete their account in the app (Settings → Delete my account) and on the website (Support → POPIA request).

**Encryption.** Only standard HTTPS: `usesNonExemptEncryption` is false.

**Face ID.** "Use Face ID to unlock the app and to confirm investment votes."

**Financial apps.** Google Play's financial-services declaration: the app shows investments made through licensed partners and does not take deposits itself; payments open the escrow partner's own checkout. Have the partner agreements ready in case Google asks.

**Age rating.** 13+ with parental consent handled by the platform (under-18s wait for guardian consent before they can sign in). Investing screens appear only for verified investors.

## For Apple's review

- A test account for each role (learner, founder, mentor, investor) on staging, with demo data, in the review notes.
- Explain that commitments are signed and paid on the website through a secure link, and that money is held by a licensed escrow partner (so this is not an in-app purchase).

## Screenshots (per store)

Learn (course list and an offline lesson), Ventures (milestone tracker), Mentoring (sessions), Investing (feed, escrow tracker with a vote), Inbox with data saver. iPhone 6.9" and 6.5", iPad 13", and Android phone sizes.

## Before each release

1. `npm ci && npx jest && npx tsc --noEmit` in `mobile/`.
2. Raise `version` in `app.json` for a store release.
3. If the API changed in a way old apps cannot handle, raise `MOBILE_MINIMUM_VERSION` on the server after the new app is live in both stores.
4. `npx eas-cli@latest build --profile production --platform all`.
