# How scoring works

This page explains how TrustGuard turns a post into a tier: which checks exist, how their points combine, how the running score decays, and what each tier does. TrustGuard is a flag system: by default a tier only decides whether an item is logged and whether moderators get a report. The numbers in the worked example come from running the real engine with the default settings (the `tests/Support/Forum.php` harness).

## What gets scored

- New replies, new threads, post edits and conversation replies, when they contain at least one external link. For edits only the links the edit added count.
- New conversations: a conversation without links only adds its recipients to the sender's "messages to many people" counter (one read, one write). It gets the full check once the sender reaches the recipient count (5 different people in an hour by default). A conversation with a link always gets the full check.
- Links to your own forum are internal and ignored.
- Staff and exempt groups are skipped, unless *Log staff posts* is on. Even then they are never actioned.

TrustGuard reads full URLs, `www.` hosts, hosts with a path, and bare host names on common TLDs (`evil.top`). Unicode and punycode forms of a host count as the same host. A link inside a quote of another member's post is set aside when the quoted post exists, was written by someone else and contains that link, so quoting spam to warn people costs nothing. Any other `[QUOTE]` content counts as written by the poster. Deny-listed links count even inside a genuine quote. Up to 128 KB of each message is scanned; if the rest looks like it holds a link, the item is raised to the report tier.

List entries match the exact host, with or without `www.`. Write `*.example.com` to include subdomains. The allow list only gives a small credit: archive, executable, suspicious-TLD, disguise and look-alike checks still run on allow-listed hosts.

## The signals

Each signal is one class in `src/addons/NSX/TrustGuard/Signal/` and belongs to one of three groups. The group decides which multipliers apply.

| Signal | Group | Default points | Fires on |
|---|---|---|---|
| Deny-listed domain | link | 40, and at least the report tier | A link to a domain on the deny list |
| Domain not on the allow list | link | 4 per domain (max 12), minus 5 per allow-listed domain (max 10) | Unlisted domains in the item |
| Shortener, raw IP, punycode or suspicious TLD | link | 10 / 15 / 12 / 5 (max 30) | Risky hosts, allow-listed or not |
| Executable or archive link | link | 12 executable, 6 archive (max 18) | File links by extension, on any host |
| Disguised link | link | 12 disguised, 5 invisible characters, 15 link text showing another domain (max 20) | `hxxp`, `[.]`, `user@host`, hidden characters |
| Look-alike of a known brand | link | 25 | Hosts imitating a protected brand name. The allow list only excuses the correct spelling |
| Many links or link-only post | link | 3 per domain over 4 (max 12); 5 for link-only | Link-heavy posts; posts too big to check are raised to the report tier |
| Same link repeated | behaviour | 8 at 3 repeats in 24 h, +4 each (max 24); 12 when 3 accounts posted it | One URL again and again |
| Same domain across threads | behaviour | 10 | One domain in 3 threads or conversations in 24 h |
| Near-duplicate text | behaviour | 8, +4 per extra match (max 20) | 64-bit SimHash close to the member's recent posts |
| Same post layout repeated | behaviour | 12 | A template used 3 times by one member, or by 3 accounts |
| Domain new to this user | behaviour | 3 per domain (max 9), +8 for the first link TrustGuard has seen from them | Unlisted domains the member has not linked before |
| Edit added a link | behaviour | 8, doubled for posts older than 30 days (max 16) | An edit that adds an unlisted link |
| Messages to many recipients | behaviour | 10 at 5 people in an hour, +2 each (max 30) | New conversations with many different people |
| New account or few messages | account | 15 / 8 / 3 under 7 / 30 / 90 days; 10 / 4 under 5 / 20 messages | Young or quiet accounts |
| Dormant account posting links | account | 12 after 180 days, 18 after 365 days | Links after a long silence |
| Recent password or email change | account | 10 within 72 h; 12 within 7 days | Changes shortly before posting links |
| New network or country | account | 6 network, 10 country | An IP range or country not seen in the member's history |

Account signals only count when the item has a link or the sender reached the recipient count, so a member who has just recovered their account can still write to staff.

## From signals to an item score

```
link      = sum of link points, never below 0      (allow-list credit stops at zero)
behaviour = sum of behaviour points
            x 0.2 for a reply in the member's own thread
            (points that come only from other accounts are capped at 8
             unless an account signal fired)
item      = (link + behaviour) x forum multiplier x trusted multiplier
          + account points                           (never reduced for trusted groups)
item      = item x 0.5 for 7 days after a staff "Clear user"
item      = clamped to 0 .. 150
```

- The forum multiplier is 1.0 unless you set one for that forum (between 0 and 5).
- The trusted multiplier is 0.3 for members of a trusted group (0.5 under Heightened), otherwise 1.
- Points that only exist because other accounts posted the same link or layout are capped at 8 for members with no account risk of their own. Nobody can push another member over a threshold by seeding a link first.
- If a signal throws an error it is skipped and the rest still score. The failure is counted, shown as a warning on the review page, and written to the server error log once an hour.

## The running score and decay

Each member has one running score, stored with the time it was last updated. On each scored item (merged into the stored row under a row lock, so two posts saved at the same moment both count):

```
running = old running x 0.5 ^ (hours since last update / half-life)
        + item x 0.5
```

The half-life is 24 hours (72 under Heightened), and the running score is capped at 150. Decay is worked out when the score is read, so no cron job is needed.

A running score of 60 drops to 30 after 24 hours and to 15 after 48 hours. Under Heightened the same 60 takes 72 hours to reach 30.

## From score to tier

```
decision score = the higher of (item score, running score)
```

| Tier | Normal | Heightened | Default action in Enforce mode |
|---|---|---|---|
| 0 | below 25 | below 18 | None. Logged if a check added points and the item scored at least 10 |
| 1 | 25 | 18 | Logged on the review page |
| 2 | 45 | 35 | One report in XenForo's report queue, listing the score and the main reasons |
| 3 | 65 | 50 | The report says "high confidence" |
| 4 | 85 | 70 | Same as tier 3 |

Reports are limited: at most one open report per member, one per member per 24 hours, and 20 automatic reports per hour across the board. Past the hourly limit, items are only logged and the review page shows a warning.

Every other action is opt-in, with its own "from tier" option in *Flags & actions* (all Off by default): staff alert email, approval queue, holding the member's later link posts for 24 hours, rate-limiting link posts, refusing conversations, and logout plus quarantine group. There is no ban step.

Two things raise an item to the report tier whatever the score: a deny-listed link and a post too large to check fully. In shadow mode the tier and actions are worked out and logged, and nothing is applied: no reports, nothing held.

If TrustGuard itself fails, the post goes through as if TrustGuard were not installed. The failure is counted and shown on the review page and the option pages, so a broken install does not go unnoticed.

## Worked example

A member registered four years ago with 300 messages, then went quiet. 400 days later someone logs in from a network the account never used and posts this reply in three different threads, ten minutes apart:

```
New patch, works with latest version
https://unknown-host.top/f95_patch.zip
pass: 1234
```

TrustGuard has never seen a link from this account. Normal preset, default settings, the member is in no trusted group.

### Post 1

| Signal | Group | Points |
|---|---|---|
| Domain not on the allow list (1 unlisted) | link | 4 |
| Suspicious TLD (`.top`) | link | 5 |
| Archive on an unlisted host (`.zip`) | link | 6 |
| Domain new to this user, plus first external link seen | behaviour | 3 + 8 = 11 |
| Inactive for 400 days (over 365) | account | 18 |
| Network not seen before | account | 6 |

- Link 15, behaviour 11, account 24.
- Item = (15 + 11) x 1 x 1 + 24 = **50**.
- Running = 0 + 50 x 0.5 = **25**.
- Decision = max(50, 25) = 50, so **tier 2**: one report goes to the report queue. With the opt-in actions off, the post stays visible until a moderator acts on the report.

### Post 2, ten minutes later

The domain is no longer new, and the text now matches post 1.

| Signal | Group | Points |
|---|---|---|
| Link checks as before | link | 15 |
| Near-duplicate text (1 match) | behaviour | 8 |
| Dormant and new network as before | account | 24 |

- Item = (15 + 8) + 24 = **47**.
- Running = 25 x 0.5^(10 min / 24 h) + 47 x 0.5 = 24.88 + 23.5 = **48.4**.
- Decision = 48.4, **tier 2**. No second report: the member already has an open report (moderators see one report per member, not one per post).

### Post 3, ten minutes later

Now the repeat checks reach their counts.

| Signal | Group | Points |
|---|---|---|
| Link checks as before | link | 15 |
| Same link repeated (3 times in 24 h) | behaviour | 8 |
| Same domain across threads (3 threads) | behaviour | 10 |
| Near-duplicate text (2 matches: 8 + 4) | behaviour | 12 |
| Same post layout (3 times) | behaviour | 12 |
| Dormant and new network as before | account | 24 |

- Item = (15 + 42) + 24 = **81**.
- Running = 48.4 x 0.5^(10 min / 24 h) + 81 x 0.5 = 48.17 + 40.5 = **88.7**.
- Decision = 88.7, **tier 4**. Still one report. The review page shows all three posts with their chips, so the moderator handling the report can see the campaign. If the board has opted in, tier 4 could also log the member out and add the quarantine group.

### The same posts under Heightened

Points and caps x 1.5 and lower thresholds: post 1 scores 75 (link 22.5, behaviour 16.5, account 36) and reaches tier 4 straight away, so the first report already says "high confidence".

### A trusted uploader

A member of a trusted group posts three mirrors on allow-listed hosts (mega.nz, pixeldrain.com, gofile.io). The allow-list credit is -10 and link points cannot go below zero, so the item scores **0**. A later post with one link to a host they have never used scores (4 + 3) x 0.3 = **2.1**, well under tier 1. A single `.zip` link on an allow-listed file host from an ordinary aged account scores the archive points (6) minus the credit and stays far below the report tier.

## Where to change things

- Points, caps, windows and counts: [CONFIGURATION.md](CONFIGURATION.md).
- The formula: `Core/Scorer.php`, `Core/UserScore.php`, `Core/ActionLadder.php`.
- The Heightened changes: `Core/Settings.php`, `applyHeightened()`.
- New signals: [ADDING_A_CHECK.md](ADDING_A_CHECK.md).
