# Roadmap

TrustGuard 0.1.0 ships 18 signals chosen for the two main problems: link spam and hijacked aged accounts. The design spec (`research/THREAT_MODEL_AND_SCORING_SPEC.md`) describes more. Each item below is an optional module. Adding one follows the same three steps as any signal (see [docs/ADDING_A_CHECK.md](docs/ADDING_A_CHECK.md)): one class in `Signal/`, one registry line, its settings in `Core\Settings::DEFAULTS` and `tools/options_spec.py`. The notes say where each one gets its data.

## Login and session signals

These need a hook at login time and a short-lived "session risk" that is added to every item for a few days. Suggested shape: extend `XF\ControllerPlugin\Login::completeLogin()` (verify the name), compute the risk, store it in `xf_nsx_tg_user_state` as `session_risk` + `session_risk_until`, and have one `SessionRisk` signal read it.

| Spec code | Idea | Data source |
|---|---|---|
| ATO_NEW_UA | Browser family and OS never seen for this user | Coarse user-agent hash ring in the state row |
| ATO_NEW_ASN / ATO_DC_ASN | New network operator, or a hosting/VPN operator | Needs a local ASN database (MaxMind GeoLite2-ASN mmdb), read once per login; admin list of hosting ASNs |
| ATO_FAIL_BURST | Three or more failed logins before a success | `xf_login_attempt` for this user in the last 24 hours |
| ATO_IP_STUFFING | One address range failing on many accounts | Per-range counter row (user 0) updated on failed logins |
| ATO_PW_RESET | Password reset completed recently | Extend the lost-password confirmation service; or the change log if XenForo records resets |
| ATO_TFA_CHANGE | Two-step login turned off, or first turned on from a new network | Entity hooks on `XF:UserTfa` |
| ATO_SESSION_SHIFT | Same session suddenly from a new range or country (stolen cookie) | Store the range hash in the XenForo session at login and compare on submit |
| ATO_DISPOSABLE_EMAIL | Account email on a throwaway domain (+ stronger if just changed to one) | Shipped list in a new option; feeds Very high handling (no reset email, staff verification) |
| CTX_TFA | Two-step login enabled and unchanged for 30 days lowers session risk | `xf_user_tfa` |

## Behaviour signals

| Spec code | Idea | Data source |
|---|---|---|
| BEH_LINK_VELOCITY | Link posts per hour above the user's normal | Counter row (kind 8) per user, 1h and 24h windows |
| BEH_POST_VELOCITY | Posts plus messages per 10 minutes | XenForo cache (Redis/Memcached) counter if configured, else a counter row; also needs scoring of link-less items, which 0.1.0 skips |
| BEH_FORUM_SPREAD | Posts in several forums the user never used before | Hashed node set in a counter row |
| BEH_DM_NO_HISTORY | Link in a conversation to someone the sender never talked to | One indexed lookup on `xf_conversation_recipient` for a shared conversation |
| BEH_SIG_LINK_CHANGE | Signature, about or website field gains a new domain | Extend `XF\Service\User\SignatureEdit` and the account details save; diff link sets like `EditAddsLink` |
| BEH_THREAD_HIJACK_REPLY | Link reply in someone else's thread in a "downloads" forum | A forum list option plus the existing `isOwnThread` flag |
| BEH_NEAR_DUP_GLOBAL (SimHash) | Near-identical text across many accounts | Hourly cron grouping the last day's fingerprints with LSH bands; 0.1.0 only matches exact layouts and URLs across accounts |

## Content signals

| Spec code | Idea | Data source |
|---|---|---|
| CNT_PASSWORD_HINT | "pass:", "password", "disable antivirus" near a link | Fixed keyword list, plain substring match (no admin regex) |
| CNT_INVITE | discord.gg / t.me invites from non-trusted users | List option; note that discord.gg is on the default allow list in 0.1.0 |
| CNT_PASTE | Paste and redirect hosts (pastebin, rentry, telegra.ph) | List option, same as shorteners |
| Open redirects | `google.com/url?q=`, `l.facebook.com` and similar | Pattern list on host + path; score the inner URL too |
| IPv6 URLs | `http://[2001:db8::1]/` | The URL pattern excludes `[` and `]` because of BBCode; needs a dedicated pattern |
| Spaced or worded dots | `evil . top`, `evil dot top` | Too close to ordinary text for 0.1.0; would need context (a path or a "link" word nearby) |
| Redirect destinations | Unknown shorteners and redirect chains | Deferred job with SSRF protection (no private addresses, HTTPS only, small timeout), off by default |
| Rendered link targets | Links XenForo creates while rendering (media embeds, auto-linking rules) | Compare with the parsed BBCode output in a test install before deciding |

## Account context

| Spec code | Idea |
|---|---|
| CTX_REACTION | Small credit for a high reaction score, ignored when session risk is present |
| CTX_DORMANT_REPUTATION | Credit for age only when the user was active in 3 of the last 6 months |

## Features around the scorer

- Daily shadow report: per signal, how often it fired and how often staff later resolved or rejected the report about the item. Needs the report outcome joined back to the log.
- Append to an open report: today a member with an open report on other content gets no new report until it is closed; adding a comment to that report (XenForo's report commenter service) would show moderators the new item too.
- Exact hourly report budget: the budget is checked and counted in two statements, so two requests at the same moment can file one report over the limit.
- Sliding report budget instead of clock hours.
- Audit table for option changes, threat level switches, automatic Very high actions and staff clears.
- Moderator-facing review page with its own permission (`tgReview`), so moderators without ACP access can work the log.
- Profile posts, signatures, resource fields and media comments through the same checker.
- Optional Discord or Slack webhook for staff alerts (queued job, HTTPS only, no private addresses).
- "Seen good" suggestions: domains posted by many trusted users for 30 days and never actioned, offered to staff as allow-list candidates. Never added automatically.
- Staff feedback statistics: record which signals fired on items staff cleared, for tuning.
- Deferred shortener expansion and reputation lookups (off by default; job queue only, never inline).

## Deferred from the first review

These were judged too small to matter now or too large for 0.1.0. See `review/FIXES.md` for the full table.

| Finding | What | Why deferred / how to do it |
|---|---|---|
| L7 | The secret costs one data-registry read per link check | Usually cached by XenForo's registry cache. If the query log shows it, preload the key in an `app_setup` listener |
| L11 | Fixed counter windows split bursts at the boundary | Documented approximation. Two half-window buckets per row would fix it at twice the storage |
| N5 | `ScoreResult::summary()` is used only by tests | Kept as a debugging aid; it costs nothing at runtime |
| S11 (part) | Spaced dots, redirects, rendered link targets | Listed under "Content signals" above |
| S12 (part) | Planned secret rotation | A missing secret is now replaced with a logged history reset. A deliberate "rotate secret" button in the ACP would reuse the same steps |
| S14 (part) | Review rows outlive deleted content | Rows expire with the log retention (90 days). A `post` delete listener could mark rows "content deleted" if staff want it sooner |
| S15 | Object-level policy for clearing | Any admin with the TrustGuard permission can clear any member by design. A separate "clear trusted members" permission is possible later |
| Spec C4 | "3rd account reaches tier 1 with no other signals" | Conflicts with S05 (no score raising by other accounts). Cross-account points now need account risk of the poster's own, which real hijacked campaign accounts nearly always show |
