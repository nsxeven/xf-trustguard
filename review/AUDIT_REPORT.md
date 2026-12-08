# TrustGuard Independent Security Audit

## Executive summary

An independent source audit was performed against commit `4095952e0a384df35fbcacf9a68280635a5c6427` of NSX/TrustGuard. The pure scoring layer is readable, modular, bounded, and has good regression coverage. PHP syntax, XML, JSON, and the project test suite passed under php-wasm. The XenForo integration was not executable in this environment and remains unverified.

The principal security risk is **state consistency under concurrent submissions**: the per-user state row is read, modified in memory, and overwritten without compare-and-swap or a transaction/locking strategy. Parallel requests can lose score, link-hold, fingerprint, country, and last-alert updates, creating a practical detection-evasion path and weakening containment. A second material risk is the deliberately fail-open integration: broad exceptions allow content through, and the fallback only protects configured deny-list links and active holds. This is documented, but should be treated as an explicit deployment risk rather than a complete safety guarantee.

The allow-list and compact registrable-domain implementation also create meaningful policy risk: a broad allow-listed platform domain suppresses some content signals for all of its subdomains, while the suffix list is incomplete and can produce both false negatives and false positives. No unauthenticated admin action, obvious SQL injection, template interpolation injection, or plaintext URL/IP persistence was identified in the reviewed source; those conclusions are subject to the XenForo API assumptions listed below.

**Overall rating: Medium**, with containment/enforce mode unsuitable for production until the concurrency and integration verification issues are resolved on XenForo 2.2 and 2.3 staging systems.

## Scope and audited commit

- Repository: `the repository root`
- Audited snapshot: `4095952e0a384df35fbcacf9a68280635a5c6427` (`Add review/FIXES.md`)
- Snapshot copy: `<scratch>/tg_audit/`
- Source scope: all 82 PHP files, templates, `_data/*.xml`, `Setup.php`, addon metadata, tests, build/release tooling, and project threat-model/configuration documents.
- Excluded from the independent review phase: `review/CODE_REVIEW.md`, `review/SECURITY_REVIEW.md`, and `review/FIXES.md`. They were not consulted before this report was written.
- Source changes: none. Only this report was written in the repository; scratch tooling and PoC material, if any, is outside the source tree.

## Methodology

The review used a source-first application-security process:

1. Established the exact clean, committed HEAD after the requested fix round and archived that immutable snapshot.
2. Read project requirements, threat model, scoring design, deployment/verification notes, every PHP file, templates, XML exports, setup/schema, metadata, and release tooling.
3. Traced trust boundaries from XenForo service extensions through extraction, scoring, storage, review actions, email, cron, and deletion cleanup.
4. Reviewed input normalization, Unicode/IDN and BBCode parsing, regex bounds, SQL construction/parameters, template and email output, authorization/CSRF, failure paths, state transitions, retention, and publishing hygiene.
5. Exercised the available pure code: php-wasm PHP 7.4 and 8.3 tests, php-wasm lint, PHP 7.2 compatibility scan, XML parsing, and JSON parsing.
6. Marked XenForo-specific behavior as **Unverified** where no licensed XenForo source/runtime was available. No live forum was probed.

## Risk rating scheme

- **Critical**: remote compromise, arbitrary code execution, or catastrophic data loss with a credible unauthenticated path.
- **High**: reliable security-control bypass, account-impacting action, or severe availability/data-integrity issue with practical exploitability.
- **Medium**: meaningful detection, authorization, privacy, or availability weakness requiring concurrency, configuration, platform behavior, or a narrower precondition.
- **Low**: limited-impact weakness, hard-to-exploit edge case, or material operational risk.
- **Informational**: defense-in-depth, maintainability, or verification gap without a demonstrated direct exploit.

Severity reflects likelihood and impact in a typical large forum deployment, not only code elegance.

## Findings

### TG-AUD-01 — Lost-update race permits score and hold evasion

- **Severity:** High
- **Likelihood x impact:** Medium x High
- **Location:** `src/addons/NSX/TrustGuard/Service/Checker.php:94-104`, `src/addons/NSX/TrustGuard/Data/UserStateStore.php:19-44`, `src/addons/NSX/TrustGuard/Core/Engine.php:226-250`
- **Description:** Each request reads the user state, computes a new score/rings/hold in PHP, and later performs an unconditional upsert. There is no row lock, version column, atomic score update, or transaction spanning the read/compute/write sequence. The counter upsert protects counter hit increments, but not the state row.
- **Exploit scenario / PoC:** A compromised account submits two or more link posts concurrently (parallel HTTP requests, or multiple browser/API clients). Both requests read the same old score and fingerprint/country ring. The later write can overwrite the earlier score, `hold_links_until`, `last_seen`, fingerprints, countries, or alert timestamp. An attacker can therefore reduce accumulated evidence, avoid a link hold, and cause inconsistent alert throttling. The same race can make legitimate containment state disappear after a concurrent request.
- **Recommendation:** Serialize state transitions per user using a short database transaction with `SELECT ... FOR UPDATE`, or add an optimistic version/CAS update with retry. Make score accumulation, hold extension, rings, and alert cooldown updates atomic; add a concurrency regression test using two interleaved state transitions.

### TG-AUD-02 — Fail-open behavior bypasses most controls on integration/runtime errors

- **Severity:** Medium
- **Likelihood x impact:** Medium x High
- **Location:** `src/addons/NSX/TrustGuard/Service/Checker.php:62-109`; `src/addons/NSX/TrustGuard/Core/Scorer.php:46-52`; `src/addons/NSX/TrustGuard/Core/Engine.php:110-124`
- **Description:** Settings, extraction, account-history, storage, and other exceptions are caught and the content normally proceeds. The fallback protects only deny-list links and active holds, and only if the fallback itself can parse and load minimal settings. Individual signal exceptions are swallowed and the failed signal is skipped.
- **Exploit scenario / PoC:** A production-only XenForo API mismatch, missing table/column, disabled PHP extension, malformed imported option, or unhandled edge input causes the full path to throw. The attacker’s post then bypasses all normal scoring and moderation. A signal that consistently throws due to a crafted input or deployment mismatch silently removes that detection dimension.
- **Recommendation:** Define a documented per-action failure policy. At minimum, fail closed for enforce-mode link submissions when TrustGuard cannot establish a trustworthy result, or route them to a bounded moderation fallback. Add health checks and an admin-visible degraded-mode alarm; do not rely only on server logs. Keep the current deny-list fail-safe as a defense-in-depth rule, not the sole fallback.

### TG-AUD-03 — Compact registrable-domain logic is not a complete public-suffix boundary

- **Severity:** Medium
- **Likelihood x impact:** Medium x Medium
- **Location:** `src/addons/NSX/TrustGuard/Core/HostInspector.php:21-29,146-158`; `src/addons/NSX/TrustGuard/Core/DomainLists.php:34-47`
- **Description:** Trust boundaries for allow, deny, shortener, spread, and history decisions depend on a hand-maintained subset of multi-label suffixes. Domains absent from that subset are reduced to the last two labels, while some listed hosting suffixes are treated as registrable boundaries. This is not equivalent to the Public Suffix List and cannot safely determine an organizational boundary for all global domains.
- **Exploit scenario / PoC:** On an omitted public suffix, a list entry can match the wrong parent or fail to match a related host. On a shared hosting suffix, an allow-list entry can be broader or narrower than an administrator expects. An attacker can select a domain shape that defeats a deny/allow or history decision, while ordinary users can receive inconsistent scoring.
- **Recommendation:** Use a maintained PSL/IDNA-capable dependency with a pinned version and an explicit private-suffix policy, or make list matching exact-host-only by default. Add tests for the deployment’s real domains and document update/supply-chain handling.

### TG-AUD-04 — Broad allow-listed platforms suppress file/archive and unlisted-domain signals

- **Severity:** Medium
- **Likelihood x impact:** Medium x Medium
- **Location:** `src/addons/NSX/TrustGuard/Core/DomainLists.php:34-62`; `src/addons/NSX/TrustGuard/Signal/UnlistedDomain.php:34-53`; `src/addons/NSX/TrustGuard/Signal/RiskyFile.php:33-48`; defaults `src/addons/NSX/TrustGuard/Core/Settings.php:66-73`
- **Description:** Allow-list matching is by host or calculated registrable domain. Allow-listed links receive content credit; archive links are not scored as archives when the host is allow-listed; suspicious TLD scoring is also suppressed for allowed links. The defaults include large, user-content/file-hosting or redirect-capable platforms such as `mega.nz`, `pixeldrain.com`, `gofile.io`, `mediafire.com`, and `workupload.com`.
- **Exploit scenario / PoC:** An attacker posts a malicious archive or payload hosted under an allow-listed platform, or uses an allowed domain/subdomain that the forum’s administrators regard as legitimate. The link still may trigger behavior/account signals, but the direct file and unlisted-domain defenses are reduced and the item may remain below the action threshold. A scratch PoC at `<scratch>/tg_audit/poc_allowlist.php` ran under php-wasm PHP 8.3 and returned `allowed=true`, `risky_file_hit=null`, and `unlisted_hit=-5` for `https://mega.nz/file/abc/archive.zip`. Conversely, legitimate links on these services can still trigger repeats, so the policy is not a reliable allow/deny boundary.
- **Recommendation:** Treat allow lists as a small scoring credit, never as a content-trust assertion. Keep executable/archive and obfuscation checks active regardless of host; consider exact-host entries and per-platform policy options. Validate defaults against the forum’s actual use and add must-catch/must-not-catch cases for Mega, Pixeldrain, Gofile, MediaFire, Workupload, and redirects.

### TG-AUD-05 — Review-page CSRF protection relies on an unverified XenForo helper contract

- **Severity:** Medium (conditional)
- **Likelihood x impact:** Low/Medium x Medium
- **Location:** `src/addons/NSX/TrustGuard/Admin/Controller/Review.php:69-79`; template `src/addons/NSX/TrustGuard/_data/templates.xml` clear form
- **Description:** The state-changing admin action calls `assertPostOnly()` but contains no explicit CSRF-token assertion. The template uses `<xf:form>`, which is expected to add a token, but the controller’s protection depends on XenForo’s exact `assertPostOnly()` semantics. The project itself lists this as a real-install verification item.
- **Exploit scenario / PoC:** If the targeted XenForo release treats `assertPostOnly()` as method-only validation, a malicious page visited by an authorized reviewer can submit a cross-site POST to `trustguard/clear`, causing open events for an attacker-selected event’s user to be cleared, the score/hold reset, and the quarantine change removed.
- **Recommendation:** Verify on both supported versions and call the documented explicit CSRF assertion for the release in addition to POST-only enforcement. Add an integration test that submits a missing/invalid `_xfToken` and proves rejection.

### TG-AUD-06 — Synchronous deletion cleanup can create attacker-amplified latency

- **Severity:** Medium
- **Likelihood x impact:** Low/Medium x Medium
- **Location:** `src/addons/NSX/TrustGuard/Listener.php:19-24`; `src/addons/NSX/TrustGuard/Data/UserEraser.php:22-51`; `src/addons/NSX/TrustGuard/Data/CounterStore.php:94-107`
- **Description:** User deletion invokes cleanup synchronously. Removing a user from shared global counter member blobs first scans all matching global rows with `INSTR(members, ?)` and then updates each match. The operation has no batch/time budget. The retry queue also retries synchronously for each pending ID.
- **Exploit scenario / PoC:** On a large board with many shared URL/layout rows, repeated user deletion/reactivation or an administrative bulk-delete operation causes a long request and lock contention. A database exception queues cleanup, but the initial request still pays for the work and the retry path can repeat it.
- **Recommendation:** Move cleanup to a bounded job/cron queue, add a suitable indexed strategy or maintain reverse membership metadata, and enforce a per-run work/time budget. Measure worst-case rows and lock duration on a representative dataset.

### TG-AUD-07 — Four-byte shared-member identifiers have collision and eviction limits

- **Severity:** Low
- **Likelihood x impact:** Medium x Low/Medium
- **Location:** `src/addons/NSX/TrustGuard/Core/Hasher.php:39-45`; `src/addons/NSX/TrustGuard/Core/CounterWindow.php:21-54`; `src/addons/NSX/TrustGuard/Core/StateRing.php:15-52`
- **Description:** Shared counters use truncated four-byte HMAC identifiers and retain at most 16 members per row; country rings retain at most ten values. A collision can merge users, and high churn evicts older members. The resulting behavior is usually a false negative, but a collision can also make a user appear to have shared history.
- **Recommendation:** Use longer identifiers where storage permits, or store a bounded keyed membership table with a uniqueness constraint. Document the probabilistic behavior and test high-churn/collision handling.

### TG-AUD-08 — Header-based country signal is only as trustworthy as proxy configuration

- **Severity:** Low
- **Likelihood x impact:** Medium x Low/Medium
- **Location:** `src/addons/NSX/TrustGuard/Data/AccountHistory.php:98-106`
- **Description:** The configured server header is read directly from the request environment. The code validates the header name syntax but cannot establish that the reverse proxy strips attacker-supplied values and sets the header authoritatively.
- **Exploit scenario / PoC:** If the origin is reachable directly or the proxy forwards client-controlled `CF-IPCountry`-style headers, an attacker can manufacture country changes, creating false positives or poisoning the country ring.
- **Recommendation:** Only enable this option behind a trusted proxy that overwrites the header; document and enforce origin access restrictions, or remove the signal when the deployment cannot prove that invariant.

### TG-AUD-09 — Review pagination and retention are operationally bounded only in part

- **Severity:** Low
- **Likelihood x impact:** Medium x Low/Medium
- **Location:** `src/addons/NSX/TrustGuard/Data/EventLog.php:112-129`; `src/addons/NSX/TrustGuard/Cron/Prune.php:41-81`; `src/addons/NSX/TrustGuard/Setup.php:91-111`
- **Description:** The review page performs a count and OFFSET pagination over the event log. Pruning is batched and time-limited, but backlog growth, repeated count queries, and deep pages can become expensive. The event indexes are useful but do not eliminate the cost of large OFFSET values or an unbounded retention configuration imported outside ACP validation.
- **Recommendation:** Use keyset pagination for deep pages, cap the maximum effective retention and page depth, and add a benchmark with millions of events and a delayed-prune backlog.

## Input, injection, authz, privacy, and availability assessment

- **BBCode/URL parsing:** Caps are present (`128 KiB`, 400 matches, 50 links, bounded quote passes/anchor lengths). URL schemes are restricted to HTTP(S), query normalization is allow-listed, and userinfo/invisible characters are flagged. The quote attribution logic is conservative when a quote cannot be verified.
- **Unicode/IDN:** A bundled Punycode implementation and optional `idn_to_ascii()` fallback exist. The compact suffix logic remains a policy boundary (TG-AUD-03). `HostInspector::clean()` and list normalization should be tested against the exact PHP `intl` versions deployed.
- **ReDoS:** The bounded input and match/pass caps materially reduce exposure. The quote regex and anchor regex are still backtracking-heavy on adversarial BBCode; benchmark worst-case 128 KiB nested/malformed input under the target PHP builds before enabling synchronous enforcement.
- **SQL injection:** Reviewed dynamic SQL uses fixed table/column fragments and placeholders for user-derived values. The cron table names and WHERE fragments are internal constants. No direct SQL injection was identified.
- **Template/email injection:** Review values and email parameters are passed through XenForo template/phrase rendering; the alert recipient is checked with `FILTER_VALIDATE_EMAIL`. Explicit escaping and mail-template behavior remain XenForo-dependent and are covered as Unverified assumptions below.
- **Authorization/CSRF:** The ACP controller gates dispatch with `assertAdminPermission('nsxTrustGuard')`; clear is POST-only. Explicit CSRF semantics are a finding because the helper contract was not verified.
- **HMAC/data protection:** The install secret is generated with `random_bytes(32)` and stored in the data registry; URL/domain/IP-prefix/country/user identifiers are not stored in plaintext by TrustGuard. Hashes are truncated to 8 bytes (and shared members to 4), which limits unlinkability/collision margin. Missing-secret handling destructively clears hashed history and a state-ring subset; this should be operationally alarmed and tested during backup/restore.
- **Retention/GDPR deletion:** TTL pruning exists for logs/counters/state and user deletion removes user rows, event rows, and shared-member entries with retry handling. The cleanup is synchronous and can fail/retry (TG-AUD-06). Verify deletion of all registry keys and quarantine-change records against the forum’s actual user-erasure workflow.
- **Detection abuse:** Cross-account points are capped, staff/exempt groups are not actioned, and staff-only text conversations are exempt from refusal. State races and 4-byte/16-member bounded history are the main poisoning/evasion concerns. Deny-list review is intentionally fail-closed in the fallback; all other scoring is fail-open.
- **Dependencies/version risk:** No third-party runtime dependency is used by the add-on itself. PHP 7.2 syntax scan passed, but php-wasm execution covered PHP 7.4 and 8.3 only. XenForo service/entity/database APIs are not installed or exercised.
- **Publishing hygiene:** MIT license, `.gitattributes`, build scripts, and no obvious secrets were found in the audited source snapshot. Release contents and generated `hashes.json` require a real build review before publication. The scratch npm install reported two high-severity npm audit findings in the development-only php-wasm dependency tree; this is not an add-on runtime finding but should be handled before publishing the tooling.

## XenForo API assumptions

The following are **Unverified** because no licensed XenForo 2.2/2.3 runtime/source was available: class-extension method/property names and call order for Thread Creator/Replier, Post Editor, Conversation Creator/Replier; `XFCP_*` extension wiring and execution order; moderation-state semantics before parent save; nested transaction behavior and `save(true, false)`; conversation `$message`/`$recipients` property types; `entity_post_delete` callback signature and entity ID; option validator callback shape and request filtering; registry `get/set/delete` including array deletion; all listed DB adapter methods and binary parameter binding; `xf_change_log`, `xf_ip`, and `xf_user_profile.password_date` schema/retention; `XF\Util\Ip` conversion; `XF:UserRemember`, `XF:User\UserGroupChange`, and option repository APIs; mailer queue/template escaping; canonical admin/public route construction; template syntax and automatic escaping; cron run-rule format; and whether `assertPostOnly()` validates CSRF tokens.

These are not treated as verified security controls until exercised on clean XenForo 2.2.x and 2.3.x staging boards.

## Verification performed

- php-wasm PHP 7.4.33: **102 passed, 0 failed, 647 assertions**.
- php-wasm PHP 8.3.37: **102 passed, 0 failed, 647 assertions**.
- php-wasm `php -l`: **82/82 files passed** on PHP 7.4 and PHP 8.3.
- `tools/check_php72.py`: **82 PHP files, 0 PHP 7.2 compatibility problems**.
- XML parse: passed for all `_data/*.xml` files.
- JSON parse: passed for `addon.json`.
- No XenForo integration or live-board test was possible.

## Remediation priority

| Priority | Finding | Required action |
|---|---|---|
| P0 before enforce mode | TG-AUD-01 | Make per-user state updates atomic/serialized and add concurrency tests. |
| P0 before production | TG-AUD-05 | Verify explicit CSRF enforcement on both XF versions; add an invalid-token integration test. |
| P1 before production | TG-AUD-02 | Define and implement a documented degraded-mode/fail-closed policy; add health monitoring. |
| P1 before broad defaults | TG-AUD-03, TG-AUD-04 | Replace/limit suffix and allow-list trust decisions; test real file-host and IDN cases. |
| P1 operational | TG-AUD-06, TG-AUD-09 | Benchmark large tables and move deletion cleanup off the request path. |
| P2 hardening | TG-AUD-07, TG-AUD-08 | Improve membership representation and constrain trusted proxy headers. |

## Strengths observed

- Clear separation between pure scoring logic and XenForo glue.
- Good bounded-work design for message scanning, links, quote passes, stored reasons, and counter members.
- Parameterized SQL and fixed internal SQL fragments; no obvious injection sink found.
- Explicit shadow mode, reversible action ladder, staff/exempt handling, and neutral conversation refusal.
- Deny-list and active-hold fail-safe path remains available when the main check fails.
- HMAC secret generation uses cryptographically secure randomness; no raw IP/message text persistence was identified.
- User deletion, TTL pruning, missing-secret reset, and signal-error logging were considered rather than omitted.
- Regression tests cover the earlier review-finding set and pass on two modern PHP runtimes.

## Residual risk

Even after remediation, this remains a heuristic anti-abuse control: false positives, account takeover before the first scored action, proxy/API misconfiguration, and novel hosting/obfuscation techniques remain possible. It should start in shadow mode, be tuned against representative legitimate file-host traffic, and be deployed only after the XenForo 2.2/2.3 integration checklist is completed. Containment should remain disabled until session invalidation and quarantine group-change behavior are proven on both supported versions.

## Delta vs prior reviews

The prior reviews and `FIXES.md` were read only after the independent findings above were written. The fix round addresses the earlier extraction, quote attribution, dormant-account window, false-positive layout, account-signal gating, IDN, option validation, action ordering, event encoding, and deletion-cleanup findings; the reported test suite increased to 102 passing tests.

This audit adds or elevates:

- **TG-AUD-01:** concurrent per-user state lost updates, not covered by the pure sequential tests; this is more material than the earlier low-severity counter increment race because the user state row also carries score, holds, rings, and alert state.
- **TG-AUD-02:** the residual fail-open boundary when settings, storage, or integration paths fail; the earlier reviews focused on deny-list fallback correctness, while this report treats bypass of all other controls as an explicit deployment risk.
- **TG-AUD-03/TG-AUD-04:** the remaining trust-boundary risk in compact suffix handling and broad allow-listed file/content platforms, despite the added full-URL repeat tracking.
- **TG-AUD-05/TG-AUD-06/TG-AUD-09:** conditional CSRF-helper verification, synchronous deletion cleanup cost, and large-log pagination/backlog behavior.

Earlier items not repeated as findings because the audited commit contains corresponding fixes include the 20 KB tail/quote bypasses, untrusted quote attribution, account-signal false positives for staff recovery, global-layout false positives, containment-before-alert ordering, signal-error logging, version ID, IDN normalization, bare-domain extraction, stateful user deletion cleanup, and malformed signal JSON truncation. XenForo runtime assertions remain unverified rather than treated as fixed by source inspection.

## Remediation status

Added after the audit by the add-on author. The findings above are unchanged; only their Location lines were corrected from line numbers in one concatenated listing to per-file line numbers at `4095952`. Fixes are in the commits listed; the XenForo-facing parts are still unverified and have items in `VERIFY.md`. Tests are in `tests/AuditFindingsTest.php` unless noted.

| ID | Status | Fix | Commit | Test / check |
|---|---|---|---|---|
| TG-AUD-01 | Fixed | The engine returns a state delta, not a finished row. `UserStateStore::applyDelta()` merges it into the row read with `SELECT ... FOR UPDATE` inside a transaction (`Core/StateMerge.php`: scores add, hold and rate-limit ends only move forward, fingerprints and countries append). Alert and report cooldowns are claimed with one conditional `UPDATE` (`claimAlert`, `claimReport`). | `46f02fc`, `e1e5440` | `testAud01InterleavedPostsBothCount`, `testAud01LateWriterCannotShortenAHoldOrLowerTheScore`; row lock: VERIFY |
| TG-AUD-02 | Fixed as revised by the owner | Stays fail-open by decision: content is never held because TrustGuard failed (the deny-list and link-hold fallback that did so was removed). Each failed check is counted per hour (`Data/Health.php`, `xf_nsx_tg_stat`), a warning shows on the review page and on TrustGuard's option pages for 24 hours, and the server error log gets one entry per hour. A failing signal is skipped, counted and reported the same way. | `13a5ab9`, `1b24f6e` | `testAud02BrokenSignalIsSkippedAndNothingIsHeldBecauseOfIt`, `testTierRatesHintAndWarnings`; banner: VERIFY |
| TG-AUD-03 | Fixed | Allow, deny and shortener lists match the exact host (a leading `www.` ignored). `*.example.com` covers the host and its subdomains. The registrable-domain guess is no longer used for list decisions; it remains only for per-member history and spread keys, where a wrong boundary changes a count, not a trust decision. | `bcb871f` | `testAud03ListsMatchExactHostsUnlessWildcarded`, `testAud03DenyListNeedsWildcardForSubdomains` |
| TG-AUD-04 | Fixed | The allow list is only a score credit and a reduced repeat weight. Archive, executable, suspicious-TLD, disguise and look-alike checks run on allow-listed hosts; an allow-listed host only excuses a correctly spelled brand. A single archive link on Mega, Pixeldrain, Gofile, MediaFire or Workupload from an aged account scores but stays below the report tier. | `bcb871f` | `testAud04ArchivesOnAllowListedFileHostsStillScoreButStayBelowReports`, `testAud04AllowListDoesNotHideExecutablesDisguisesOrLookalikes` |
| TG-AUD-05 | Fixed (needs a live check) | `actionClear()` calls `assertValidCsrfToken()` with the submitted `_xfToken` after `assertPostOnly()`. | `1b24f6e` | VERIFY (missing and wrong token must be refused) |
| TG-AUD-06 | Fixed | Deleting a user only inserts into `xf_nsx_tg_erase`. The hourly cron works through the queue for up to one second: the user's own rows by index, then shared counter rows in primary-key chunks of 1,000 (aligned member match in PHP instead of `INSTR`). A user stays queued until every step finished. | `402463e` | VERIFY (cron run on a large table) |
| TG-AUD-07 | Fixed | Member IDs in shared counter rows and the country ring are 8 bytes (`members` VARBINARY(128), `countries` VARBINARY(80)). The 16-member and 10-country limits stay; they are documented false-negative bounds. | `7dda91b` | `testAud07MemberIdsAreEightBytes` |
| TG-AUD-08 | Fixed | The country header option is empty (off) by default and its explain text warns that it must only be used when the proxy always overwrites the header and the origin is not reachable directly. | `e1e5440` | Option text in `_data/phrases.xml` |
| TG-AUD-09 | Fixed | The review page pages by event ID (keyset, older and newer links) instead of `OFFSET`, and counts at most 10,000 matching rows. Retention options are capped at 365 days in `Core/Settings`, whatever value was imported. | `1b24f6e` | `testAud09KeysetPagingWalksBothWays`, `testAud09RetentionIsCapped` |

Related changes from the benchmark (`docs/benchmark/BENCHMARK.md`): the short-counter prune uses `kind IN (...)` instead of `kind <> 2` (`1a0e4b4`), each prune job has its own time budget, and the writes of one check commit in one transaction (`91d068d`).

## Remediation verification (HEAD 381fda748056c6964b8b71b639dfc11a7469c148)

The re-check used a fresh `git archive HEAD` at `<scratch>/tg_audit2/`. The working tree had concurrent uncommitted `bench/` and `docs/` edits; they were intentionally excluded from the audited snapshot. Earlier findings above were not edited.

### TG-AUD-01..09 status

| ID | Status | Evidence and re-check result |
|---|---|---|
| TG-AUD-01 | **Resolved** | `Data/UserStateStore.php:51-64` applies deltas under `SELECT ... FOR UPDATE`; `Core/StateMerge.php:25-48` only adds score and extends holds/rate limits. `Checker.php:71-87` wraps the commit writes in a transaction. `AuditFindingsTest::testAud01InterleavedPostsBothCount` and `testAud01LateWriterCannotShortenAHoldOrLowerTheScore` passed. Transaction ownership remains a live-XF verification item (NEW-01 below). |
| TG-AUD-02 | **Accepted risk** | The owner deliberately changed the product to flag-first, fail-open behavior. `Service/Checker.php:5-12,50-57,63-90` continues posting on errors; `Data/Health.php`/`Admin/Dashboard.php` count and warn on failures. `AuditFindingsTest::testAud02BrokenSignalIsSkippedAndNothingIsHeldBecauseOfIt` and `testTierRatesHintAndWarnings` passed. This is accepted product risk, not a residual unreported failure. |
| TG-AUD-03 | **Resolved** | `Core/DomainLists.php` now performs exact-host matching with explicit `*.` subdomain wildcards; `AuditFindingsTest::testAud03ListsMatchExactHostsUnlessWildcarded` and `testAud03DenyListNeedsWildcardForSubdomains` passed. Registrable-domain logic remains only history/spread metadata. |
| TG-AUD-04 | **Resolved** | Allow-listed hosts receive only a credit/repeat reduction; `RiskyFile.php`, `RiskyHost.php`, and `LookalikeDomain.php` still run. `AuditFindingsTest::testAud04ArchivesOnAllowListedFileHostsStillScoreButStayBelowReports` and `testAud04AllowListDoesNotHideExecutablesDisguisesOrLookalikes` passed. The earlier Mega PoC no longer reproduces the signal suppression. |
| TG-AUD-05 | **Resolved** | `Admin/Controller/Review.php:81-85` calls `assertPostOnly()` followed by `assertValidCsrfToken()`. Source-level remediation is present; rejection of missing/wrong tokens remains unverified without XenForo 2.2/2.3. |
| TG-AUD-06 | **Resolved** | `Data/UserEraser.php` queues deletion and `Cron/Prune.php` processes it in a bounded run; `CounterStore.php` removes shared rows in primary-key chunks rather than an unbounded `INSTR` scan. Large-table timing remains an operational live-DB check. |
| TG-AUD-07 | **Resolved** | `Core/Hasher.php` and the ring encoders use 8-byte member identifiers; `AuditFindingsTest::testAud07MemberIdsAreEightBytes` passed. The bounded 16-member/10-country windows remain documented false-negative limits. |
| TG-AUD-08 | **Resolved** | `Settings.php:186-190` defaults `countryHeader` to empty; the option explanation warns about proxy overwrite and origin exposure. This is safe by default, but enabling it still requires a trusted-proxy deployment invariant. |
| TG-AUD-09 | **Resolved** | `Data/EventLog.php` uses event-ID keyset paging and caps counts; `Settings.php:224-226` caps retention at 365 days. `AuditFindingsTest::testAud09KeysetPagingWalksBothWays` and `testAud09RetentionIsCapped` passed. |

### New code review findings

#### TG-AUD-10 — Nested transaction ownership is inconsistent

- **Severity:** Medium, conditional on XenForo DB transaction semantics.
- **Location:** `Service/Checker.php:71-87`; `Data/UserStateStore.php:51-64`.
- **Evidence:** `Checker::commit()` begins a transaction, then `UserStateStore::applyDelta()` begins and commits another transaction while its docblock says it “joins the caller's transaction.” If the XF adapter does not implement nested transaction depth/savepoints exactly as assumed, this can throw, commit the outer writes prematurely, or make rollback incomplete. The pure tests cannot exercise this database behavior.
- **Recommendation:** Make transaction ownership explicit: either let `Checker` own the transaction and have `applyDelta()` require an active transaction, or provide a tested adapter-level nested/savepoint abstraction. Add a XenForo integration test that fails one write after `applyDelta()` and verifies the whole check rolls back.

#### TG-AUD-11 — Automatic report budget is a check-then-increment race

- **Severity:** Medium.
- **Location:** `Service/ReportFiler.php:50-53,85-86`; `Data/Stats.php:28-35,49-55`.
- **Evidence / PoC:** The filer reads `countThisHour('reported')`, then creates the report, then calls `bump('reported')`. Concurrent high-tier submissions can all observe a count below `reportsPerHour` and exceed the advertised hourly budget. The 131-test suite passes, but contains no concurrent report-budget test; the current scratch archive has no database concurrency harness.
- **Recommendation:** Atomically reserve a budget slot with an insert/update conditional statement (or a locked bucket row) before creating the report; release the reservation if report creation fails. Count the displayed budget from the same atomic bucket.

#### TG-AUD-12 — Reporter account validation checks existence, not reporting capability

- **Severity:** Low/Medium operational risk.
- **Location:** `Option/Validator.php:60-70`; `Service/ReportFiler.php:89-93,70-78`.
- **Evidence:** Save-time validation only checks that a username resolves to a member. Filing later runs as that user and relies on the unverified XF report-service permission contract. A deleted, disabled, restricted, or otherwise non-report-capable account therefore fails only at runtime; the dashboard warns for an empty username but not for capability failure. `FlagLadderTest::testReportOptionsAreChecked` covers empty/existing names, not permissions.
- **Recommendation:** Validate the reporter's active state and required report permission where the XenForo API permits, or perform a harmless capability check in the admin page and show a persistent warning. Keep a failed-report outcome and retry path.

### New-code checks with no separate finding

- **Report creator/content mapping:** `ReportFiler.php:99-113` maps post, thread-first-post, conversation-first-message, and conversation-message IDs; `Creator.php:70-78` uses `XF:Report\Creator`, sets a plain message, validates, saves, and sends notifications. The exact service constructor, report schema, permissions, and notification behavior remain **Unverified** until exercised on XenForo 2.2/2.3.
- **Report de-duplication:** the per-member cooldown claim is atomic (`UserStateStore.php:94-107,127-134`) and the open-report query is parameterized. The open-report check itself is not locked, so with a zero cooldown or a failed/misconfigured state row, duplicate behavior remains possible; this is covered operationally by TG-AUD-11's race-hardening recommendation.
- **Links-only fast path:** `Engine.php:68-86` skips link-free posts/edits under the default scope before state/history queries; `ScopeTest` (5 tests) passed. Deny-list and beyond-scan links still avoid the skip.
- **0-100 scale/threat mapping:** `Scale.php:48-85` clamps scores and maintains ordered thresholds; `ScorerTest` and `FlagLadderTest` passed. No arithmetic overflow or negative-score bypass was found in the pure layer.
- **Admin dashboard:** `Review.php:38-78,98-126` uses keyset listing, capped counts, tier rates, report-budget and degraded-health warnings; pure dashboard tests passed. XF template escaping and route behavior remain unverified.
- **CSRF on new actions:** the only state-changing review action has the explicit token assertion at `Review.php:81-85`; no additional new state-changing ACP action was found in the audited PHP/XML surface.

### Verification commands and results

- `npm test`: **131 passed, 0 failed, 865 assertions** on PHP 7.4.33 and the same result on PHP 8.3.37.
- `npm run lint`: **101/101 PHP files passed** on PHP 7.4 and PHP 8.3.
- `tools/check_php72.py`: **101 files, 0 compatibility problems**.
- All `_data/*.xml` parsed; `addon.json` parsed.

