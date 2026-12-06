// Platform copy and navigation decisions. iOS strings stay exactly as the iPhone app shows them.
const ios = {
  notRegistered: 'Your iPhone has not registered for notifications yet. Please try again.',
  registrationFailed: 'Apple could not register notifications. Please try again.',
  timedOut: 'Notification registration timed out. Try saving again.',
  notConfigured: 'Push delivery is not configured for this build yet.',
  disabled: 'Notifications are disabled in iPhone Settings.',
  permission: 'Allow notifications in iPhone Settings → Notifications → CrimeWatch Live, then save again.',
  preview: 'Preview only. Push notifications require the iPhone app.',
  savedOn: 'Saved. Your alert choices are active.',
  savedOff: 'Saved. All alerts are off.',
  previewSaved: 'Preview settings saved. Install the new iPhone build to enable delivery.',
  offlineDisable: ' If you are offline, also turn off CrimeWatch in iPhone notification settings until this change syncs.',
  background: 'For background updates, choose Always in iPhone Settings → Privacy & Security → Location Services → CrimeWatch. While Using only updates while the app is open.',
  locationDenied: 'Location access is off. Allow it in iPhone Settings → Privacy & Security → Location Services → CrimeWatch, or choose an area manually.',
  locationUnavailable: 'Could not get your location. Check Location Services and try again.',
  shareUnavailable: 'Sharing is unavailable. Try again from your iPhone.'
};
const android = {
  notRegistered: 'This Android device has not registered for notifications yet. Please try again.',
  registrationFailed: 'Google could not register notifications. Please try again.',
  timedOut: 'Notification registration timed out. Try saving again.',
  notConfigured: 'Push delivery is not configured for this Android build yet. Your alert choices stay on this device.',
  disabled: 'Notifications are off for CrimeWatch. Allow them in Settings → Apps → CrimeWatch → Notifications.',
  permission: 'Allow notifications for CrimeWatch, then save again.',
  preview: 'Preview only. Push notifications require the Android app.',
  savedOn: ios.savedOn,
  savedOff: ios.savedOff,
  previewSaved: 'Preview settings saved. Install the Android app to enable delivery.',
  offlineDisable: ' If you are offline, also turn off CrimeWatch notifications in Android settings until this change syncs.',
  background: 'For background updates, choose Allow all the time in Settings → Apps → CrimeWatch → Permissions → Location. While in use only updates while the app is open.',
  locationDenied: 'Location access is off. Allow it in Settings → Apps → CrimeWatch → Permissions → Location, or choose an area manually.',
  locationUnavailable: 'Could not get your location. Check that Location is on and try again.',
  shareUnavailable: 'Sharing is unavailable. Try again.'
};

export function pushCopy(platform) {
  return platform === 'android' ? android : ios;
}
export function locationDeniedMessage(platform) {
  return pushCopy(platform).locationDenied;
}
export function locationUnavailableMessage(platform) {
  return pushCopy(platform).locationUnavailable;
}
export function shareUnavailableMessage(platform) {
  return pushCopy(platform).shareUnavailable;
}

// Hardware back: close the top layer first, then walk history, and leave the app only from the root screen.
export function backAction({dialogOpen = false, popupOpen = false, canGoBack = false} = {}) {
  if (dialogOpen) return 'close-dialog';
  if (popupOpen) return 'close-popup';
  if (canGoBack) return 'history';
  return 'exit';
}

// Used only when Android reports no safe-area inset while drawing edge to edge.
export function insetFallback(top = 0, bottom = 0) {
  if (top >= 1 || bottom >= 1) return null;
  return {top: '24px', bottom: '48px'};
}

export const androidPhrases = [
  ['Saved on your iPhone', 'Saved on this device'],
  ['Device backups may include app data according to your Apple settings.', 'Device backups may include app data according to your Android backup settings.'],
  ['Enabling them sends an Apple notification token', 'Enabling them sends a Firebase notification token'],
  ['Apple receives the token and notification text to deliver alerts.', 'Google receives the token and notification text to deliver alerts when Firebase Cloud Messaging is configured.'],
  ['If offline, also turn notifications off in iPhone Settings until the change syncs.', 'If offline, also turn notifications off in Android Settings until the change syncs.'],
  ['Alert delivery depends on source publication, network connectivity, and Apple; it is not an emergency service.', 'Alert delivery depends on source publication, network connectivity, and Google; it is not an emergency service.'],
  ['With optional background location enabled and Always permission, iOS can update your alert area after significant movement while the app is closed. Updates may be delayed or stop after force-quitting.', 'With optional background location enabled and Allow all the time permission, Android can update your alert area after significant movement while the app is closed. A quiet notification stays visible while this is on, which Android requires. Updates may be delayed or stop after you force-stop the app.'],
  ['You can revoke location access in iPhone Settings at any time.', 'You can revoke location access in Android Settings at any time.'],
  ['Sharing a report opens the iOS share sheet.', 'Sharing a report opens the Android share sheet.'],
  ['Optional. With Always location permission, iOS can update your alert area when you move significantly. Updates may be delayed and stop if you force-quit the app.', 'Optional. With Allow all the time location permission, Android can update your alert area when you move significantly. A quiet notification stays visible while this is on, which Android requires. Updates may be delayed and stop if you force-stop the app.'],
  ['Apple delivers notifications.', 'Google delivers notifications when Firebase Cloud Messaging is configured.'],
  ['You can also disable notifications in your iPhone’s Settings → Notifications → CrimeWatch Live.', 'You can also turn notifications off in Settings → Apps → CrimeWatch → Notifications.']
];

export function applyAndroidPhrases(html) {
  return androidPhrases.reduce((text, [from, to]) => text.split(from).join(to), String(html ?? ''));
}
