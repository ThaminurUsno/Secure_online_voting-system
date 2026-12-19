# Google sign-in with OAuth

The application supports both Firebase Google sign-in and a server-side Google OAuth 2.0 authorization-code flow. OAuth uses
`state`, `nonce`, and PKCE, and does not require Composer packages. It can be enabled independently of Firebase.

## Configure Google Cloud

1. In [Google Cloud Console](https://console.cloud.google.com/), create or select a project and configure the OAuth consent
   screen. Add test-user Gmail addresses while the consent screen is in testing.
2. Create an OAuth client ID with application type **Web application**.
3. Add the exact callback URL under **Authorized redirect URIs**. For the default XAMPP install, use
   `http://localhost/cse327_voting/google_callback.php`. Include the actual host, port, path, and HTTPS scheme used by the app.
4. Copy the client ID and secret into `config/config.local.php`:

   ```php
   define('GOOGLE_CLIENT_ID', 'your-client-id.apps.googleusercontent.com');
   define('GOOGLE_CLIENT_SECRET', 'your-client-secret');
   ```

   The callback URI is detected from `APP_URL`. If it differs from the URI registered with Google, define
   `GOOGLE_REDIRECT_URI` to the exact registered URL.

## Database setup

Run `sql/migrations/001_add_google_signin.sql` once against an existing `cse327_voting` database. A fresh import of
`sql/cse327_voting.sql` already includes the `google_id` column and its unique index.

## Account behavior

- Google confirms the email address before the app uses it.
- Existing accounts with the same verified email can be linked to the Google identity.
- New users still provide their full name, National ID, and constituency; Google sign-in does not bypass voter eligibility data.
- Google-only accounts receive an unguessable generated password hash and can only authenticate through Google.
- Firebase and OAuth identities use separate session state; choosing one flow cannot complete the other flow's pending signup.

The OAuth callback exchanges the one-time authorization code from the server over TLS, validates the ID-token issuer,
audience, expiry, nonce, subject, and verified email, then discards the one-time state. Do not disable TLS certificate
verification.

Run `php tests/test_google_oauth.php` for offline tests of the authorization URL, state, PKCE, callback, and claim checks.
