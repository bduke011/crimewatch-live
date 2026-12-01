<?php
declare(strict_types=1);
require_once __DIR__.'/member-lib.php';
try {
 if(!cw_owner_signed()){header('Location: admin.php',true,303);exit;}
 cw_admin();
} catch(Throwable $e){http_response_code(503);exit('The News Desk is temporarily unavailable.');}
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'");
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>News ad placements · CrimeWatch</title><link rel="stylesheet" href="news-placement.css"><script src="news-placement-editor.js" defer></script></head>
<body class="cwe-placement-body"><main>
<p><a href="newsdesk-admin.php">← News Desk</a></p>
<section class="cwe-ad-editor" data-news-placement-editor>
<h1>News ad placements</h1>
<p>Choose placements for existing sponsors on the website’s News page. Nothing changes on the app. Draft, paused, expired, or out-of-area ads won’t show.</p>
<p>Drag an ad into a slot, or pick one from the matching menu. Choose <strong>No ad</strong> to leave a spot empty.</p>
<h2>Available ads</h2><ul class="cwe-ad-palette" data-ad-palette></ul>
<h2>Placement board</h2><div class="cwe-layout-slots" data-ad-placements></div>
<button type="button" data-ad-save disabled>Save placements</button>
<p role="status" aria-live="polite">Loading placements…</p>
<p><a href="admin.php">Create or manage ads in the Advertising Desk</a></p>
</section></main></body></html>
