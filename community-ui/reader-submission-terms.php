<?php
declare(strict_types=1);
require_once __DIR__.'/reader-submissions-lib.php';
cwrs_headers();
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Reader Submission Terms | CrimeWatch</title><link rel="stylesheet" href="reader-submissions.css"></head>
<body><header><a href="./">CrimeWatch <small>LIVE</small></a><nav aria-label="CrimeWatch"><a href="reader-submissions.php">Submit a story</a></nav></header>
<main><p class="eyebrow">CRIMEWATCH LIVE · <?= cwrs_escape(CWRS_TERMS) ?></p><h1>Reader Submission Terms</h1>
<section class="panel">
<h2>Only upload what you own</h2>
<p><?= cwrs_escape(CWRS_RIGHTS) ?></p>
<p>The declaration is the uploader’s statement. It is not an independent determination of copyright ownership by CrimeWatch. Do not upload files that belong to someone else, even if they appeared publicly.</p>
<h2>Editorial review</h2>
<p>Sending material goes to a private editorial queue. It is not a public post, police report or emergency request. CrimeWatch may choose not to use it. A submission does not create a right to payment or guarantee publication.</p>
<p>Do not submit private addresses or identify minors. Read the <a href="privacy.html">Privacy Policy</a> separately for how CrimeWatch handles account information.</p>
</section></main></body></html>
