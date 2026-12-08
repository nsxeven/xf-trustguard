# TrustGuard for XenForo 2.2 / 2.3

TrustGuard scores posts, edits and private conversations that contain external links, and holds the risky ones for staff review. It is aimed at one problem: old accounts with no two-step login that get taken over and used to post malware, phishing or ad-fraud links.

XenForo's built-in spam checks mostly look at new accounts (registration checks, and content checks for the first few messages). A hijacked account with years of history and hundreds of posts passes those. TrustGuard looks at what the account is doing now compared with what it normally does: sudden links after a long silence, the same link in many threads, new domains, link shorteners, look-alike domains, edits that add links to old posts, messages sent to many strangers.

It never bans anyone. The strongest automatic action is a reversible quarantine, and that is off by default.

- Add-on ID: `NSX/TrustGuard`
- Requires XenForo 2.2.0 or later and PHP 7.2 or later
- Licence: MIT (see `LICENSE`)
- Author: NSX Studios

> Status: 0.1.0 has not yet been installed on a real XenForo board. The scoring logic is covered by unit tests, but the XenForo integration (class extensions, options, templates, tables) still needs checking on a test install. `VERIFY.md` lists every XenForo API and table name the add-on relies on and what to look for.

## Install

1. Download `NSX-TrustGuard-0.1.0.zip` from `dist/` (or build it with `python tools/build_release.py`).
2. In the admin control panel go to **Add-ons**, choose **Install/upgrade from archive** and select the zip. Or upload the contents of the zip's `upload/` folder to your forum root and install **TrustGuard** from the add-ons list.
3. Give the **Use TrustGuard review page** admin permission to the administrators who will review events.
4. Open **Setup > Options > TrustGuard**. The mode is already **Shadow**. Fill in your trusted user group IDs (uploaders, developers, translators) and check the allow list.

Try it on a staging copy of the forum first if you have one.

## Start in shadow mode

In Shadow mode every post with an external link is scored and logged, but nothing is held, refused or changed. Leave it like that for one to two weeks:

- TrustGuard's per-user link history starts empty. During the first days many members will get "new domain" and "first link" points simply because the add-on has not seen them post links yet. Shadow mode lets that history build up without bothering anyone.
- Read the review page every day or two. Look for members who reached tier 1 or higher and should not have. Usually the fix is adding a domain to the allow list, adding a group to the trusted groups, or lowering one signal's points.
- When tier 1 and tier 2 events are nearly all genuine problems, switch the mode to **Enforce**. Leave tier 4 containment off until tier 3 rarely catches innocent members.

## Settings tour

All settings are on one options page, grouped by section. Every value has a plain label and a short explanation.

- **General**: mode (Off, Shadow, Enforce), preset, staff logging, exempt groups, trusted groups and their multiplier, the multiplier for replies in a member's own thread, and per-forum multipliers (for example `12=0.7` for a downloads forum).
- **Thresholds and score memory**: the four tier thresholds (25 / 45 / 65 / 85 by default) and their heightened versions (18 / 35 / 50 / 70), the factor that raises signal points in Heightened mode, and the user score half-life.
- **Actions**: how long links are held after tier 2, the staff alert email and cooldown, tier 4 containment and the quarantine group, and how long a staff "clear" dampens a member's scores.
- **Retention**: how long the review log and link history are kept.
- **Lists**: allow list, deny list, URL shorteners, suspicious TLDs, executable and archive extensions, protected brand names.
- **One section per signal**: its points, caps, counts and time windows. Setting a signal's points to 0 turns it off.

### Action ladder

| Tier | Default score | What happens in Enforce mode |
|---|---|---|
| 0 | below 25 | Logged if any signal fired |
| 1 | 25 | Post or thread goes to the approval queue; a conversation is refused with a neutral message |
| 2 | 45 | Also: every link post from this member is held for review for 24 hours |
| 3 | 65 | Also: email alert to staff (at most one per member per 6 hours) |
| 4 | 85 | Also, if containment is on: log out on all devices and add the quarantine group |

The score used is the higher of the item's own score and the member's running score, which halves every 24 hours. A link to a deny-listed domain always goes to review. Staff and exempt groups are never actioned. Members only ever see XenForo's normal "awaiting approval" notice or the neutral conversation message; scores and signal names are never shown to them.

## Presets

- **Normal**: the values on the options page.
- **Heightened**: for an active spam wave. Uses the heightened thresholds, multiplies signal points and caps by the heightened factor (1.5), lowers every repeat count by one, keeps scores for 72 hours instead of 24 and uses a milder trusted-group discount. Switch back to Normal when the wave is over.

## Review page

**Logs > TrustGuard review** lists scored items newest first. Each row shows the member, the time, a link to the post or thread, the tier, the item and member scores, whether the action was applied or only logged, and every signal that fired with its points and a short reason (for example "Inactive for 412 days before this visit" or "Domain used in 3 threads within 24h").

**Clear user** resets that member's score and link hold, removes the quarantine group if TrustGuard added it, and halves their scores for the next 7 days. It does not approve or delete the content; do that in the approval queue as usual. The button sends a POST with XenForo's CSRF token.

## Signals in 0.1.0

| Signal | Group | What it looks at |
|---|---|---|
| Deny-listed domain | link | Admin deny list; always sent to review |
| Domain not on the allow list | link | Points per unlisted domain, credit per allow-listed one |
| Risky host | link | Shorteners, raw IP addresses, punycode or non-Latin hosts, suspicious TLDs |
| Executable or archive link | link | `.exe`, `.scr`, `.apk` and similar; archives on unlisted hosts |
| Disguised link | link | `hxxp`, `[.]`, `user@host`, invisible characters, anchor text showing another domain |
| Look-alike domain | link | Hosts imitating protected brands (`f95z0ne-login.com`, Cyrillic letters) |
| Many links or link-only post | link | Many domains in one post, or a post that is little more than a link |
| Same link repeated | behaviour | One URL several times from one member, or from several accounts |
| Same domain across threads | behaviour | One domain spread over several threads or conversations |
| Near-duplicate text | behaviour | 64-bit SimHash against the member's recent posts |
| Same post layout | behaviour | Line structure and linked domains repeated by one member or several accounts |
| Domain new to this user | behaviour | Domains the member has not linked before, and a first-ever link |
| Edit added a link | behaviour | Links added by an edit; doubled for posts older than 30 days |
| Messages to many recipients | behaviour | New conversations with many different people in an hour |
| New account or few messages | account | Young accounts and low message counts, on link posts |
| Dormant account posting links | account | Links after 180+ days of inactivity |
| Recent password or email change | account | Changes shortly before posting links |
| New network or country | account | IP range not in the member's XenForo IP log; optional country header |

Link and behaviour points are reduced for trusted groups, for replies in a member's own thread and by forum multipliers. Account points are never reduced for trusted groups, because a hijacked trusted account does the most damage.

Text inside `[QUOTE]` blocks is ignored, so quoting a spam post to warn others costs nothing. Only the sender of a conversation is scored, never the recipients. Posts without external links are not scored at all.

## Adding or removing a signal

1. Create one class in `src/addons/NSX/TrustGuard/Signal/` that implements `Core\SignalInterface`: `id()`, `label()`, `group()` and `evaluate(Context $context)`, which returns a `Hit` (points and a short reason) or `null`. Copy a small signal such as `DormantBurst.php` as a starting point.
2. Add one line for it in `Signal/Registry.php`.
3. Add its settings to `Core\Settings::DEFAULTS` and its labels to `tools/build_data.py`, then run `python tools/build_data.py`.

To remove a signal, delete its line from the registry (and optionally its class and settings). To switch one off without code changes, set its points to 0 in the options.

If a signal needs data that is not in `Core\Context` yet, add a field there and fill it in `Core\Engine` (pure data) or `Data\AccountHistory` (XenForo lookups). `ROADMAP.md` describes the signals from the design spec that are not in 0.1.0 and where each would get its data.

## Performance

- Posts without external links leave before any database work (one options read, one regular expression pass).
- For a link post: one primary-key read of the member's state row, one query for the history counters, one query on the change log and one on the IP log, all indexed. Then one upsert of the state, one multi-row upsert of the counters and, if a signal fired, one log insert.
- No network calls during posting: no DNS, no URL expansion, no GeoIP. The staff email is queued.
- Input is capped: 20,000 bytes of text and 50 links per post are examined. Larger posts go to review.
- An hourly cron removes expired rows in batches of 5,000, stopping after about two seconds.

If anything in TrustGuard throws an error, the post goes through as normal and the error appears in XenForo's server error log (fail-open). In Enforce mode, deny-list hits are still applied from the options even then.

## Privacy

- No message text is stored. URLs, domains, post layouts, conversation recipients and countries are stored only as keyed HMAC-SHA256 hashes, truncated to 8 or 4 bytes, using a secret generated at install. The hashes cannot be reversed by trying a list of known domains without that secret.
- No IP addresses are stored by TrustGuard. The new-network check reads XenForo's existing IP log and compares address ranges in memory.
- The review log stores signal names, points, short reasons (numbers and brand names only), scores and content IDs.
- Log rows are kept for 90 days and link history for 90 days by default. Everything TrustGuard holds about a member is deleted when the member is deleted.
- You may want to mention this processing (abuse prevention, legitimate interest) in your privacy policy.

## Tests

The scoring logic (link extraction, URL normalisation, fingerprints, signals, scorer, decay, action ladder) has no XenForo dependency and is covered by tests in `tests/`, including the "must catch" and "must not catch" cases from the design spec.

```
php tests/run.php
```

With PHPUnit installed you can also run `phpunit --bootstrap tests/bootstrap.php tests`. On a machine without PHP, `tools/phpwasm/` runs the same tests and `php -l` inside php-wasm (`npm install`, then `npm test` and `npm run lint`).

`python tools/check_php72.py` scans for syntax newer than PHP 7.2.

## Building

```
python tools/build_data.py      # regenerate _data/*.xml from Settings and the option labels
python tools/build_release.py   # write dist/NSX-TrustGuard-<version>.zip
```

## Uninstalling

Uninstalling drops TrustGuard's three tables and its secret. Quarantine group memberships that TrustGuard added are left in place so staff can review them; they are recorded as user group changes under the key `nsxTgQuarantine`.
