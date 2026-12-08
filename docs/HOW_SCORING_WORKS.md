# How scoring works

This page explains how TrustGuard turns a post into a score from 0 to 100 and a level: which checks exist, how their points combine, how the running score decays, and what each level does. TrustGuard is a flag system: by default a level only decides whether an item is logged and whether moderators get a report. The numbers in the worked example come from running the real engine with the default settings (the `tests/Support/Forum.php` harness).

## What gets scored

*Check scope* (group 1) decides what is looked at.

**Links only** (the default):

- New replies, new threads, post edits, new conversations and conversation replies, when they contain at least one external link. For edits only the links the edit added count.
- Everything else is skipped before any database work. Text-only spam is left to member reports.

**All posts and DMs**:

- Also text-only replies, threads and conversation replies, so near-duplicate text and repeated layouts are caught without links.
- A new conversation without links only adds its recipients to the sender's "messages to many people" counter (one read, one write). It gets the full check once the sender reaches the recipient count (5 different people in an hour by default).
- Edits are still only scored when they add a link.

In both scopes:

- Links to your own forum are internal and ignored.
- Staff and exempt groups are skipped, unless *Log staff posts* is on. Even then they are never reported or actioned.

TrustGuard reads full URLs, `www.` hosts, hosts with a path, and bare host names on common TLDs (`evil.top`). Unicode and punycode forms of a host count as the same host. A link inside a quote of another member's post is set aside when the quoted post exists, was written by someone else and contains that link, so quoting spam to warn people costs nothing. Any other `[QUOTE]` content counts as written by the poster. Deny-listed links count even inside a genuine quote. Up to 128 KB of each message is scanned; if the rest looks like it holds a link, the item is raised to Report.

List entries match the exact host, with or without `www.`. Write `*.example.com` to include subdomains. The allow list only gives a small credit: archive, executable, suspicious-TLD, disguise and look-alike checks still run on allow-listed hosts.

## The checks

Each check is one class in `src/addons/NSX/TrustGuard/Signal/` and belongs to one of three lists in the options: Link checks, Repeat checks and Account checks. Each can be set to Off, Low, Medium (the default) or High. Low halves its points, High multiplies them by 1.5, Off skips the check. The point values themselves are under Advanced.

| Check | List | Points at Medium | Fires on |
|---|---|---|---|
| Deny-listed domain | (deny list) | 40, and at least Report | A link to a domain on the deny list. Switched on by adding domains |
| Domain not on the allow list | Link | 4 per domain (max 12), minus 5 per allow-listed domain (max 10) | Unlisted domains in the item |
| Shortener, raw IP, punycode or suspicious TLD | Link | 10 / 15 / 12 / 5 (max 30) | Risky hosts, allow-listed or not |
| Executable or archive link | Link | 12 executable, 6 archive (max 18) | File links by extension, on any host |
| Disguised link | Link | 12 disguised, 5 invisible characters, 15 link text showing another domain (max 20) | `hxxp`, `[.]`, `user@host`, hidden characters |
| Look-alike of a known brand | Link | 25 | Hosts imitating a protected brand name. The allow list only excuses the correct spelling |
| Many links or link-only post | Link | 3 per domain over 4 (max 12); 5 for link-only | Link-heavy posts |
| Same link repeated | Repeat | 8 at 3 repeats in 24 h, +4 each (max 24); 12 when 3 accounts posted it | One URL again and again |
| Same domain across threads | Repeat | 10 | One domain in 3 threads or conversations in 24 h |
| Near-duplicate text | Repeat | 8, +4 per extra match (max 20) | 64-bit SimHash close to the member's recent posts |
| Same post layout repeated | Repeat | 12 | A template used 3 times by one member, or by 3 accounts |
| Domain new to this user | Repeat | 3 per domain (max 9), +8 for the first link TrustGuard has seen from them | Unlisted domains the member has not linked before |
| Edit added a link | Repeat | 8, doubled for posts older than 30 days (max 16) | An edit that adds an unlisted link |
| Messages to many recipients | Repeat | 10 at 5 people in an hour, +2 each (max 30) | New conversations with many different people |
| New account or few messages | Account | 15 / 8 / 3 under 7 / 30 / 90 days; 10 / 4 under 5 / 20 messages | Young or quiet accounts |
| Dormant account posting links | Account | 12 after 180 days, 18 after 365 days | Links after a long silence |
| Recent password or email change | Account | 10 within 72 h; 12 within 7 days | Changes shortly before posting links |
| New network or country | Account | 6 network, 10 country | An IP range or country not seen in the member's history |

Account checks only count when the item has a link (or, with All posts and DMs, when the sender reached the recipient count), so a member who has just recovered their account can still write to staff.

## From checks to points

```
link      = sum of link points, never below 0      (allow-list credit stops at zero)
repeat    = sum of repeat points
            x 0.2 for a reply in the member's own thread
            (points that come only from other accounts are capped at 8
             unless an account check fired)
item      = (link + repeat) x forum multiplier x trusted multiplier
          + account points                           (never reduced for trusted groups)
item      = item x 0.5 for 7 days after a staff "Clear user"
item      = clamped to 0 .. 150
```

- Each check's points are first multiplied by its strength (Low 0.5, Medium 1, High 1.5).
- The forum multiplier is 1.0 unless you set one for that forum (between 0 and 5).
- The trusted multiplier is 0.3 for members of a trusted group, otherwise 1.
- Points that only exist because other accounts posted the same link or layout are capped at 8 for members with no account risk of their own. Nobody can push another member over a line by seeding a link first.
- If a check throws an error it is skipped and the rest still score. The failure is counted, shown as a warning on the review page, and written to the server error log once an hour.

## The running score and decay

Each member has one running score, stored with the time it was last updated. On each scored item (merged into the stored row under a row lock, so two posts saved at the same moment both count):

```
running = old running x 0.5 ^ (hours since last update / 24)
        + item x 0.5
```

The running score is capped at 150 points. Decay is worked out when the score is read, so no cron job is needed. A running score of 60 points drops to 30 after 24 hours and to 15 after 48 hours.

## From points to the 0-100 score and a level

```
points = the higher of (item, running)
score  = points x 1.6, rounded, capped at 100
```

| Points | 10 | 25 | 30 | 43.75 | 50 | 56.25 | 62.5 and up |
|---|---|---|---|---|---|---|---|
| Score | 16 | 40 | 48 | 70 | 80 | 90 | 100 |

The factor 1.6 puts the Normal lines where the old point thresholds were: Watch at 40 is 25 points, Report at 70 is about 44 points.

| Level | Low | Normal | High | What happens in Live mode (defaults) |
|---|---|---|---|---|
| OK | below 50 | below 40 | below 30 | Nothing. Logged if a check added points and the score is at least 15 |
| Watch | 50 | 40 | 30 | Logged on the review page |
| Report | 85 | 70 | 55 | One report in XenForo's report queue, listing the score and the main reasons |
| Very high | 95 | 90 | 80 | The report says "high confidence" |

*Threat level* (group 1) picks the column. High switches back to Normal after 72 hours. The Normal lines are Advanced options; Low and High move them by the amounts shown.

Reports are limited: at most one open report per member, one per member per 24 hours, and 20 automatic reports per hour across the board. Past the hourly limit, items are only logged and the review page shows a warning.

Every other action is opt-in, in *Optional actions* (all Off by default), each starting at Report or Very high: staff alert email, approval queue, holding the member's later link posts for 24 hours, rate-limiting link posts, refusing conversations, and logout plus quarantine group. There is no ban step.

Two things raise an item to Report whatever the score: a deny-listed link and a post too large to check fully. In shadow mode the level and actions are worked out and logged, and nothing is applied: no reports, nothing held.

If TrustGuard itself fails, the post goes through as if TrustGuard were not installed. The failure is counted and shown on the review page and the option pages, so a broken install does not go unnoticed.

## Worked example

A member registered four years ago with 300 messages, then went quiet. 400 days later someone logs in from a network the account never used and posts this reply in three different threads, ten minutes apart:

```
New patch, works with latest version
https://unknown-host.top/f95_patch.zip
pass: 1234
```

TrustGuard has never seen a link from this account. Normal threat level, default settings, the member is in no trusted group.

### Post 1

| Check | List | Points |
|---|---|---|
| Domain not on the allow list (1 unlisted) | Link | 4 |
| Suspicious TLD (`.top`) | Link | 5 |
| Archive link (`.zip`) | Link | 6 |
| Domain new to this user, plus first external link seen | Repeat | 3 + 8 = 11 |
| Inactive for 400 days (over 365) | Account | 18 |
| Network not seen before | Account | 6 |

- Link 15, repeat 11, account 24.
- Item = (15 + 11) x 1 x 1 + 24 = **50 points**.
- Running = 0 + 50 x 0.5 = 25 points.
- Score = 50 x 1.6 = **80**, so **Report**: one report goes to the report queue. With the optional actions off, the post stays visible until a moderator acts on the report.

### Post 2, ten minutes later

The domain is no longer new, and the text now matches post 1.

| Check | List | Points |
|---|---|---|
| Link checks as before | Link | 15 |
| Near-duplicate text (1 match) | Repeat | 8 |
| Dormant and new network as before | Account | 24 |

- Item = (15 + 8) + 24 = 47 points.
- Running = 25 x 0.5^(10 min / 24 h) + 47 x 0.5 = 24.88 + 23.5 = **48.4 points**.
- Score = 48.4 x 1.6 = **77**, Report. No second report: the member already has an open report (moderators see one report per member, not one per post).

### Post 3, ten minutes later

Now the repeat checks reach their counts.

| Check | List | Points |
|---|---|---|
| Link checks as before | Link | 15 |
| Same link repeated (3 times in 24 h) | Repeat | 8 |
| Same domain across threads (3 threads) | Repeat | 10 |
| Near-duplicate text (2 matches: 8 + 4) | Repeat | 12 |
| Same post layout (3 times) | Repeat | 12 |
| Dormant and new network as before | Account | 24 |

- Item = (15 + 42) + 24 = 81 points.
- Running = 48.4 x 0.5^(10 min / 24 h) + 81 x 0.5 = 48.17 + 40.5 = **88.7 points**.
- Score = 88.7 x 1.6 = 142, capped at **100**: **Very high**. Still one report. The review page shows all three posts with their chips, so the moderator handling the report can see the campaign. If the board has opted in, Very high could also log the member out and add the quarantine group.

### The same posts at the High threat level

The points are the same; the lines move to 30 / 55 / 80. Post 1 scores 80 and is Very high straight away, so the first report already says "high confidence".

### A trusted uploader

A member of a trusted group posts three mirrors on allow-listed hosts (mega.nz, pixeldrain.com, gofile.io). The allow-list credit is -10 and link points cannot go below zero, so the item scores **0**. A later post with one link to a host they have never used scores (4 + 3) x 0.3 = 2.1 points, a score of **3**, well under Watch. A single `.zip` link on an allow-listed file host from an ordinary aged account scores the archive points (6) minus the credit and stays far below Report.

## Where to change things

- Threat level, check strengths and lists: [CONFIGURATION.md](CONFIGURATION.md).
- Point values, caps, windows, counts and the Normal lines: the Advanced group.
- The formula: `Core/Scorer.php`, `Core/UserScore.php`, `Core/Scale.php`, `Core/ActionLadder.php`.
- New checks: [ADDING_A_CHECK.md](ADDING_A_CHECK.md).
