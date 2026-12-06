import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {androidPhrases, applyAndroidPhrases, backAction, insetFallback, locationDeniedMessage, pushCopy, shareUnavailableMessage} from './platform.mjs';

const iosCopy = pushCopy('ios');
const webCopy = pushCopy('web');

test('iPhone wording stays exact on iOS and in the browser preview', () => {
  assert.equal(iosCopy.notRegistered, 'Your iPhone has not registered for notifications yet. Please try again.');
  assert.equal(iosCopy.registrationFailed, 'Apple could not register notifications. Please try again.');
  assert.equal(iosCopy.permission, 'Allow notifications in iPhone Settings → Notifications → CrimeWatch Live, then save again.');
  assert.equal(iosCopy.preview, 'Preview only. Push notifications require the iPhone app.');
  assert.equal(iosCopy.previewSaved, 'Preview settings saved. Install the new iPhone build to enable delivery.');
  assert.equal(iosCopy.background, 'For background updates, choose Always in iPhone Settings → Privacy & Security → Location Services → CrimeWatch. While Using only updates while the app is open.');
  assert.equal(locationDeniedMessage('ios'), 'Location access is off. Allow it in iPhone Settings → Privacy & Security → Location Services → CrimeWatch, or choose an area manually.');
  assert.equal(shareUnavailableMessage('web'), 'Sharing is unavailable. Try again from your iPhone.');
  assert.deepEqual(webCopy, iosCopy);
});

test('Android wording does not send people to iPhone Settings', () => {
  const copy = pushCopy('android');
  for (const value of Object.values(copy)) assert.equal(/iPhone|Apple|iOS/.test(value), false);
  assert.match(locationDeniedMessage('android'), /Settings → Apps → CrimeWatch/);
  assert.match(shareUnavailableMessage('android'), /Try again/);
});

test('hardware back closes the top layer before leaving the app', () => {
  assert.equal(backAction({dialogOpen: true, popupOpen: true, canGoBack: true}), 'close-dialog');
  assert.equal(backAction({popupOpen: true, canGoBack: true}), 'close-popup');
  assert.equal(backAction({canGoBack: true}), 'history');
  assert.equal(backAction({canGoBack: false}), 'exit');
});

test('inset fallback applies only when Android reports no safe area', () => {
  assert.deepEqual(insetFallback(0, 0), {top: '24px', bottom: '48px'});
  assert.equal(insetFallback(24, 0), null);
  assert.equal(insetFallback(0, 48), null);
});

test('shipped iPhone pages keep their copy and Android replacements cover each phrase', () => {
  const settings = readFileSync('mobile/settings.html', 'utf8');
  const privacy = readFileSync('mobile/privacy.html', 'utf8');
  const combined = settings + privacy;
  for (const [from, to] of androidPhrases) {
    assert.equal(combined.includes(from), true, from);
    assert.equal(/iPhone|Apple|iOS/.test(to), false, to);
  }
  const rewritten = applyAndroidPhrases(combined);
  assert.equal(rewritten.includes('iPhone'), false);
  assert.equal(rewritten.includes('Privacy details'), true);
  assert.equal(settings.includes('iPhone’s Settings'), true);
});
