# Google and Facebook sign-in

The buttons appear on the login and sign-up pages only after the keys are set. Each provider needs an app that belongs to the client.

## Google
1. Go to Google Cloud Console → APIs & Services → **OAuth consent screen**. Choose External, enter the app name "Grassroots Enterprise", a support email, and the logo, privacy and terms links (`/privacy`, `/terms`).
2. Go to **Credentials → Create credentials → OAuth client ID** and choose type **Web application**.
   - Authorised redirect URI: `https://grassrootsenterprise.co.za/auth/google/callback`
3. Copy the client ID and secret into the server settings:
   ```
   GOOGLE_CLIENT_ID=...
   GOOGLE_CLIENT_SECRET=...
   ```

## Facebook
1. Go to developers.facebook.com → **Create app**, choose "Authenticate and request data from users with Facebook Login", and add the **Facebook Login** product.
2. In Facebook Login → Settings, set the valid OAuth redirect URI to `https://grassrootsenterprise.co.za/auth/facebook/callback`.
3. In App settings → Basic, add the privacy policy URL (`/privacy`), the terms URL and the app icon, then switch the app to **Live**.
4. Copy the App ID and App secret:
   ```
   FACEBOOK_CLIENT_ID=...
   FACEBOOK_CLIENT_SECRET=...
   ```

## Apply
- **Docker test server:** add the lines to `~/grassroots/docker/.env.test`, then run `scripts/deploy/docker.sh update` (or restart the stack).
- **VPS:** add the lines to `/srv/grassroots/shared/.env`, then deploy.

## How accounts are matched
- A provider account already connected to a person signs that person in. The two-step code still applies to roles that need it.
- An email that already has an account is **never connected automatically**. The person logs in with their password, then chooses Settings → Security → Connect.
- A new email continues to sign-up with the name and email filled in, and the provider is connected when the account is created.
