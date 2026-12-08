# Changelog

## 0.1.0 (2026-12-08)

First release. Not yet tested on a live XenForo install; see `VERIFY.md`.

- Scores new replies, new threads, post edits, new conversations and conversation replies that contain external links, for every member regardless of message count.
- 18 signals: deny list, allow-list credit and unlisted domains, risky hosts (shorteners, raw IPs, punycode, suspicious TLDs), executable and archive links, disguised links, look-alike domains, link density, repeated links (per member and across accounts), domain spread across threads, near-duplicate text, repeated post layout, new domains, edits that add links, conversation fan-out, account age and message count, dormant accounts posting links, recent password or email change, new network or country.
- Per-member running score with a configurable half-life; Normal and Heightened presets; trusted-group, own-thread, per-forum and post-review dampening multipliers.
- Action ladder: approval queue, 24-hour link hold, staff email alert, optional logout and quarantine group. No automatic bans.
- Shadow mode (log only) is the default.
- ACP review page listing scored items with the signals that fired, and a "clear user" action.
- Hashed storage only (per-install HMAC secret), hourly pruning, data removed when a member is deleted.
- Pure-PHP tests for the scoring logic, including the design spec's must-catch and must-not-catch cases.
