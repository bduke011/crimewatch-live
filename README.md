# CrimeWatch.live

Private source-code snapshot of the existing CrimeWatch.live website build, with
a Capacitor iPhone app on the `ios-app` branch.
This repository does not contain collected records, original reports, databases,
credentials, or server backups.

## iPhone app

The app bundles HTML, styles, JavaScript, and map libraries locally. Its PHP data
endpoints remain at `https://crimewatch.live`. Native HTTP handles these requests;
no production CORS changes are required. Saved incident copies (up to 100) and the
preferred starting area use Capacitor Preferences. Native sharing uses the iOS
share sheet; external links use the system browser view.

- Bundle identifier: `live.crimewatch.app`
- Source: `mobile/`; generated web bundle: `dist-mobile/`
- Xcode project: `ios/App/App.xcodeproj`
- Install: `npm ci`
- Test: `npm test`
- Bundle and sync: `npm run ios:sync`
- Local browser preview with live-data proxy: `node mobile/preview.mjs`
- Cloud build: Codemagic `ios-archive`, `ios-simulator`, or `ios-testflight`

The archive workflow builds and launches the app in an iPhone simulator, captures
a screenshot, then produces an App Store-signed IPA. It does not upload to Apple.
The TestFlight workflow uploads to App Store Connect; tester assignment occurs
after Apple finishes processing. No workflow submits a public App Store release.

The Codemagic integration named `Scan2Profit` supplies the existing Apple account
authentication and distribution certificate. CrimeWatch uses its own provisioning
profile `crimewatch_push_appstore_profile`; its app identity is separate from Scan2Profit.
App creation in the App Store Connect website is required before the first upload.

Optional push alerts are controlled in Settings. Nearby reports use a fixed center or the device’s current location, a radius, and selected categories. Current-location mode covers all participating agencies within the radius. Daily summaries use the device time zone and chosen hour. Saved-report alerts watch published content changes. Alerts start off; each type and the master switch can be disabled. No accounts or advertising are used. My location requests When In Use permission; current-location alerts can optionally request Always permission for significant-change background updates. The server retains only the latest rounded location, and pauses location-based alerts after six hours without a fresh update.

`services/alerts/` contains the private PHP/SQLite notification service and its tests. Deploy this directory outside the document root as `/home1/crimewatch/alerts-service`; only `public/alerts-api.php` is public. The existing incident archive is read, never modified. A 5-minute cron scans changes and delivers through APNs. A production, topic-specific APNs key for `live.crimewatch.app` and a private `config.json` are required. Never commit either. Android delivery uses Firebase Cloud Messaging and stays off until `fcm.enabled` is the boolean `true` in that private config. Server tests: `php services/alerts/tests.php`. See `services/alerts/README.md`.
Saved reports work offline; live searching and map tiles require connectivity.

## Android app

The Android app is the same Capacitor bundle as the iPhone app, with application id `live.crimewatch.app` and the name CrimeWatch. Native HTTP still calls `https://crimewatch.live`. Saved reports and the starting area still use Capacitor Preferences. Sharing uses the Android share sheet. External links open in a Chrome Custom Tab. The hardware back button closes an open incident or about dialog, then a map popup, then walks page history, and leaves the app only from the first screen. The window draws edge to edge in `#080e18`, and content uses the safe-area insets. Location permission is requested only when you tap My location or choose current-location alerts. Background updates, if you opt in, run in a foreground service with a quiet notification, which Android requires, and post the same rounded location the iPhone app sends.

Push registration uses Firebase Cloud Messaging. The app still installs and runs when `google-services.json` is absent; enabling alerts then tells you delivery is not configured. The server accepts an FCM token only when the client sends `platform: "fcm"`. Until FCM is explicitly enabled, those devices are not sent to APNs.

- Source: `mobile/`; generated web bundle: `dist-mobile/`; project: `android/`
- Install: `npm ci`
- Test: `npm test` and `php services/alerts/tests.php`
- Bundle and sync: `npm run android:sync`
- Debug APK: `npm run android:debug` (needs a local Android SDK; Gradle reads `android/local.properties`)
- Output: `android/app/build/outputs/apk/debug/app-debug.apk`
- Cloud build: Codemagic `android-debug` or `android-release`

Install the debug APK on a phone with USB debugging:

```bash
adb install -r android/app/build/outputs/apk/debug/app-debug.apk
```

Or copy the APK to the phone and open it. Android will ask you to allow installs from that app. The debug build is signed with the Android debug keystore, not a Play upload key.

### Release signing

Create a keystore on a machine you control and do not commit it:

```bash
keytool -genkeypair -v -keystore crimewatch-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias crimewatch
```

Codemagic `android-release` reads these environment variables. Mark each one secret in the Codemagic UI. The workflow does not use a checked-in password or keystore.

| Variable | Value |
| --- | --- |
| `CM_KEYSTORE_BASE64` | `base64 -w 0 crimewatch-release.jks` |
| `CM_KEYSTORE_PASSWORD` | keystore password |
| `CM_KEY_ALIAS` | key alias, for example `crimewatch` |
| `CM_KEY_PASSWORD` | key password |
| `GOOGLE_SERVICES_JSON_BASE64` | optional; `base64 -w 0 google-services.json` so the release build can register for push |

The release script writes the keystore outside the repo and Gradle reads `CM_KEYSTORE_PATH`, `CM_KEYSTORE_PASSWORD`, `CM_KEY_ALIAS`, and `CM_KEY_PASSWORD`. It produces an AAB and an APK. Nothing in these workflows uploads to Google Play.

### Push setup

1. A Google Play Console developer account, when you are ready to publish. This repository does not publish.
2. A Firebase project. Add an Android app with package name `live.crimewatch.app`.
3. Download `google-services.json` from Firebase and place it at `android/app/google-services.json`, or provide `GOOGLE_SERVICES_JSON_BASE64` in Codemagic. `android/app/google-services.json.example` shows the shape. Do not commit the real file.
4. In Google Cloud, enable the Firebase Cloud Messaging API. Create a service account that can send FCM messages, download its JSON, and store it outside the document root on the server.
5. In the private alerts `config.json`, set `fcm.enabled` to boolean `true`, `fcm.projectId` to the Firebase project id, and `fcm.serviceAccountPath` to that JSON file. `services/alerts/config.example.json` is the template. Leave `enabled` false until those files exist. APNs settings stay as they are.
6. Add the release (and, for local testing, debug) SHA-1 in the Firebase Android app settings. FCM token delivery uses the service account; the SHA-1 is part of registering the Android app in Firebase.

Server tests cover the off-by-default switch, the rule that an Apple device never uses FCM, token handling, the lock-screen payload, and JWT signing. They do not call Google.

## Layout

- `public/`: existing website HTML, CSS, JavaScript, PHP endpoints, and Apache rules.
- `services/jail/`: existing private service source, preserved without changes.
- `services/fbi/`: existing FBI archive build and verification scripts.
- `docs/website.md`: prior website implementation notes; some counts and UI descriptions are historical.

## Runtime

The website uses PHP and SQLite on cPanel. It requires PHP extensions including
PDO SQLite and cURL; incident collectors also use DOM and SimpleXML. The saved
Python jail service uses pypdf and an America/Chicago timezone database.

Existing source files retain their original paths and configuration assumptions.
Some one-time FBI scripts depend on original workspace metadata and large input
archives that are deliberately not included here. This is a source snapshot,
not a complete disaster-recovery backup or a fresh-install package.

## Deployment boundary

Creating or updating this repository does not deploy anything. There are no
GitHub Actions, webhooks, or scheduled jobs configured by this snapshot.

Preserve production databases, original files, private service directories,
existing cron entries, and cPanel-generated PHP configuration. Never deploy the
repository root as a public web directory: private service code and documentation
must stay outside the document root. Review file-specific changes before any
future deployment; do not replace production data with a local copy.

## Secrets and data

Hosting credentials remain in the machine's protected credential store and are
not included. Runtime data and report files are excluded with `.gitignore`.
No distribution license has been granted by adding this source snapshot.
