# Changelog

## 0.1.0 (2026-12-08)

First release. Not yet tested on a live XenForo install; see `VERIFY.md`. Includes the fixes from the first code and security reviews (`review/FIXES.md`).

- Scores new replies, new threads, post edits, new conversations and conversation replies that contain external links, for every member regardless of message count.
- 18 signals: deny list, allow-list credit and unlisted domains, risky hosts (shorteners, raw IPs, punycode, suspicious TLDs), executable and archive links, disguised links, look-alike domains, link density, repeated links (per member and across accounts), domain spread across threads, near-duplicate text, repeated post layout, new domains, edits that add links, conversation fan-out, account age and message count, dormant accounts posting links, recent password or email change, new network or country.
- Per-member running score with a configurable half-life; Normal and Heightened presets, with Heightened switching itself off after a set time; trusted-group, own-thread, per-forum and post-review dampening multipliers; a cap on points that come only from other accounts.
- Action ladder: approval queue, 24-hour link hold, staff email alert, optional logout and quarantine group (needs a quarantine group). No automatic bans. Deny-list hits and active link holds stay enforced if the full check fails.
- Shadow mode (log only) is the default.
- Options in ten groups with plain labels, units and defaults in the explanations; user group pickers; save-time checks for lists, tier order and containment.
- ACP review page: table with score, tier, signal chips and actions, tier and period filters, empty state, pagination, and a "clear user" action.
- Unicode and punycode hosts treated alike (ext-intl when present, built-in punycode otherwise); bare host names recognised; quotes only ignored when they match a real post by someone else.
- Hashed storage only (per-install HMAC secret), hourly pruning, all data removed when a member is deleted (retried if the first attempt fails).
- Pure-PHP tests for the scoring logic, including the design spec's must-catch and must-not-catch cases and regression tests for every review finding.
- Static preview of the ACP pages in `docs/preview/`.
