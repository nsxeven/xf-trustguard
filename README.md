# TrustGuard for XenForo 2.2 / 2.3

TrustGuard scores posts, edits and private conversations that contain external links, and holds the risky ones for staff review. It is aimed at one problem: old accounts with no two-step login that get taken over and used to post malware, phishing or ad-fraud links.

XenForo's built-in spam checks mostly look at new accounts (registration checks, and content checks for the first few messages). A hijacked account with years of history and hundreds of posts passes those. TrustGuard looks at what the account is doing now compared with what it normally does: sudden links after a long silence, the same link in many threads, new domains, link shorteners, look-alike domains, edits that add links to old posts, messages sent to many strangers.

It never bans anyone. The strongest automatic action is a reversible quarantine, and that is off by default.

- Add-on ID: `NSX/TrustGuard`
- Requires XenForo 2.2.0 or later and PHP 7.2 or later
- Licence: MIT (see `LICENSE`)
- Author: NSX Studios

> Status: 0.1.0 has not yet been installed on a real XenForo board. The scoring logic is covered by unit tests and two independent reviews (`review/`), but the XenForo integration (class extensions, options, templates, tables) still needs checking on a test install. `VERIFY.md` lists every XenForo API and table name the add-on relies on and what to look for. `docs/preview/` has static mock-ups of the options and review pages.

## Install

1. Download `NSX-TrustGuard-0.1.0.zip` from `dist/` (or build it with `python tools/build_release.py`).
2. In the admin control panel go to **Add-ons**, choose **Install/upgrade from archive** and select the zip. Or upload the contents of the zip's `upload/` folder to your forum root and install **TrustGuard** from the add-ons list.
3. Give the **Use TrustGuard review page** admin permission to the administrators who will review events.
4. Open **Setup > Options > TrustGuard 7. Trusted groups & exemptions** and choose your trusted groups (uploaders, developers, translators). Check **TrustGuard 8. Domain lists**. The mode is already **Shadow**.

Try it on a staging copy of the forum first if you have one.

## Start in shadow mode

In Shadow mode every post with an external link is scored, and the notable ones are logged, but nothing is held, refused or changed. Leave it like that for one to two weeks:

- TrustGuard's per-user link history starts empty. During the first days many members get "new domain" and "first link" points simply because the add-on has not seen them post links yet. Shadow mode lets that history build up without bothering anyone.
- Read the review page every day or two. Look for members who reached tier 1 or higher and should not have. Usually the fix is adding a domain to the allow list, adding a group to the trusted groups, or lowering one check's points.
- When tier 1 and tier 2 events are nearly all genuine problems, switch the mode to **Enforce**. Leave tier 4 containment off until tier 3 rarely catches innocent members.

## Settings tour

Settings are split into ten option groups, listed together under Setup > Options in this order. Every option has a plain label with its unit (points, hours, days) and an explanation that ends with the default.

1. **Status & mode**: Off / Shadow / Enforce, the Normal or Heightened preset, and how many hours Heightened stays on before the hourly cron switches it back (72 by default; 0 keeps it on).
2. **Action thresholds**: the four tier scores and what each tier does, the link hold period, the staff alert email, and the switch for tier 4 containment.
3. **Link checks**: points for unlisted and deny-listed domains, shorteners, raw IPs, non-Latin hosts, suspicious TLDs, executables, archives, disguised links, misleading link text, brand look-alikes and link-only posts.
4. **Repeat & duplicate checks**: same link, same link from several accounts, same domain across threads, near-duplicate text, repeated layout, new domains, edits that add links.
5. **Account & login checks**: young accounts, few messages, dormant accounts, recent password or email change, new network or country.
6. **DM checks**: conversations started with many different people.
7. **Trusted groups & exemptions**: trusted and exempt user groups (group pickers), the trusted multiplier, the quarantine group, staff logging.
8. **Domain lists**: allow list, deny list, shorteners, suspicious TLDs, protected brand names. Lists are checked when saved (valid host names, at most 500 entries).
9. **Data & privacy**: how long the review log and link history are kept, and the score from which items below tier 1 are logged.
10. **Advanced**: caps, time windows, repeat counts, the Heightened values, forum multipliers, file extensions, the country header.

Set any check's points to 0 to turn it off. Tier scores must rise from tier 1 to tier 4; the options page refuses anything else.

### Action ladder

| Tier | Default score | What happens in Enforce mode |
|---|---|---|
| 0 | below 25 | Logged if it scored at least "Log items from" (10) |
| 1 | 25 | Post or thread goes to the approval queue; a conversation is refused with a neutral message |
| 2 | 45 | Also: every link post from this member is held for review for 24 hours |
| 3 | 65 | Also: email alert to staff (at most one per member per 6 hours) |
| 4 | 85 | Also, if containment is on and a quarantine group is chosen: log out on all devices and add the quarantine group |

The score used is the higher of the item's own score and the member's running score, which halves every 24 hours. A link to a deny-listed domain always goes to review. Staff and exempt groups are never actioned. A conversation without links whose recipients are all staff is never refused, so a member who has just recovered their account can always report it. Members only see XenForo's normal "awaiting approval" notice or the neutral conversation message; scores and signal names are never shown to them.

## Presets

- **Normal**: the values in the option groups.
- **Heightened**: for an active spam wave. Uses the Heightened thresholds (18 / 35 / 50 / 70), multiplies signal points and caps by 1.5, lowers every repeat count by one, keeps scores for 72 hours instead of 24 and uses a milder trusted-group discount. It switches itself back to Normal after the configured number of hours.

## Review page

**Logs > TrustGuard review** is a table of scored items, newest first: time, member, where it was posted, score (item and running), tier, the three strongest signals as coloured chips (hover for the reason, for example "Inactive for 412 days before this visit"), what was done, and a **Clear user** button. Filters: tier (default tier 1 and up), period (24 hours, 7 days, 30 days, everything kept) and whether to include cleared items. Pages hold 50 rows.

**Clear user** marks all of that member's open events as reviewed, resets their score and link hold, removes the quarantine group if TrustGuard added it, and halves their scores for the next 7 days. It does not approve or delete the content; do that in the approval queue as usual. The button sends a POST with XenForo's CSRF token.

## Signals in 0.1.0

| Signal | Group | What it looks at |
|---|---|---|
| Deny-listed domain | link | Admin deny list; always sent to review |
| Domain not on the allow list | link | Points per unlisted domain, credit per allow-listed one |
| Risky host | link | Shorteners, raw IP addresses, punycode or non-Latin hosts, suspicious TLDs |
| Executable or archive link | link | `.exe`, `.scr`, `.apk` and similar; archives on unlisted hosts |
| Disguised link | link | `hxxp`, `[.]`, `[:]`, `user@host`, invisible characters, link text showing another domain |
| Look-alike domain | link | Hosts imitating protected brands (`f95z0ne-login.com`, Cyrillic letters, `pixeldrian`) |
| Many links or link-only post | link | Many domains in one post, a post that is little more than a link, posts too large to check |
| Same link repeated | behaviour | One URL several times from one member, or from several accounts |
| Same domain across threads | behaviour | One domain (or one allow-listed URL) spread over several threads or conversations |
| Near-duplicate text | behaviour | 64-bit SimHash against the member's recent posts |
| Same post layout | behaviour | A structured template repeated by one member or several accounts |
| Domain new to this user | behaviour | Domains the member has not linked before, and a first-ever link |
| Edit added a link | behaviour | Links added by an edit; doubled for old posts |
| Messages to many recipients | behaviour | New conversations with many different people in an hour |
| New account or few messages | account | Young accounts and low message counts |
| Dormant account posting links | account | Links after 180+ days of inactivity |
| Recent password or email change | account | Changes shortly before posting links |
| New network or country | account | IP range not in the member's IP log before their previous visit; optional country header |

How the groups combine:

- Link and behaviour points are reduced for trusted groups, for replies in a member's own thread and by forum multipliers. Account points are never reduced for trusted groups, because a hijacked trusted account does the most damage.
- Account points only count on items with an external link or on mass messages.
- Points that come only from other accounts' posts (a link or layout several accounts used) are capped at 8 unless the member shows risk of their own, so nobody can raise another member's score by seeding a link first.
- Allow-listed hosts get a small credit, but repeats of the same file link on them still count at half weight, because file hosts can carry malware too.

What is read from a post:

- Full URLs, `www.` hosts, hosts with a path, and bare host names on common TLDs (`evil.top`). Unicode and punycode forms of a host are treated as the same host, in links and in the lists.
- Quotes from another member's post are ignored when the quoted post exists, was written by someone else and contains the link, so quoting spam to warn others costs nothing. Any other `[QUOTE]` content counts as written by the poster. Deny-listed links are reviewed even inside a genuine quote.
- Up to 128 KB of each message is scanned. If the rest of a longer message looks like it holds a link, the item goes to review.

Only the sender of a conversation is scored, never the recipients. Posts without external links are not scored at all.

## Adding or removing a signal

1. Create one class in `src/addons/NSX/TrustGuard/Signal/` that implements `Core\SignalInterface`: `id()`, `label()`, `group()` and `evaluate(Context $context)`, which returns a `Hit` (points and a short reason) or `null`. Copy a small signal such as `DormantBurst.php` as a starting point.
2. Add one line for it in `Signal/Registry.php`.
3. Add its settings to `Core\Settings::DEFAULTS` and its labels to `tools/options_spec.py`, then run `python tools/build_data.py`.

To remove a signal, delete its line from the registry (and optionally its class and settings). To switch one off without code changes, set its points to 0 in the options.

If a signal needs data that is not in `Core\Context` yet, add a field there and fill it in `Core\Engine` or `Core\HistoryPlanner` (pure logic), or `Data\AccountHistory` plus `Core\AccountFacts` (XenForo records). `ROADMAP.md` describes the signals from the design spec that are not in 0.1.0 and where each would get its data.

## Performance

- Posts without external links leave before any database work (one options read, one bounded regex pass).
- For a link post: the secret (data registry), one primary-key read of the member's state row, one query for the history counters, one on the change log and one on the IP log, all indexed; a quoted post adds one lookup. Then one upsert of the state, one multi-row upsert of the counters and, for notable items, one log insert.
- No network calls during posting: no DNS, no URL expansion, no GeoIP. The staff email is queued.
- Input is bounded: 128 KB of text, 400 regex matches and 50 links per message, and length limits inside the BBCode patterns.
- An hourly cron removes expired rows in batches of 5,000, stopping after about two seconds.

Scoring is fail-open: if anything in TrustGuard throws, the post goes through and the error appears in XenForo's server error log. A signal that fails is skipped and reported once per request. Two rules stay in force in Enforce mode even then: deny-listed links, and link posts from a member whose link hold is running, still go to review.

## Privacy

- No message text is stored. URLs, domains, post layouts, conversation recipients and countries are stored only as keyed HMAC-SHA256 hashes, truncated to 8 or 4 bytes, using a secret generated at install. If the secret goes missing, a new one is created, the old hashes are deleted and an error is logged.
- No IP addresses are stored by TrustGuard. The new-network check reads XenForo's existing IP log and compares address ranges in memory.
- The review log stores signal names, points, short reasons (numbers and brand names only), scores and content IDs.
- Log rows are kept for 90 days and link history for 90 days by default. When a member is deleted, everything TrustGuard holds about them is deleted too, including their hashed ID inside shared counters; failed cleanups are retried by the hourly cron.
- You may want to mention this processing (abuse prevention, legitimate interest) in your privacy policy.

## Tests

The scoring logic (link extraction, URL and host normalisation, punycode, fingerprints, signals, scorer, decay, action ladder, account facts, option checks, review-row formatting) has no XenForo dependency and is covered by tests in `tests/`: the "must catch" and "must not catch" cases from the design spec, and one regression test per finding from the two reviews (`tests/ReviewFindingsTest.php`).

```
php tests/run.php
```

With PHPUnit installed you can also run `phpunit --bootstrap tests/bootstrap.php tests`. On a machine without PHP, `tools/phpwasm/` runs the same tests and `php -l` inside php-wasm (`npm install`, then `npm test` and `npm run lint`).

`python tools/check_php72.py` scans for syntax newer than PHP 7.2.

## Building

```
python tools/build_data.py      # regenerate _data/*.xml from Settings and tools/options_spec.py
python tools/build_preview.py   # regenerate docs/preview/*.html
uv run --with playwright python tools/screenshot_preview.py [chrome.exe]   # PNG screenshots of the preview
python tools/build_release.py   # write dist/NSX-TrustGuard-<version>.zip
```

## Uninstalling

Uninstalling drops TrustGuard's three tables, its secret and its registry keys. Quarantine group memberships that TrustGuard added are left in place so staff can review them; they are recorded as user group changes under the key `nsxTgQuarantine`.
