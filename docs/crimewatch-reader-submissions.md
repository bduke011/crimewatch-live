# Reader submissions candidate

This feature is additive and website-only. It does not write to the live story store, publish anything in the member feed, trigger push notifications, or alter admin/reader authorization. It stages a contributor flow and a private editor review queue.

## Entry points

* Reader: /local/reader-submissions.php. Uses the existing verified browser reader session.
* Owner: /local/reader-submissions.php?queue=1. Uses the existing owner session; the attachment endpoint is owner-only as well.
* Submission Terms: /local/reader-submission-terms.php. This is separate from the privacy policy. Review the draft wording before enabling public intake.

Add a reader entry link to the website News page, a queue link in News Desk, and the terms link in the website footer only when deploying this feature. Those shared surfaces intentionally remain unchanged in this branch. A decision of “Approve for editing” is not publication. The owner prepares an original story in the News Desk editor and publishes separately. If adding media to a public story, the public editorial workflow must check rights and sanitize/transcode a separate copy; the raw file served by this queue remains private. Video publication/playback is not implemented in this candidate.

Before enabling in production, confirm that the existing private config directory resolves outside the web root and is writable only by the account. Set PHP upload_max_filesize to 24M and post_max_size to at least 26M if the server's discretionary capacity allows it; verify the actual cPanel disk quota before enabling media. This candidate also enforces a 96 MiB aggregate media cap, free-space reserve and three submissions per member per rolling day. It does not change server config or purge existing files. Choose a retention/deletion policy and operational scan/review process for untrusted attachments before going live; access is owner-only and files are returned as attachments, never inline. Do not deploy the test harness.

The database retains each submission's account ID and, if it includes media, the declaration and terms version at submission. No extra contact details are collected. No payouts, licensing promises, public tips endpoint, or app changes are included.

## Test

PHP needs SQLite PDO, Fileinfo, and standard image header support:

    PHP_BIN=/path/to/php python3 tests/reader-submissions/run.py

The harness uses a simulated authentication adapter. It never connects to the live site. After deployment on a private staging hostname, repeat owner/reader isolation using actual accounts and confirm no file is served under the web root.
