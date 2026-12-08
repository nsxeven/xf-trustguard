# Fix round 1: review findings and what was done

Reviews: `review/CODE_REVIEW.md` (H1-H6, M1-M10, L1-L11, N1-N5) and `review/SECURITY_REVIEW.md` (S01-S15). All fixes are in commit `a09b5d4`. "Test" names a method in `tests/ReviewFindingsTest.php` unless another file is given; findings that only touch XenForo calls cannot run here and point to the `VERIFY.md` item that covers them.

Results after the fixes (php-wasm, not native PHP): `Tests: 102, passed: 102, failed: 0, assertions: 647` on PHP 7.4.33, 8.3.37 and 8.4.28; `php -l` 82/82 files on 7.4 and 8.3; `check_php72.py` 0 problems.

## Summary

| Status | Count |
|---|---|
| Fixed | 40 |
| Partly fixed (rest deferred, see ROADMAP.md) | 3 |
| Deferred | 3 |
| Disputed | 1 |
| Total | 47 |

## Code review

| ID | Status | What changed (file) | Test |
|---|---|---|---|
| H1 | Fixed | IP window now ends at the previous activity and reaches back `newNetworkHistoryDays` from there (`Core/AccountFacts.php::ipWindow`, used by `Data/AccountHistory.php`). | `testH1IpWindowEndsAtPreviousActivityForDormantAccounts`; C1 now gets `new_network` through the real logic |
| H2 | Fixed (with S02) | Only quotes attributed to a post (`post: N`) are set aside, and only when the post exists, was written by someone else and contains the link's host (`Core/LinkExtractor.php::splitQuotes`, `Core/Engine.php::resolveQuotes`, lookup in `Service/Checker.php::quotedPosts`). Other quote content counts as authored. Deny list still checks genuine quotes. | `testH2UnattributedQuoteDoesNotHideLinks`, `testH2FakeOrSelfAttributedQuoteDoesNotHideLinks`, `MustNotCatchTest::testF5...` |
| H3 | Fixed (with S01) | Scan limit raised to 128 KB (covers XenForo's default 25,000-character limit in any script); text past it is checked for link markers and bare hosts, and an item with links there is scored and forced to review (`Core/LinkExtractor.php`, `Core/Engine.php::prepare`, `Signal/LinkDensity.php`). | `testH3LinkAfterTwentyKilobytesIsScored`, `testH3S01LinkPastTheScanLimitForcesReview` |
| H4 | Fixed | Oversized posts force review only when links lie beyond the scan, or when the link cap was hit and unlisted links are present (`Signal/LinkDensity.php`). | `testH4LongTrustedPostWithAllowListedMirrorsIsNotQueued` |
| H5 | Fixed | Layouts are tracked only with 3+ blocks including a sentence line (`Core/HistoryPlanner.php::layoutIsDistinctive`); global layout points count as cross-account points (see S05). | `testH5UnrelatedOneLineImagePostsDoNotMatchAsALayout` |
| H6 | Fixed | Account signals need a link or a reached DM fan-out (`Core/Context.php::hasRiskyReach`, used by all four account signals); link-free conversations to staff-only recipients are never refused (`Core/Engine.php::decide`, `Service/DraftFactory.php`). | `testH6RecoveredOwnerCanMessageStaff`, `testH6TextOnlyConversationGetsNoAccountPoints` |
| M1 | Fixed | Containment stores `contained_at`; a password date within 120 s of it is ignored (`Core/AccountFacts.php::passwordChangedAt`, `Data/UserStateStore.php::markContained`, `Service/ActionRunner.php`). | `testM1ContainmentDoesNotTriggerThePasswordSignal` |
| M2 | Fixed | Domain-history rows use a sliding window on `last_seen` (`Core/CounterWindow.php`, `Core/HistoryPlanner.php`). | `testM2DomainUsedEveryWeekStaysKnown` |
| M3 | Fixed | Items below tier 1 are logged only if a signal added points and the item scored at least `logMinScore` (10), or a signal failed (`Core/Verdict.php::isWorthLogging`). Review page defaults to tier 1 and up. | `testM3AllowListedPostsAreNotLogged` |
| M4 | Fixed | Signal errors are logged once per request per signal (`Service/Checker.php::logSignalErrors`) and shown in the event row. | `testM4SignalErrorsAreReportedById` (collection); logging: VERIFY 37 |
| M5 | Fixed | Account facts are built by pure `Core/AccountFacts.php`; the test harness feeds it raw user, IP-log, change-log and profile data through the same window as the live query (`tests/Support/Forum.php`). The reviewer's probes are regression tests. | whole `ReviewFindingsTest`, `MustCatchTest`, `MustNotCatchTest` |
| M6 | Fixed | `version_id` 10070 (`addon.json`, `tools/build_data.py`). | `testM6VersionIdUsesXenForoFormat` |
| M7 | Fixed | Plain brand words match only as a whole label or, as a hyphen part, for brands of 7+ letters; fuzzy match (one edit or one swap) only for brands of 9+ letters (`Signal/LookalikeDomain.php`). | `testM7CommonWordsAreNotLookalikes`, `testM7RealLookalikesStillMatch` |
| M8 | Fixed | Hosts and domain-list entries converted to ASCII with `idn_to_ascii` (UTS46) when ext-intl exists, else built-in RFC 3492 punycode (`Core/HostInspector.php`, `Core/Punycode.php`, `Core/Settings.php::lineSet`). Header comment corrected. | `testM8UnicodeAndPunycodeHostsAreTheSameHost` |
| M9 | Fixed | Bare host names on common or listed TLDs are links; TLDs that are also file extensions (`zip`, `mov`, `js`...) are never matched bare; e-mail addresses skipped (`Core/LinkExtractor.php`). | `testM9BareDomainsAreLinks` |
| M10 | Fixed | Conversation extensions share `XF/Service/Conversation/ConversationCheck.php`: a missing `$message`/`$recipients` property skips the check and logs one error per request. | VERIFY 20 |
| L1 | Fixed | The content author (`$post->User`, `$thread->User`) is scored instead of the visitor (`Service/Checker.php::check`, `XF/Service/*`). Conversations still use the visitor (the sender). | VERIFY 15, 18 |
| L2 | Fixed (with S04) | First-post moderation runs inside a transaction before the post save; if the thread cannot be moderated the post is moderated instead and the error is logged (`XF/Service/Post/Editor.php`). | VERIFY 19 |
| L3 | Fixed | Fail-safe verdicts write a minimal event row (`Data/EventLog.php::insertFailSafe`, `Service/Checker.php::commit`). | VERIFY 37 |
| L4 | Fixed | Upsert increments `hits` when the stored window matches (`Data/CounterStore.php::save`). | VERIFY 35 |
| L5 | Fixed (with S14) | Signal JSON is built from shortened reasons and the weakest hits are dropped until it fits; it is never cut (`Data/EventLog.php::encodeSignals`). | `testL5S14SignalJsonIsNeverCut` |
| L6 | Fixed | Key on `(tier, event_date)` added; M3 reduces rows; default filter tier 1 (`Setup.php`, `Admin/Controller/Review.php`). | VERIFY 11 |
| L7 | Deferred | Registry read per link check. Hasher now reads the secret lazily, so link-free posts never pay it. Preloading is in ROADMAP. | — |
| L8 | Fixed | Alert link built with `router('admin')->buildLink('canonical:trustguard')` (`Service/ActionRunner.php`). | VERIFY 38 |
| L9 | Fixed (with S13) | Validation callbacks for lists, tiers, forum multipliers and containment; tiers also kept in order at runtime; user group pickers (`Option/Validator.php`, `Core/OptionRules.php`, `Core/Settings.php`, `tools/options_spec.py`). | `testS13ListAndTierValidation`; VERIFY 5, 6 |
| L10 | Fixed | "Clear user" marks all open events of that member reviewed (`Data/EventLog.php::clearUser`). | VERIFY 43 |
| L11 | Deferred | Fixed windows remain a documented approximation; fix sketched in ROADMAP. | — |
| N1 | Fixed | `Service\ContextBuilder` references replaced (`Core/Context.php`, `Core/Fingerprint.php`, `Core/StateRing.php`, signal headers). | — |
| N2 | Fixed | `Signal/ObfuscatedLink.php` header rewritten. | — |
| N3 | Fixed | Windows computed once before the loop (`Core/HistoryPlanner.php::plan`). | — |
| N4 | Fixed | Labels built once per page (`Admin/Controller/Review.php`). | — |
| N5 | Disputed | `ScoreResult::summary()` kept: the reviewer offered "keep", and it is a cheap debugging aid used by the test output. | — |

## Security review

| ID | Status | What changed (file) | Test |
|---|---|---|---|
| S01 | Fixed (with H3) | See H3. A link-free scanned part no longer ends the check when the rest may hold links; deny-listed links after padding are caught. | `testH3S01LinkPastTheScanLimitForcesReview`, `testS01DenyListedLinkAfterInnocuousPadding` |
| S02 | Fixed (with H2) | See H2. Arbitrary quote markup is no longer provenance. | H2 tests |
| S03 | Fixed | Containment runs before the alert; each has its own try/catch; the outcome (`contain:ok/partial/failed`, `alert:sent/skipped/cooldown/failed`) is stored in the event's new `applied` column and shown on the review page (`Service/ActionRunner.php`, `Admin/ReviewRow.php`). | `testReviewRowShowsStrongestSignalsAndPlainActions`; VERIFY 40 |
| S04 | Fixed | Thread (first post) or post is moderated before `parent::_save()` in one transaction, with a post-level fallback (`XF/Service/Post/Editor.php`). | VERIFY 19 |
| S05 | Fixed | Points that come only from other accounts' history are marked on the hit and capped at `crossAccountCap` (8) unless the poster has account points of their own (`Core/Hit.php`, `Core/Scorer.php`, `Signal/RepeatedUrl.php`, `Signal/StructureRepeat.php`). This changes spec case C4 (see Disputed). | `testS05SeededUrlDoesNotPushABenignSharer`, `MustCatchTest::testC4CampaignAcrossAccounts` |
| S06 | Fixed | Raw input capped before UTF-8 validation; at most 400 regex matches; anchor and image patterns have length limits so unclosed tags cannot make them quadratic (`Core/LinkExtractor.php`). | `testS06PathologicalMarkupStaysFast` (was 5.8 s on PHP 8.3 wasm, now well under the 1.5 s limit) |
| S07 | Fixed | Deleting a user also removes their hashed ID from shared counter rows; failed cleanups are queued in the registry and retried by the hourly cron (`Data/UserEraser.php`, `Data/CounterStore.php::removeGlobalMember`, `Listener.php`, `Cron/Prune.php`). | `testS07DeletedUserIsRemovedFromSharedCounters`; VERIFY 50 |
| S08 | Fixed | Allow-listed links get repeat, shared-URL and spread counting by full URL at `allowRepeatFactor` (0.5) instead of being skipped (`Core/HistoryPlanner.php`, `Signal/RepeatedUrl.php`, `Signal/DomainSpread.php`). | `testS08AllowListedFileHostRepeatsStillCount`, `MustNotCatchTest::testF2`, `testF7` |
| S09 | Fixed | Deny list evaluated in `Engine::prepare` outside the signals; if settings fail to load, a minimal loader reads only mode and deny list; if the full check fails, deny hits and active link holds still go to review (`Core/Engine.php::failSafeVerdict`, `Service/Checker.php`, `Data/SettingsLoader.php::loadMinimal`). Default deny points lowered to 40 so a deny hit alone queues the item but cannot reach containment. | `testS09DenyListSurvivesABrokenSignal`, `testS09ActiveHoldSurvivesAFailedCheck` |
| S10 | Fixed | Containment only runs with a quarantine group set (`Core/Settings.php::containmentReady`, option validator); missing `password_date` is logged and recorded as `contain:partial`; VERIFY 40 says to treat session ending as unconfirmed until tested. | `testS10ContainmentNeedsAQuarantineGroup`; VERIFY 40 |
| S11 | Partly fixed | Added: `[:]`, `(:)`, `[://]`, `h**p`, spaced `[ . ]`, `{dot}` forms, bare hosts, IDNA conversion, punycode labels decoded before the look-alike check. Deferred to ROADMAP: worded or spaced dots without brackets, redirect destinations, XenForo-rendered link targets. | `testS11MoreDefangingFormsAreRestored`, M8, M9 tests |
| S12 | Partly fixed | A missing secret is replaced, old hashes are deleted and an error is logged (`Data/Secret.php`). A deliberate rotation button is in ROADMAP. | VERIFY 13 |
| S13 | Fixed (with L9) | See L9: save-time list size and syntax checks, tier order, containment needs a group; runtime list cap of 2,000 entries. | `testS13ListAndTierValidation` |
| S14 | Partly fixed | JSON never sliced (see L5). Review rows for deleted content still expire with the log retention; a delete listener is in ROADMAP. | `testL5S14SignalJsonIsNeverCut` |
| S15 | Deferred | Informational. CSRF, escaping and permission checks need a live board (VERIFY 46, 47). Object-level clearing policy is by design for now; noted in ROADMAP. | VERIFY 46, 47 |

## Disputed

- **N5** (Nit): kept, as above. The reviewer listed "Keep" as an option.

## Conflicts between the reviews and the spec

- **S05 vs spec C4.** The spec wants the third of three aged accounts posting the same URL to reach tier 1 "with no other signals". S05 asks that other accounts cannot push a member's score. S05 wins: cross-account points are capped at 8 unless the poster shows account risk. C4 still reaches tier 1 when the accounts show any takeover sign (here, a new network), which is the realistic case. Recorded in ROADMAP.
- **L2 vs S04.** L2 wanted the first-post thread update to be fail-open; S04 wanted the risky edit never visible. The edit now moderates the thread before saving the post, and if that fails it moderates the post itself, so the edit is neither lost nor published.

## Admin UX changes in this round

- Options regrouped into ten groups in the order requested: Status & mode, Action thresholds, Link checks, Repeat & duplicate checks, Account & login checks, DM checks, Trusted groups & exemptions, Domain lists, Data & privacy, Advanced. Each group has a one-line description; labels carry their unit; explain text ends with the default. 110 options: 53 in the nine main groups, 57 under Advanced.
- New options: Heightened auto-expiry (`heightenedExpiryHours`, 72), `crossAccountCap` (8), `allowRepeatFactor` (0.5), `logMinScore` (10).
- Review page: time, member, where, score, tier badge, top three signals as chips, action text, clear button; tier and period filters; empty state; pagination.
- Static previews with screenshots: `docs/preview/options.html`, `review.html`, `options.png`, `review.png`.
