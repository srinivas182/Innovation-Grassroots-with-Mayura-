# Grassroots Enterprise app (iOS and Android)

Expo SDK 58, React Native 0.88, TypeScript and Expo Router. It talks only to the platform's `/api/v1` (see `routes/api.php`); anything not built natively opens the website signed in through a one-time link.

## Run it

```bash
cd mobile
npm ci
EXPO_PUBLIC_API_URL=http://192.168.0.10:8000 npx expo start   # your machine's address, so a phone can reach `php artisan serve --host=0.0.0.0`
```

The app uses native modules (secure storage, fingerprint and face, the browser), so use a development build rather than Expo Go: `npx eas-cli@latest build --profile development`.

## Checks (also run in CI)

```bash
npx tsc --noEmit
npx eslint src __tests__ --max-warnings=0
npm run format:check
npx jest
CI=1 npx expo export --platform android   # and --platform ios: proves both bundle
```

## How it is built

- `src/lib/api.ts`: the API client (token, app version, JSON errors, offline detection).
- `src/lib/cache.ts`: every screen keeps its last copy on the phone; courses use the server's version (ETag).
- `src/lib/queue.ts`: lessons and quizzes finished offline are sent in order when the phone reconnects.
- `src/lib/dataSaver.ts`: no video until tapped on mobile data, or always, or never; shared with the website's low-data setting.
- `src/lib/homes.ts`: one tab per role home.
- `src/lib/session.tsx`: sign-in, the fingerprint or face lock, the connection and the queue.
- `src/app/`: the screens (Expo Router; every file is a screen).

## Builds

`eas.json` has three profiles: `development` (internal, with the dev client), `preview` (internal APK and iOS ad-hoc for testers) and `production` (store builds, version numbers kept by EAS). Each sets `EXPO_PUBLIC_API_URL`; nothing secret is in the app. Store readiness: [docs/mobile/store-readiness.md](../docs/mobile/store-readiness.md). Push, testing and submission: [docs/mobile/release.md](../docs/mobile/release.md).
