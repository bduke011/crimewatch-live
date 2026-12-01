# CrimeWatch News ad placements (website candidate)

This adds an owner-only placement board for existing ads and a separate website News view integration. It is not a production deployment. A sponsor remains subject to the existing active/date/area and legacy slot visibility checks. Creating an account, purchasing an ad, paying, changing mobile distribution, and changing the old ad layout are out of scope.

## Install and connect after reviewing the live baseline

Keep the `community-ui/news-placement*` and `community-ui/news-editor-placements.php` files together with the live site's existing member and ads libraries. Add a link inside the existing owner-only News Desk:

```html
<a href="news-editor-placements.php">Manage News ad placements</a>
```

In the **website only** signed-in News route, permit same-origin script, connections and images in that route’s CSP without relaxing other controls, load the stylesheet and reader script and wrap the actual news list with these targets. Bind the real active edition after escaping. Put the inline target after the lead or the first few story cards, never inside a story or before an editorial heading. Leave it out when there is no gap between stories.

```html
<link rel="stylesheet" href="news-placement.css">
<script src="news-placement-reader.js" defer></script>
<section class="cwe-news-layout" data-news-placements data-county="polk">
  <aside class="cwe-ad-rail cwe-ad-left" data-news-ad-slot="news-left" aria-label="Advertisement" hidden></aside>
  <div class="cwe-news-content">
     <aside class="cwe-news-main-ad" data-news-ad-slot="news-top" aria-label="Advertisement" hidden></aside>
     <!-- Existing editorial lead and first story cards -->
     <aside class="cwe-news-main-ad" data-news-ad-slot="news-inline" aria-label="Advertisement" hidden></aside>
     <!-- Remaining editorial content -->
  </div>
  <aside class="cwe-ad-rail cwe-ad-right" data-news-ad-slot="news-right" aria-label="Advertisement" hidden></aside>
</section>
```

## Checks

- `node --test tests/news-placements-ui.test.mjs` exercises the script used by the owner board and reader view, with simulated changes and rendering.
- Run PHP lint, then smoke-test owner sign-in, non-owner denial, CSRF denial, persistence, a stale revision, unauthenticated display denial, active date/area filters, and no ad on an empty slot before deployment.
- Test desktop and mobile widths, keyboard dropdowns, drag/drop, and actual page integration. Sidebar ads are desktop-only. Website placements do not imply delivery guarantees, analytics, billing, or in-app ad support.
