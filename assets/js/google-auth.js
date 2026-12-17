// assets/js/google-auth.js - "Continue with Google" through Firebase Authentication.
//
// The browser only collects a Firebase ID token. The PHP server verifies that token
// (FirebaseTokenVerifier) and decides who is signed in; nothing here is trusted on its own.

import { initializeApp } from 'https://www.gstatic.com/firebasejs/13.5.1/firebase-app.js';
import {
  getAuth, GoogleAuthProvider, signInWithPopup, signOut, setPersistence, inMemoryPersistence
} from 'https://www.gstatic.com/firebasejs/13.5.1/firebase-auth.js';

const configEl = document.getElementById('firebase-config');
const form = document.getElementById('google-login-form');
const buttons = Array.from(document.querySelectorAll('[data-google-signin]'));

if (configEl && form && buttons.length) {
  const app = initializeApp(JSON.parse(configEl.textContent));
  const auth = getAuth(app);
  // The PHP session is the real sign-in, so Firebase keeps nothing in the browser.
  const ready = setPersistence(auth, inMemoryPersistence);

  const provider = new GoogleAuthProvider();
  provider.setCustomParameters({ prompt: 'select_account' });

  const setBusy = (busy) => buttons.forEach((b) => {
    b.disabled = busy;
    b.setAttribute('aria-busy', busy ? 'true' : 'false');
  });

  const showError = (message) => {
    let box = document.getElementById('google-error');
    if (!box) {
      box = document.createElement('div');
      box.id = 'google-error';
      box.className = 'alert alert-danger';
      box.setAttribute('role', 'alert');
      const seg = document.querySelector('[data-seg]');
      (seg || buttons[0]).insertAdjacentElement('afterend', box);
    }
    box.textContent = message;
  };

  const friendly = (err) => {
    switch (err && err.code) {
      case 'auth/popup-closed-by-user':
      case 'auth/cancelled-popup-request':
        return null; // the user changed their mind; say nothing
      case 'auth/popup-blocked':
        return 'Your browser blocked the Google window. Allow pop-ups for this site and try again.';
      case 'auth/unauthorized-domain':
        return 'This address is not authorised for Google sign-in. Add it under Firebase console > Authentication > Settings > Authorized domains.';
      case 'auth/operation-not-allowed':
        return 'Google sign-in is not switched on in the Firebase console (Authentication > Sign-in method).';
      case 'auth/network-request-failed':
        return 'Could not reach Google. Check your internet connection and try again.';
      default:
        return 'Google sign-in did not work. Please try again.';
    }
  };

  buttons.forEach((button) => button.addEventListener('click', async () => {
    setBusy(true);
    try {
      await ready;
      const result = await signInWithPopup(auth, provider);
      const idToken = await result.user.getIdToken();
      await signOut(auth);
      form.elements.id_token.value = idToken;
      form.submit();
    } catch (err) {
      console.error('Google sign-in failed', err);
      const message = friendly(err);
      if (message) showError(message);
      setBusy(false);
    }
  }));
}
