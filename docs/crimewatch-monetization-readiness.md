# CrimeWatch: prepare for subscriptions without turning them on

## Current release
- Do not change existing account access, charge anyone, connect billing, or commit to prices. TestFlight stays on the current build until the authorized updates are finished and tested together.
- The public homepage remains available without an account. Existing member areas still use existing sign-in. The first release of new authorized features follows the same account policy, subject to admin or editorial checks where appropriate.

## Account access contract
Use stable feature keys, independent of prices, bundles, or payment providers: `core_access` (shared web and phone membership), `daily_edition`, `roku_access`, and `audio_narration`. These are proposed identifiers, not active entitlements. Plans and add-ons can map to one or more features later.

Keep feature decisions server-side using the CrimeWatch reader ID, not the email address or a client-provided tier. Keep the story feed, favorites and edition preferences separate from subscription state so billing changes don't destroy them. Keep admin privileges, story approval, media rights and publication status separate from what a reader paid for.

## Integration points
- Website: authorize both the edition and its story routes. Do not rely on hidden navigation.
- iPhone: use the same account and approved story data; authorize edition endpoints before returning paid-feature data.
- Future Roku: link to the same reader account and read the same approved edition feed; check Roku access as well as the features used.
- Future audio: store a single recording per approved story revision and voice; authorize protected playback before issuing access to the recording. A monthly generation cap does not change a reader's play access to existing audio.
- Later, connect payment/store events to account access centrally. At that time verify platform rules, then account for renewals, cancellations, refunds, expiration, and restoring purchases without rewriting the features. Keep provider product IDs and prices outside story and UI code.

Before enabling enforcement, verify member/anonymous states, allowed and denied direct routes, mixed device access, plan changes, expired/cancelled access, staff/editor separation, and retention of existing reader preferences. Keep plans and dollar amounts out of production until approved.
