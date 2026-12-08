# TrustGuard 0.1.0: independent code review

Reviewer: code reviewer (independent; did not read other review notes). Scope: `src/addons/NSX/TrustGuard`, `tests/`, `tools/`, README/VERIFY/ROADMAP, checked against BRIEF.md and research/THREAT_MODEL_AND_SCORING_SPEC.md. No source files were edited.

## Verdict

The structure is good. It is modular, with one class per signal, a pure `Core` that has no XenForo calls, thin service extensions, and fail-open wrappers. The code is readable, the comments are mostly professional, and PHP 7.2 compatibility is clean. The defaults are safe for **shadow mode**. It is **not ready for Enforce mode** yet: several scoring paths let spam through, and several produce false positives that the tests miss because they build account facts by hand. These need fixing first:

1. The new-network signal never fires for the main target: accounts dormant longer than 90 days (H1).
2. Links can be hidden from scoring in an unattributed `[QUOTE]` (H2) or after 20 KB of padding (H3).
3. Long legitimate posts with only allow-listed links are always moderated (H4).
4. The global "same layout" counter fires for unrelated members posting one-line image links (H5).
5. A recovered owner sending a text-only conversation to staff is refused (H6).

The `version_id` is in the wrong format and will break future upgrades (M6).

I re-ran the checks under **php-wasm** (Node, `@php-wasm/node` 3.1.68; not native PHP):

| Check | Result |
|---|---|
| `tests/run.php` on PHP 7.4.33 | `Tests: 71, passed: 71, failed: 0, assertions: 517 (PHP 7.4.33)` |
| `tests/run.php` on PHP 8.3.37 | `Tests: 71, passed: 71, failed: 0, assertions: 517 (PHP 8.3.37)` |
| `php -l` | `PHP 7.4: 72/72 files passed php -l`, `PHP 8.3: 72/72 files passed php -l` |
| `tools/check_php72.py` | `Scanned 72 PHP files, 0 PHP 7.2 compatibility problem(s).` |

I checked the findings marked "verified" with probe scripts run against a scratch copy of the engine (the `Forum` test harness). Their output is quoted where relevant.

## Findings

| ID | Sev | File:line | Issue | Suggested fix |
|---|---|---|---|---|
| H1 | High | Data/AccountHistory.php:48-50 | The IP-history window is `[now - newNetworkHistoryDays, previousActivity]`. When an account has been dormant longer than `newNetworkHistoryDays` (default 90, while `dormantDays` is 180), `from > to` and `BETWEEN` returns nothing, so `isNew()` returns null and **NewNetwork never fires for the dormant-takeover scenario**. Tests miss this because `Forum::hijacked()` sets `isNewNetwork = true` directly (tests/Support/Forum.php:128-134). | Anchor the window on the previous activity: `from = previousActivity - N days`, `to = previousActivity`. Unit-test `describe()`'s range logic by moving it into a pure helper. |
| H2 | High | Core/LinkExtractor.php:52, 70-81 | All `[QUOTE]` blocks are stripped before extraction. An attacker can write `Patch below [QUOTE]https://unknown-host.top/x.exe[/QUOTE]`, the link renders as clickable, and the item scores **null** (verified). This turns the F5 guard into an evasion route. | Strip only quotes that carry XenForo attribution (`post: N, member: N`), or better, quotes whose post ID exists and was not written by the poster. Always run the deny list and RiskyHost/RiskyFile on quoted links; skip only the behaviour signals. |
| H3 | High | Core/LinkExtractor.php:48-51 | Text past `MAX_CHARS` (20 KB) is cut **before** link extraction, so `str_repeat("a ", 10001) . "https://evil.top/x.exe"` gives no links and **no check at all** (verified: null). README says "larger posts go to review", which does not happen when the links come after the cut. | Before cutting, run a cheap `stripos`/`preg_match_all` count of `http`/`www.` on the full text. If links exist beyond the cut, set `truncated` and keep going so the item is scored. Or extract links from the full text with a link cap and cut only the text used for fingerprints and measurements. |
| H4 | High | Signal/LinkDensity.php:51-55 | Every truncated post, or post with more than 50 links, gets `forcesReview` whatever its links are. A trusted developer's 24 KB game post with mega and pixeldrain mirrors at the top gives `tier=1 item=0.6 moderate=true` (verified). Long first posts with changelogs are normal on the target forum, so this breaks must-not-catch case F1. | Force review only when the post is oversized **and** has at least one unlisted link, or only for non-trusted users. Raise MAX_CHARS to about 64 KB (the regex pass is linear). Add F1-long to the must-not-catch tests. |
| H5 | High | Core/HistoryPlanner.php:69-74; Signal/StructureRepeat.php:42-44 | The global layout key (`T2 U\|imgur.com`) is too coarse. Three unrelated veterans with no TrustGuard link history each post "Same bug here: https://imgur.com/a/xN" and get `tier=1 item=32` from the 3rd post on (verified). On a large board this happens within minutes for imgur, pastebin, gyazo and similar hosts, and for every member during the first weeks after install. | Require a minimum layout complexity before the global counter applies (for example at least 3 blocks, or at least 1 text block with more than 10 words), add the SimHash bucket to the global key, or count global layout reuse only when the per-user count is also 2 or more. Add a must-not-catch test. |
| H6 | High | Core/Engine.php:62; Signal/CredentialChange.php:32-50; Signal/NewNetwork.php:36-52 | Conversations are scored even with no links (needed for DM fan-out). The account signals have no `links` gate. A legitimate owner who just recovered their account (password and email changed, new network) and messages staff with text only gets `tier=1 item=28 shouldBlock=true` (verified), so the victim is refused while trying to report the hijack. | Gate CredentialChange and NewNetwork (like AccountAge and DormantBurst) on `$context->links \|\| $context->dmRecipients >= dmFanoutMinRecipients`. Never refuse a conversation whose recipients are all staff. |
| M1 | Medium | Service/ActionRunner.php:74-77 with Data/AccountHistory.php:81-88 | Containment sets `xf_user_profile.password_date = now`. The next link post by that user (including the real owner after a staff Clear) then gets CredentialChange "password changed" for `passwordChangeHours` (72 h). TrustGuard triggers its own signal. | Record containment time in `xf_nsx_tg_user_state`, and ignore a `password_date` equal to it (within a few seconds). |
| M2 | Medium | Core/HistoryPlanner.php:65; Core/CounterWindow.php:24-27 | The DOMAIN ("has linked before") row uses a fixed window from `first_seen`, so a domain a member links **every week** becomes "new" again 90 days after the first link (verified: `new_domain` fired on days 0 and 91). Prune uses `last_seen`, so the two disagree. | For KIND_DOMAIN, test liveness on `last_seen` (sliding window); do not reset `first_seen`. |
| M3 | Medium | Signal/UnlistedDomain.php:47-53; Service/Checker.php:97-101 | Allow-list credit is returned as a negative `Hit`, so **every link post** (including mega-only posts by trusted members) has a hit and writes an `xf_nsx_tg_event` row. On a high-volume board this bloats the log and buries real events on the review page (default filter `min_tier=0`). | Log only when `tier >= 1`, `itemScore >= a small log threshold`, or a positive-point hit fired. Default the review page to tier 1 or higher. |
| M4 | Medium | Core/Scorer.php:47; Core/ScoreResult.php (`$errors` doc: "logged by the checker") | Exceptions thrown by signals are collected but **never logged**. Checker ignores `$result->errors`, so a broken signal silently scores 0 forever. | In `Checker::check()`, `\XF::logError()` each entry of `$verdict->result->errors` once per request. |
| M5 | Medium | tests/Support/Forum.php:108-145; tests/* | Account facts (`isNewNetwork`, `previousActivity`, `passwordChangedAt`) are hand-set, so `AccountHistory` logic (H1, M1) is never exercised. There are no negative tests for quote evasion, padding evasion, long legitimate first posts, global layout collisions, text-only conversations or domain-history expiry. The must-catch tests are strong; the must-not-catch tests only cover the friendly path. | Move the window and password-date logic into pure helpers with tests. Add the probes above as regression tests. |
| M6 | Medium | addon.json:5; _data/templates.xml (`version_id="1000010"`) | In XenForo's version-id format `1000010` means **1.0.0 Alpha 1**. Version 0.1.0 stable is `10070`. If later releases use the correct format (0.1.1 = `10170`), XenForo will treat them as older than the installed version. | Use `10070` / "0.1.0" now (pre-release), or move to `1000070` "1.0.0" consistently. Regenerate `_data`. |
| M7 | Medium | Signal/LookalikeDomain.php:103-113 | Hyphen parts are matched exactly against short brands ("mega", "steam"), and "patreon" allows distance 1. `www.mega-games.net` and `patron.example` both give `lookalike_domain` 25, so a veteran reaches **tier 1** (verified). | Require the folded label to differ from the brand's plain spelling (a real homoglyph or digit swap), or require at least 2 more signals. Use distance 1 only from 9 characters up. Skip dictionary words (patron). |
| M8 | Medium | Core/HostInspector.php:6, 34-47 | No IDNA conversion: `раураl.com` (Unicode) and its `xn--` form are different hosts for allow/deny lists and URL repeat counts. The spec (section on domain normalisation) asks for "decode IDNA". The header comment says ext-intl is used, but it is not. | When `idn_to_ascii` exists, convert hosts to ASCII (UTS46), and convert list entries the same way in `Settings::lineSet`. Otherwise correct the comment. |
| M9 | Medium | Core/LinkExtractor.php:20 | A bare domain without a path or `www.` (`evil.top`, or defanged `evil[.]top`) is not treated as a link, so "grab it at evil.top pass 1234" scores **null** (verified). XenForo auto-links some of these on render, depending on settings. | Also match `\b[a-z0-9-]+(\.[a-z0-9-]+)*\.(tld-list)\b`, using the suspicious-TLD list plus common TLDs, or at least run the deny list and suspicious TLDs on bare hosts. |
| M10 | Medium | XF/Service/Conversation/Creator.php:52-71; Replier.php:24 | If the `$message` or `$recipients` property names differ in 2.2 or 2.3, the check silently scores an empty message with no recipients and never logs it (fail-silent, not fail-open). | Prefer the services' public getters if present. Otherwise log once (`\XF::logError`) when the expected property is missing. |
| L1 | Low | Service/Checker.php:49, 93; XF/Service/Post/Editor.php:22 | The scored and actioned user is `\XF::visitor()`, not the content author. Moderators who are not `is_staff`, or API calls acting for another user, are scored as themselves. | Pass the author (`$post->User`, the service's `$user`) into `Checker`. |
| L2 | Low | XF/Service/Post/Editor.php:31-37 | The first-post thread moderation (`$thread->save()`) runs outside any try/catch and after the parent transaction. A failure there breaks the edit, which is not fail-open. | Wrap it in try/catch and log, as Checker does. |
| L3 | Low | Service/Checker.php:125-145 | Deny-list fallback moderations write no event row, so staff see a queued post with no TrustGuard explanation. | Insert a minimal event (`signals={"deny_list":[...]}`) inside its own try. |
| L4 | Low | Data/CounterStore.php:71-77 | Read-modify-write upsert (`hits = VALUES(hits)`). Concurrent posts lose increments; the shared `user_id = 0` rows (URL_ALL, LAYOUT_ALL) are hot rows. | Acceptable for a heuristic. Optionally use `hits = IF(first_seen = VALUES(first_seen), hits + 1, 1)`. |
| L5 | Low | Data/EventLog.php:43 | `substr(json_encode(...), 0, 4000)` can cut JSON mid-value, after which `signals()` returns `[]`. | Trim reasons before encoding, or drop trailing hits until the encoded string fits. |
| L6 | Low | Data/EventLog.php:62-79 | When cleared events are shown (or `min_tier = 0`), `COUNT(*)` plus `ORDER BY event_date` does a full scan and filesort. Made worse by M3. | Add a key on `(event_date)` and filter `tier` after it, or a `(tier, event_date)` key. Fix M3 first. |
| L7 | Low | Data/Secret.php:22 | `\XF::registry()->get()` costs one `xf_data_registry` query per link check unless a cache is configured. | Acceptable. Or preload it through `app_setup`, or store it in `config` or a hidden option. |
| L8 | Low | Service/ActionRunner.php:63 | `admin.php` is hard-coded in the alert URL; boards that rename it get a broken link. | Use `\XF::app()->router('admin')->buildLink('canonical:trustguard')`. |
| L9 | Low | _data/options.xml | Spinbox `min`/`max` limits are only enforced in the UI; tier order (tier1 < tier2 < tier3 < tier4) is not validated; group IDs are free text. | Add a `validation_class` for tiers and retention. Use XenForo's user-group option callbacks for exempt, trusted and quarantine groups. |
| L10 | Low | Admin/Controller/Review.php:54-65 | "Clear user" marks only one event cleared but resets the whole user; other open events for the same user stay listed. | Mark all open events for that user cleared, or label the button "Clear event". |
| L11 | Low | Core/CounterWindow.php:35-48 | Fixed windows that reset at `first_seen + window` split bursts at the boundary. This is documented as an approximation. | Fine for 0.1. Optionally use two half-window buckets. |
| N1 | Nit | Core/Context.php:5; Core/Fingerprint.php:11; Core/StateRing.php:8; Signal/CredentialChange.php:6; Signal/NearDuplicate.php:7 | These comments refer to `Service\ContextBuilder`, which does not exist (it is Engine/HistoryPlanner/AccountHistory). | Update the references. |
| N2 | Nit | Signal/ObfuscatedLink.php:5-8 | The file header repeats "invisible characters inside a URL" and the line wrapping is broken. | Rewrite in one sentence. |
| N3 | Nit | Core/HistoryPlanner.php:62 | `$urlWindow` is recomputed inside the loop. | Hoist it out of the loop. |
| N4 | Nit | Admin/Controller/Review.php:72 | `Registry::labels()` builds all 18 signals for every row (50 times per page). | Build once in `actionIndex()`. |
| N5 | Nit | Core/ScoreResult.php (`summary()`) | Used only by tests. | Keep, or move to a test helper. |

Not flagged: the code style matches BRIEF. There is one class per signal, the registry is clean, file headers are clear, there is no AI-style wording (no "robust/seamless/leverage/delve"), and comment noise is low. PHP 7.2 syntax is clean (nullable types and `intdiv` only). Fail-open wrapping is correct in `check()` and `commit()`. Signal errors are isolated. Cron pruning is bounded (5,000 rows per batch, 2 s budget) and uses indexed columns. A link-less post costs no queries.

### Performance on submit

- **Link-less post:** options read and one regex pass, no queries. Good.
- **Link post:** about 7 to 9 queries: registry secret, state row, counter `IN` read, change log, IP log (and a Profile lazy-load if the visitor is not loaded with it), then a counter bulk upsert, a state upsert and an event insert. That is slightly above the spec's "6 or fewer". Every link post also writes an event row (M3).
- **Text-only conversation:** goes through the full pipeline (about 7 queries).
- No N+1 queries and no unbounded loops: links are capped at 50, quote stripping at 10 passes, the IP history at 200 rows, and member lists at 16.

### Admin UX: 106 options, 0 marked `advanced`, 22 display-order sections

- Mark caps, "extra points", windows and counts as `advanced="1"` (about 55 options). The basic view would then show mode, preset, groups, tiers, actions, lists and one "points" value per signal (about 35).
- Move the 9 `heightened*` options into an "Heightened preset" sub-section, or drop the per-tier heightened values in favour of a single threshold factor.
- Put the six lists in their own option group (Setup > Options > TrustGuard lists).
- Use XenForo user-group pickers instead of comma-separated ID text boxes.
- Default the review page to tier 1 or higher.

## XenForo API verification

| Item | Code | Status | Source |
|---|---|---|---|
| `require XF 2020070` = 2.2.0 stable | addon.json:13 | CONFIRMED | https://docs.xenforo.com/devs/add-on-structure (2.0.0 = 2000070) |
| `version_id 1000010` for "0.1.0" | addon.json:5 | **LIKELY WRONG** (= 1.0.0 Alpha 1) | same page; https://xenforo.com/community/threads/version-id-question.232694/ |
| `AbstractSetup` + `StepRunner*Trait`, `installStepN/uninstallStepN` | Setup.php | CONFIRMED | https://docs.xenforo.com/devs/add-on-structure ; https://docs.xenforo.com/devs/lets-build-an-add-on |
| Schema `addColumn('x','int')` unsigned and NOT NULL by default; `autoIncrement()` becomes the PK | Setup.php:62-104 | CONFIRMED | https://docs.xenforo.com/devs/managing-the-schema |
| `XFCP_` class extension pattern | XF/Service/* | CONFIRMED | https://docs.xenforo.com/devs/general-concepts |
| Overriding `_save()` on Thread Creator/Replier/Editor services | XF/Service/Thread/*, Post/Editor.php | CONFIRMED | https://docs.xenforo.com/devs/lets-build-an-add-on (extends `_save()`) |
| Extensions on 2.2 names (`XF\Service\Thread\Replier`) still apply on 2.3 (`ReplierService`) | class_extensions.xml | CONFIRMED (a stack trace shows an old-name extension inside the `ReplierService` chain) | https://xenforo.com/community/threads/xenconcept-minimum-post-length-paid.147197/latest |
| Protected props `$thread`, `$post` on the services | Thread/*.php | UNVERIFIABLE (the docs use `getThread()`) | https://docs.xenforo.com/devs/lets-build-an-add-on |
| Conversation `_validate()`; props `$message`, `$recipients`, `$conversation` | Conversation/*.php | `_validate` LIKELY; props UNVERIFIABLE | https://xenforo.com/community/threads/ozzmodz-start-conversations-with-yourself.165702 (Creator extension, `setRecipients`) |
| 2.3 still uses `XF\Service\Conversation\*` (DMs renamed only in the UI) | class_extensions.xml | LIKELY | 2.3 alias behaviour per the row above |
| `entity_post_delete` callback `(\XF\Mvc\Entity\Entity $entity)` | Listener.php:20 | CONFIRMED | https://docs.xenforo.com/devs/lets-build-an-add-on |
| Admin route `controller="NSX\TrustGuard:Review"` resolves to `Admin\Controller\Review` | routes.xml | CONFIRMED (short-name infix) | https://docs.xenforo.com/devs/routing-basics |
| `XF:User\UserGroupChange` `addUserGroupChange()` / `removeUserGroupChange()` | ActionRunner.php:81, ReviewActions.php:27 | CONFIRMED | https://xenforo.com/community/threads/adding-removing-user-groups-in-addon.185883/ |
| Options page draws separators per block of 100 display-order values | options.xml | CONFIRMED | https://xenforo.com/community/threads/adding-tabs-to-options-page.215989/post-1641968 |
| `xf_change_log` logs user password changes | AccountHistory.php:72-77 | LIKELY | https://xenforo.com/community/threads/change-log-shows-user-password-changed-by-another-user.208737 |
| `xf_ip` index starting with `user_id` (+`log_date`) | AccountHistory.php:98-102 | LIKELY | https://xenforo.com/community/threads/error-on-2-2-13-upgrade.216784/ (index on user_id, ip, log_date) |
| `xf_user_profile.password_date` bump ends other sessions | ActionRunner.php:74-77 | UNVERIFIABLE (a 2024 suggestion thread asks for "log out of all devices", so it may not) | https://xenforo.com/community/threads/log-out-of-all-devices.220460/ |
| `XF:UserRemember::clearUserRememberRecords()` | ActionRunner.php:72 | UNVERIFIABLE | no public source reachable (xenforo.com is behind a Cloudflare challenge) |
| Session key `previousActivity` | AccountHistory.php:56-65 | UNVERIFIABLE | none found; VERIFY.md #26 already flags it |
| DB adapter `insert/insertBulk($t,$rows,$replace,$onDuplicate)`, `update`, `delete`, `query()->rowsAffected()` | Data/*, Cron/Prune.php | LIKELY (matches known `XF\Db\AbstractAdapter`) | not in public docs |
| `XF\Util\Ip::convertIpStringToBinary`, `request()->getIp()/getServer()` | AccountHistory.php:94,112 | LIKELY | not in public docs (PHP ≥8.1.34 `inet_pton` change affects `XF/Util/Ip.php`: https://xenforo.com/community/threads/digitalpoint-app-for-cloudflare-r.206176/page-150) |
| Email template `<mail:subject>`, `mailer()->newMail()->setTo()->setTemplate()->queue()` | ActionRunner.php:55-65 | LIKELY | not in public docs |
| Template tags `xf:datalist/datarow/cell/pagenav params=/form`, `link('users/edit', $user)` | nsx_tg_review_list | LIKELY | not in public docs |
| cron.xml run-rules JSON + static `run()` | cron.xml | LIKELY | not in public docs |
| `data_type="unsigned_numeric"` accepts decimals | options.xml | UNVERIFIABLE | not in public docs |
