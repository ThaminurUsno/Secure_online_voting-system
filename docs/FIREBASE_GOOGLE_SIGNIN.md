# Google sign-in with Firebase: setup guide

The code is already in place. Until you add your Firebase project's details, the "Continue with Google" buttons stay hidden
and the app works as before.

## How it works

1. A voter clicks **Continue with Google** on the Sign in tab or **Register with Google** on the Register tab.
2. The Firebase JavaScript SDK (`assets/js/google-auth.js`) opens Google's account picker in a popup.
3. Firebase returns an **ID token**, a JWT signed by Google. The page posts it to `index.php` (`action=login_google`) with the
   usual CSRF token.
4. PHP checks the token in `classes/services/FirebaseTokenVerifier.php`:
   - the RS256 signature against Google's public certificates (downloaded once and cached in `storage/run/`)
   - `aud` is your project ID and `iss` is `https://securetoken.google.com/<project-id>`
   - `exp`, `iat` and `auth_time`: the Google sign-in must be under 5 minutes old
   - the provider is `google.com` and `email_verified` is `true`
5. `AuthController::loginWithGoogle()` then:
   - **Email already registered**: signs the person in. Their account becomes email-verified, because Google has already
     proved they own the address, so they skip the OTP step. Banned users still go to the appeal page.
   - **New email**: keeps the verified Google identity in the session for 15 minutes and shows **Finish your voter account**.
     Google does not know the person's National ID or constituency, so they still fill those in. The account is created
     verified, with no usable password: it signs in with Google only.
6. Every step writes to the activity log and the audit trail just like a password sign-in. Rejected tokens count as failed
   sign-ins for rate limiting.

The administrator sign-in does not change. It stays a username and password from `config.php`.

## Step 1. Create a Firebase project

1. Go to <https://console.firebase.google.com> and sign in with a Google account.
2. Click **Create a project** (or **Add project**).
3. Enter a name such as `cse327-voting`. Firebase shows the **Project ID** under the name (for example `cse327-voting-1a2b3`).
   Write it down.
4. Google Analytics is not needed. Turn it off and click **Create project**, then **Continue**.

## Step 2. Turn on the Google sign-in method

1. In the left menu, open **Build > Authentication** and click **Get started**.
2. Open the **Sign-in method** tab and click **Google**.
3. Switch **Enable** on.
4. Choose a **Project support email** (your own address). Google shows it on the consent screen.
5. Click **Save**.

## Step 3. Authorise the addresses you will use

1. Still in **Authentication**, open **Settings > Authorized domains**.
2. `localhost` is in the list by default, so `http://localhost/cse327_voting/` works with nothing more to do.
3. If you open the site any other way, click **Add domain** and add that host. Examples: `127.0.0.1`, your LAN IP for a demo
   on another machine, or a real domain. Enter the host only, with no `http://`, port or path.

If you skip this step, the page says "This address is not authorised for Google sign-in".

## Step 4. Register a web app and copy its config

1. Click the gear icon next to **Project overview**, then **Project settings**.
2. Under **Your apps**, click the **Web** icon (`</>`).
3. Give it a nickname such as `voting-web`. Leave **Firebase Hosting** unticked, then click **Register app**.
4. Firebase shows a `firebaseConfig` object like this one:

   ```js
   const firebaseConfig = {
     apiKey: "AIzaSyD...",
     authDomain: "cse327-voting-1a2b3.firebaseapp.com",
     projectId: "cse327-voting-1a2b3",
     storageBucket: "...",
     messagingSenderId: "...",
     appId: "1:1234567890:web:abc123def456"
   };
   ```

   You need `apiKey`, `authDomain`, `projectId` and `appId`. Skip the "Add Firebase SDK" npm instructions: the project
   loads the SDK from Google's CDN.

The web `apiKey` is not a secret, because every browser that opens the page can see it. Security comes from the server
checking the signed token. Even so, keep it in `config.local.php`, which git ignores, like the other settings.

## Step 5. Put the values in `config/config.local.php`

1. If `config/config.local.php` does not exist, copy `config/config.local.php.example` to that name.
2. Add these lines, filled in with your values:

   ```php
   define('FIREBASE_API_KEY',     'AIzaSyD...');
   define('FIREBASE_AUTH_DOMAIN', 'cse327-voting-1a2b3.firebaseapp.com');
   define('FIREBASE_PROJECT_ID',  'cse327-voting-1a2b3');
   define('FIREBASE_APP_ID',      '1:1234567890:web:abc123def456');
   ```

3. The project usually runs from `C:\xampp\htdocs\cse327_voting`. Copy the updated files there too: `index.php`,
   `config/`, `classes/`, `assets/` and `docs/`.

## Step 6. Check PHP can reach Google over HTTPS

The server downloads Google's public certificates from `https://www.googleapis.com`, so PHP needs two things:

- the **openssl** and **curl** extensions (both on by default in XAMPP), and
- a CA bundle so it can check Google's HTTPS certificate.

On some XAMPP installs the second one is missing. A Google sign-in then fails with "Could not reach Google to check the
sign-in", and the Apache error log (`C:\xampp\apache\logs\error.log`) shows `SSL certificate problem: unable to get local issuer
certificate`. Fix it with either of these:

- **Option A, this app only**: add to `config.local.php`

  ```php
  define('FIREBASE_CA_FILE', 'C:/xampp/apache/bin/curl-ca-bundle.crt');
  ```

- **Option B, all of PHP**: open `C:\xampp\php\php.ini`, set the two lines below, then restart Apache.

  ```ini
  curl.cainfo = "C:\xampp\apache\bin\curl-ca-bundle.crt"
  openssl.cafile = "C:\xampp\apache\bin\curl-ca-bundle.crt"
  ```

Never turn off certificate checking to make this work. That would let anyone on the network forge Google's keys.

## Step 7. Try it

1. Restart Apache in the XAMPP control panel, then open `http://localhost/cse327_voting/`.
2. **Existing voter**: on **Sign in**, click **Continue with Google** and pick a Google account whose email is already in the
   `users` table. You land on the voter dashboard, already verified.
3. **New voter**: pick a Google account with an email that is not registered. You see **Finish your voter account** with
   your name filled in. Enter a 10, 13 or 17 digit National ID and a constituency, then click **Create account**. You are
   signed in and can vote straight away.
4. **Admin > Audit trail** shows `USER_LOGIN` entries reading "Signed in with Google", and `VOTER_REGISTERED` entries reading
   "... registered with Google".

The demo voters use `@example.com` addresses, which no Google account can have. To test the existing-voter path with a
demo account, change one demo voter's email in phpMyAdmin to your own Gmail address.

## Troubleshooting

| What you see | Cause and fix |
|---|---|
| No Google button | `FIREBASE_PROJECT_ID` or `FIREBASE_API_KEY` is empty, or you edited a different copy of the project than the one Apache serves. |
| "Your browser blocked the Google window" | Allow pop-ups for `localhost`. |
| "This address is not authorised..." | Add the host to Authentication > Settings > Authorized domains (Step 3). |
| "Google sign-in is not switched on..." | Enable the Google provider (Step 2). |
| "Could not reach Google to check the sign-in" | PHP cannot verify HTTPS certificates (Step 6), or the machine is offline. |
| "Token was issued for a different Firebase project" | `FIREBASE_PROJECT_ID` does not match the project whose `apiKey` you used. |
| "That Google sign-in is too old" | The server clock is wrong by more than a few minutes. Sync the Windows clock. |
| Button does nothing, console shows a module error | The page could not load `https://www.gstatic.com/firebasejs/...`. Check internet access or a content blocker. |

## Files involved

| File | Role |
|---|---|
| `assets/js/google-auth.js` | Opens the Google popup through Firebase and posts the ID token |
| `classes/services/FirebaseTokenVerifier.php` | Checks the token's signature and claims on the server |
| `classes/controllers/AuthController.php` | `loginWithGoogle()`, `completeGoogleRegistration()`, `pendingGoogle()` |
| `index.php` | Google buttons, the "Finish your voter account" form, and the `login_google` / `register_google` actions |
| `config/config.php` | `FIREBASE_*` settings, with `GOOGLE_LOGIN_ENABLED` derived from them |
| `assets/css/style.css` | `.btn-google`, `.or-divider` |
