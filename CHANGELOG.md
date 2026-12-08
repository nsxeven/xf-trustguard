# Changelog

## 0.1.0 (2026-12-08)

First release. Not yet tested on a live XenForo install; see `VERIFY.md`. Includes the fixes from the first code and security reviews and from the independent audit (`review/FIXES.md`).

- Scores new replies, new threads, post edits, new conversations and conversation replies that contain external links, for every member regardless of message count. A new conversation without links only updates the sender's fan-out counter until they reach the recipient count.
- 18 signals: deny list, allow-list credit and unlisted domains, risky hosts (shorteners, raw IPs, punycode, suspicious TLDs), executable and archive links, disguised links, look-alike domains, link density, repeated links (per member and across accounts), domain spread across threads, near-duplicate text, repeated post layout, new domains, edits that add links, conversation fan-out, account age and message count, dormant accounts posting links, recent password or email change, new network or country.
- Per-member running score with a configurable half-life, merged under a row lock so posts saved at the same moment all count; a 0-100 score (points x 1.6, capped) with Watch and Report lines moved by one Low / Normal / High threat level, with High switching itself off after a set time; each check Off, Low, Medium or High; trusted-group, own-thread, per-forum and post-review dampening multipliers; a cap on points that come only from other accounts.
- Check scope: "Links only" by default (items without an external link cost no queries), or "All posts and DMs".
- Flag-first actions: Watch (40+) is logged on the review page; Report (70+) files one report into XenForo's report queue as a reporter account, with the score and main reasons ("high confidence" from 90). At most one open report per member, one per member per 24 hours, and a configurable number per hour. Staff email, approval queue, link hold, link rate limit, refusing conversations, and logout plus quarantine are opt-in per tier, all off by default. No automatic bans.
- Fail-open: if a check fails the post goes through; failures are counted and shown as a warning on the review page and option pages, and logged once per hour.
- Shadow mode (log only, no reports) is the default.
- Options in eight groups (11 in the basic view; optional actions and Advanced after them) with plain labels, units and defaults in the explanations; user group pickers; save-time checks for lists, tier order and containment.
- ACP review page: share of scored items per level over 24 hours and 7 days with a tuning hint, report-limit and error warnings, table with score, tier, signal chips and report outcome, tier and period filters, keyset paging, and a "clear user" action.
- Allow, deny and shortener lists match exact hosts, with `*.example.com` for subdomains. The allow list is a score credit only; file, host and look-alike checks still run on allow-listed hosts.
- Unicode and punycode hosts treated alike (ext-intl when present, built-in punycode otherwise); bare host names recognised; quotes only ignored when they match a real post by someone else.
- Hashed storage only (per-install HMAC secret, 8-byte member IDs in shared counters), hourly pruning by indexed kinds with a separate time budget per job, the writes of one check committed in one transaction, retention capped at 365 days, and member data removed by the cron after a member is deleted.
- Pure-PHP tests for the scoring logic, including the design spec's must-catch and must-not-catch cases and regression tests for every review and audit finding.
- Static preview of the ACP pages in `docs/preview/`; benchmark in `docs/benchmark/`.
