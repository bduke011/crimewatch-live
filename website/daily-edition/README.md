# CrimeWatch My Daily Edition — website candidate

This additive website route turns CrimeWatch’s approved story projection into a responsive broadsheet. Readers save one coverage area (both counties, Polk, or San Jacinto) and an ordered selection of Local News, Texas News, Texas Legislation and optional Daily Devotional. Existing CrimeWatch stories open in the member edition; vetted external HTTPS links only appear separately. Texas Legislation links to the existing site guide and official bill search. The devotional links to the official publisher without copying or fetching content. This is not an implementation of personalized market data or cryptocurrency feeds. No payment, social media integration, ads, auto-publication, or app behavior changes.

## Integration (not deployed)

* Candidate target is the existing CrimeWatch `/local/` PHP web directory. Copy only `daily-edition.php`, `daily-edition-core.php`, and `daily-edition.css` next to verified existing `member-lib.php` and `newsdesk-lib.php`. Do not deploy the test.
* The release branch's real member/audience/ads helpers supply browser reader authentication, session CSRF, and the private readers database. The deployed News Desk must supply the `nd_store()` and `nd_reader_rows()` published-only contract used by `mobile/server/member-news-api.php`. The page reads approved rows directly; it does not fetch an upstream site on reader visits.
* Initial GET makes no Edition-specific writes. First Save creates an additive preferences table and one cleanup trigger in the existing private SQLite DB. No baseline schema columns are changed. The trigger deletes the saved preferences on reader deletion. Deploy after confirming disk headroom and your ordinary database rollback procedure.
* Link to `daily-edition.php` from the owner-approved member navigation/landing after deployment; this branch intentionally does not touch shared nav, landing, or app build files. On rollback, first remove the link/route; leave the small preferences table in place unless a separately approved migration needs to remove it.
* Verify real auth, approval and retirement, photo/source projection, county coverage and official bill guide on a non-production copy or controlled pilot. Secure headers and `no-store` are built in; do not cache this personalized response at a proxy.

## Local verification

Run `python3 website/daily-edition/check-daily-edition.py` using PHP CLI with PDO SQLite. It uses the verified release-browser member/audience/ads helpers and substitutes only the News Desk projection with a fixture. Override `PHP` to supply the PHP binary plus module flags and `CW_DE_MEMBER_LIBS` if the real helper files are stored elsewhere. No services are contacted. Tests verify unauthorized access, safe source rendering, approved-only coverage, preferences persistence and order across requests, reader isolation, CSRF enforcement and preference cleanup on account deletion.

Adding approved/licensed data sources later should populate each source once per day in a common cache, then select sections for each reader without fetching external websites on every personalized page load.
