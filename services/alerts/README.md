# CrimeWatch alerts

Private PHP/SQLite service. Deploy this directory outside the document root as `/home1/crimewatch/alerts-service`. Only `public/alerts-api.php` is public. The incident archive is read and never modified. A 5-minute cron runs `worker.php`.

Copy `config.example.json` to `config.json` on the server. Never commit `config.json`, the APNs `.p8` key, or the Firebase service-account JSON.

## Apple push

`keyId`, `teamId`, and `keyPath` are the production APNs key for topic `live.crimewatch.app`. Devices that do not send a platform, and devices stored before Android support, stay on APNs. That delivery path is unchanged.

## Android push

Firebase Cloud Messaging is off until `fcm.enabled` is the boolean `true` and both `projectId` and `serviceAccountPath` point at a real file. A missing `fcm` block, `"enabled": false`, or the string `"true"` all leave FCM off. While it is off, the worker does not send Android tokens to Apple and does not disable those devices.

The service account needs the Firebase Cloud Messaging API. Its JSON stays next to `config.json`, outside the document root. Android registration tokens are case-sensitive. APNs tokens are still stored in lowercase hexadecimal.

An FCM message uses the same title and body as the Apple alert: a count, not a name or address. The data field `kind` is `nearby`, `daily`, or `updates`.

## Tests

```bash
php services/alerts/tests.php
```
