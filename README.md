# TrustGuard for XenForo

Flags link spam from hijacked old accounts on XenForo 2.2 and 2.3, through the report queue your moderators already work.

![Licence: MIT](https://img.shields.io/badge/licence-MIT-blue.svg)
![XenForo 2.2 | 2.3](https://img.shields.io/badge/XenForo-2.2%20%7C%202.3-1d3c66.svg)
![PHP 7.2+](https://img.shields.io/badge/PHP-7.2%2B-777bb4.svg)
![Status: beta, untested on live boards](https://img.shields.io/badge/status-beta%20%7C%20untested%20on%20live%20boards-orange.svg)

![The TrustGuard review page (static preview)](docs/preview/review.png)

*The review page. Every screenshot here comes from the static preview in `docs/preview/`, not from a live board.*

> **Status.** Version 0.1.0 has not been installed on a real XenForo board yet. The scoring code has 123 unit tests and has been through a code review, a security review and an independent audit (`review/`). The parts that talk to XenForo (class extensions, options, templates, tables) still need checking on a test install. [VERIFY.md](VERIFY.md) lists every XenForo call the add-on makes and what to look for. Please try it on a staging copy first.

## Contents

- [Why](#why)
- [Features](#features)
- [How it works](#how-it-works)
- [Requirements](#requirements)
- [Quick start](#quick-start)
- [Your first weeks in shadow mode](#your-first-weeks-in-shadow-mode)
- [Configuration](#configuration)
- [The review page](#the-review-page)
- [Threat level: Low, Normal, High](#threat-level-low-normal-high)
- [Performance](#performance)
- [Privacy and data](#privacy-and-data)
- [FAQ and troubleshooting](#faq-and-troubleshooting)
- [Roadmap](#roadmap), [Contributing](#contributing), [Security](#security), [Licence](#licence)

## Why

Most of XenForo's spam checks look at new accounts: CAPTCHA and blocklists at signup, and content checks on a member's first few messages. When someone takes over an account with years of history and hundreds of posts, none of those checks run again, so the account can post malware or phishing links like any trusted member. TrustGuard compares what the account does now with what it normally does.

It is a flag system and a baseline safeguard, not a gatekeeper. It adds nothing to your moderators' workflow: members report posts, moderators work the report queue, and TrustGuard files a few reports of its own into that same queue when a post or account clearly looks like spam or a takeover. Everything else is only logged. [FINDINGS.md](FINDINGS.md) explains which XenForo protections apply to whom, with sources.

## Features

- Checks new replies, new threads, edits, new conversations and conversation replies that contain external links. Message count and account age exempt nobody. Posts without links are skipped before any database work (an option checks everything).
- 18 checks, each in its own small class: unlisted, deny-listed and look-alike domains, link shorteners, raw IPs, punycode hosts, suspicious TLDs, executable and archive links, disguised links, the same link or post layout repeated, one domain spread over many threads, near-duplicate text, edits that add links to old posts, messages to many strangers, dormant accounts that start posting links, recent password or email changes, and new networks or countries.
- One score from 0 to 100 per item, with three levels: OK (below 40), Watch (40 to 69, logged on the review page) and Report (70 and up, one report into XenForo's report queue). At most one open report per member, one per member per 24 hours, and 20 per hour in total.
- A running score per member that halves every 24 hours, so slow campaigns still add up.
- One *Threat level* dial, Low / Normal / High, that moves the Watch and Report lines. High switches itself back to Normal after 72 hours.
- Each check is Off, Low, Medium or High. The point values behind them are under Advanced for those who want them.
- Approval queue, link hold, link rate limit, refusing conversations, staff email, and logout plus quarantine group are optional, all off by default. There is no ban step.
- Shadow mode (log only, no reports) is the default.
- Trusted groups (uploaders, developers) keep only 30% of their link and repeat points. Exempt groups and staff are never actioned.
- An admin review page that shows which checks fired for each member and why, and what share of scored items reached each level, so you can tune to a report rate your team can handle.
- Stores no message text and no IP addresses. URLs and domains are kept only as keyed hashes.
- No network calls while a member is posting.

## How it works

```mermaid
flowchart TD
    A[Member submits a post, thread, edit or conversation] --> B{External link in it?}
    B -- no --> Z[Saved as normal.<br/>No database work.]
    B -- yes --> C[Link extraction<br/>URLs, bare hosts, disguised links,<br/>quotes of other members set aside]
    C --> D[18 checks<br/>link, repeat, account<br/>each Off / Low / Medium / High]
    D --> E[Item points<br/>link and repeat points x multipliers<br/>+ account points]
    E --> F[Running points<br/>halved every 24 h<br/>+ half of this item]
    F --> G[Score 0-100<br/>higher of the two x 1.6, capped]
    G --> H{Threat level Normal:<br/>Watch 40 / Report 70}
    H --> M{Mode}
    M -- Shadow --> L[Logged with what would have happened.<br/>The post goes through.]
    M -- Live --> T1[Watch: logged on the review page]
    T1 --> T2[Report: one report in the report queue]
    T2 -.-> O[Optional, off by default:<br/>approval queue, link hold, rate limit,<br/>refuse conversation, staff email, quarantine]
```

| Level | Score (Normal) | What happens in Live mode (defaults) |
|---|---|---|
| OK | 0 to 39 | Nothing. Logged if a check added points and the score is at least 15 |
| Watch | 40 to 69 | Logged on the review page |
| Report | 70 to 100 | One report in XenForo's report queue, filed as your reporter account. From 90 ("Very high") it says "high confidence" |

The score is the item's points (or the member's running points, whichever is higher) times 1.6, capped at 100; [docs/HOW_SCORING_WORKS.md](docs/HOW_SCORING_WORKS.md) has the table and a worked example.

Two things raise an item to Report whatever the score: a link to a deny-listed domain and a post too large to check fully. If the hourly report limit is reached, further items are only logged and the review page says so. If TrustGuard itself fails, the post goes through as if TrustGuard were not installed; the failure is counted and shown on the review page and the option pages. A conversation with no links sent only to staff is never refused or reported, so a member who has just got their account back can always report it.

## Requirements

- XenForo 2.2.0 or later (2.3 is the main target).
- PHP 7.2 or later. The tests have run on native PHP 7.4 and 8.3 and on 8.4 in php-wasm. For 7.2 and 7.3 only a syntax scan has been done.
- MySQL or MariaDB, as XenForo itself needs.
- Optional: the PHP `intl` extension. Without it TrustGuard uses its own punycode code.

## Quick start

1. Download `NSX-TrustGuard-0.1.0.zip` from the Releases page, or build it yourself with `python tools/build_release.py` (it lands in `dist/`).
2. In the admin control panel go to *Add-ons*, choose *Install/upgrade from archive* and pick the zip. Or upload the contents of the zip's `upload/` folder to your forum root and install *TrustGuard* from the add-on list.
3. Under *Users > Administrators*, give the *Use TrustGuard review page* permission to the admins who will read the log.
4. Open *Setup > Options > TrustGuard 1. Status & mode*. It should say *Shadow (log only)*, *Links only* and *Normal*. Leave it there for now.

   ![Status & mode options](docs/img/options-01-status.png)

5. Register a plain member account for the reports, for example "TrustGuard", and enter it as *Reporter account* in *TrustGuard 2. Reports*.
6. In *TrustGuard 3. Trust & domain lists*, pick the groups that post many links for good reasons (uploaders, developers, translators), and add the file hosts your members use to the allow list.

   ![Trust & domain lists](docs/img/options-03-trust.png)

Events now appear under *Logs > TrustGuard review*. [docs/INSTALL.md](docs/INSTALL.md) has the same steps in more detail, with upgrading and uninstalling.

## Your first weeks in shadow mode

In shadow mode every post with an external link is scored and the notable ones are logged. No report is filed, nothing is held, refused or changed, and no email is sent.

- Days 1 to 3: TrustGuard starts with no link history, so many members get "domain new to this user" and "first external link seen" points the first time it sees them post a link. Expect noise and don't tune yet.
- Days 3 to 14: read the review page once a day. The panel at the top shows what share of scored items reached each level. Report is what would become reports: for each of those, ask whether a moderator would act on the report. If not, look at the check chips. Most false alarms go away when you add a domain to the allow list, add a group to the trusted groups, or set one check to Low.
- When nearly every Report item is worth a report and the rate is one your team can absorb, switch the mode to *Live*. With the defaults that only turns on reports. Leave the optional actions off until the reports are reliably right.

[docs/ROLLOUT.md](docs/ROLLOUT.md) has a day-by-day checklist, including when to use the High threat level during a spam wave.

## Configuration

The settings are in eight option groups under *Setup > Options*. The first six hold the 11 settings most boards need:

| # | Group | What is in it |
|---|---|---|
| 1 | Status & mode | Mode (Off, Shadow, Live), Check scope (Links only, All posts and DMs), Threat level (Low, Normal, High) |
| 2 | Reports | Reporter account, most automatic reports per hour |
| 3 | Trust & domain lists | Trusted groups, allow list, deny list |
| 4 | Link checks | Off / Low / Medium / High for each link check |
| 5 | Repeat checks | The same for repeated links, text, layouts, new domains, edits and mass messages |
| 6 | Account checks | The same for young, dormant, recently changed and new-network accounts |
| 7 | Optional actions | Staff email, approval queue, link hold, rate limit, refusing conversations, logout and quarantine. All off |
| 8 | Advanced | Point values, the Normal lines, windows, counts, exempt groups, retention, extra lists, forum multipliers |

![Link checks](docs/img/options-04-links.png)

| Setting | Group | Default | Notes |
|---|---|---|---|
| Mode | 1 | Shadow | Switch to Live after one or two weeks |
| Check scope | 1 | Links only | Items without an external link cost nothing. *All posts and DMs* also checks text-only spam, at a few queries per post |
| Threat level | 1 | Normal | Low for fewer reports, High during a spam wave |
| Reporter account | 2 | empty | Reports are filed as this member. Without it nothing is reported and the review page warns |
| Most automatic reports per hour | 2 | 20 | Past this, items are only logged |
| Trusted user groups | 3 | none | Their link and repeat points are multiplied by 0.3 |
| Allow list | 3 | 18 file and store hosts | mega.nz, pixeldrain.com, gofile.io, patreon.com, github.com and others |
| Deny list | 3 | empty | Any non-staff link to these is raised to Report. `*.example.com` includes subdomains |
| Each check | 4 to 6 | Medium | Off skips it; Low halves its points; High multiplies them by 1.5 |

[docs/CONFIGURATION.md](docs/CONFIGURATION.md) walks through all eight groups with a screenshot of each.

## The review page

*Logs > TrustGuard review* lists scored items, newest first. Above the list, a panel shows how many scored items reached each level in the last 24 hours and 7 days (counts and percentages), how many reports were filed, and a short tuning hint. Warnings appear above it when the hourly report limit was reached, when checks were skipped because of errors, or when reports are on without a reporter account.

Each row shows:

- when it happened, the member, and where (post, thread or conversation);
- the score from 0 to 100, and the member's running score;
- the level: Watch, Report or Very high;
- the three strongest checks as chips with their points (hover a chip for the reason, for example "Inactive for 412 days before this visit");
- what was done: reported, not reported and why (open report, cooldown, hourly limit), any optional action, or "logged only" in shadow mode;
- a *Clear user* button.

Filters at the top: level (default *Watch and up*), period (24 hours, 7 days, 30 days, everything kept) and *Include cleared*. Pages hold 50 rows, with Newer and Older links.

*Clear user* marks the member's open events as reviewed, resets their running score, link hold and rate limit, removes the quarantine group if TrustGuard added it, and halves their scores for the next 7 days. It does not close reports or approve posts. Do that in the report queue or approval queue as usual.

Members never see scores, check names or reports. With the defaults they see nothing at all. If you turn on optional actions they see XenForo's normal "awaiting approval" notice, or "Your message could not be sent right now" when a conversation is refused.

## Threat level: Low, Normal, High

| | Low | Normal | High |
|---|---|---|---|
| Watch from | 50 | 40 | 30 |
| Report from | 85 | 70 | 55 |
| Very high from | 95 | 90 | 80 |

Only the lines move; the points stay the same. Use Low if reports come in faster than your team wants, High during an active spam wave. High switches back to Normal after 72 hours (*Switch High back to Normal after*, Advanced). The Normal lines are Advanced options too.

## Performance

<!-- BENCH -->
Sandbox benchmark on a desktop (i5-14400, native PHP 8.3 and 7.4, MariaDB 11.4 with 1M-row tables), default settings. Not measured on XenForo itself; TrustGuard's cost comes on top of XenForo's own.

| | |
|---|---|
| Post without external links (about 70% of posts) | **0 queries**, about **0.17 ms** of PHP |
| Post with links | about **0.5 to 0.7 ms** of PHP, 5 indexed reads, **one write transaction** |
| Whole link-post check on MariaDB (median) | **3.3 ms** (was 6.6 ms before writes were batched) |
| Hourly prune with nothing to delete | **under 1 ms** (was 1.4 to 2.1 s with a 1.66M-record lock) |
| At F95's public post rate (at most 12,700 posts a day, DMs at 1x to 3x) | **0.016 to 0.027%** of one CPU core, **0.9 to 1.8** statements a second on average |
| Add-on tables at steady state (counters + review log) | about **150 to 260 MB**, plus about 230 bytes per active member |

Method, before/after figures, projection and limits: [docs/benchmark/BENCHMARK.md](docs/benchmark/BENCHMARK.md).
<!-- /BENCH -->

What the code does:

- A post without external links returns before any database work: one options read and one bounded regex pass.
- A post with a link reads the per-install secret, the member's state row (by primary key), the history counters (one query), the change log and the IP log, all through indexes. A quoted post adds one lookup. After save it writes the counters (one multi-row upsert), merges the state row under a row lock, bumps the hourly level count and, for notable items, adds one log row, all in one transaction. [VERIFY.md](VERIFY.md) item 52 asks you to confirm the query count on a live board.
- With *All posts and DMs*, a new conversation without links to fewer than 5 people in an hour only reads and writes the sender's fan-out counter.
- With the default *Links only* scope, posts, edits and conversations without an external link are skipped before any database work; with *All posts and DMs* a text-only post costs about as much as a link post.
- Reports are only filed for Report and up, at most 20 per hour by default.
- No DNS, URL expansion or GeoIP during posting. The optional staff email goes through XenForo's mail queue.
- Input is bounded: 128 KB of text, 400 regex matches and 50 links per message.
- An hourly cron deletes expired rows in batches of 5,000 through indexes, with its own time budget for each table, and works through deleted members for up to one second.

## Privacy and data

- No message text is stored.
- URLs, domains, post layouts, conversation recipients and countries are stored only as HMAC-SHA256 hashes, cut to 8 bytes (4 for country codes), keyed with a secret made at install. If the secret goes missing, TrustGuard makes a new one, deletes the old hashes and logs an error.
- TrustGuard stores no IP addresses. The new-network check reads XenForo's own IP log and compares address ranges in memory.
- The review log keeps signal names, points, short reasons (numbers and brand names only), scores and content IDs.
- The log and the link history are kept for 90 days by default, and never more than 365 days.
- When a member is deleted, everything TrustGuard holds about them goes too, including their hashed ID inside shared counters. The hourly cron does this, a bounded amount per run.
- Reports TrustGuard files are ordinary XenForo reports: they hold the score and the reasons, never the URLs.
- You may want to mention this processing (abuse prevention, legitimate interest) in your privacy policy.

## FAQ and troubleshooting

**Will this flood my moderators?**
It should not, and you control it. In shadow mode (the default) it files no reports at all, and you can watch the level panel for as long as you like before switching. In Live mode only Report (70 and up) becomes a report, a member with an open report gets no second one, a member gets at most one per 24 hours, and the whole board gets at most 20 per hour (*Most automatic reports per hour*). Past the limit items are only logged and the review page shows a warning. If the reports are not worth acting on, set the threat level to Low or turn down the checks behind them; nothing else changes for your moderators.

**It flagged a legit uploader. What do I change?**
Open the review page and look at the chips on their row. If the points come from link and repeat checks (unlisted domain, same link repeated, domain spread), add their group to *Trusted user groups*, which keeps 30% of those points, and add their file hosts to the allow list. Then press *Clear user* and close the report as usual. Archive links on file hosts still score a little even when the host is allow-listed, but a single one from an ordinary aged account stays far below Report. If account checks fired (dormant, password changed, new network), something about the account itself changed. Trusted status never reduces account points, because a hijacked trusted account does the most damage. Check with the member before you clear them.

**How do I exempt a group completely?**
Add it to *Exempt user groups* (Advanced). Exempt members and staff are never actioned. They are not scored at all unless you turn on *Log staff posts*, which logs them without acting.

**Nothing gets flagged.**
Check these in order. The mode is not *Off*, and for reports it is *Live* with a *Reporter account* set. The review page shows *Watch and up* and the last 7 days by default, so pick *All (including logged)*. With *Links only* only posts with external links are scored, and links to your own forum count as internal. Items below Watch are logged only if a check added points and the score reached *Log items from* (15). Staff posts are skipped. Last, look in *Logs > Server error log* for lines starting with "TrustGuard".

**Conversation checks show nothing.**
Only the sender is scored, never the recipients. A new conversation with a link is scored. With the default *Links only* scope a conversation without links is not looked at, so a mass message without links never shows up. With *All posts and DMs*, one without links only adds its recipients to the sender's counter until they reach the recipient count (5 different people in an hour by default), and from then on it is scored too. Replies are scored only when they contain a link. If XenForo's conversation service on your version is not what TrustGuard expects, it skips the check and counts it as a failed check (see the warning on the review page). See [VERIFY.md](VERIFY.md) items 20 to 23.

**A member says their post is stuck "awaiting approval".**
With the default settings TrustGuard never holds posts, so look elsewhere first. If you turned on the approval queue, link hold or rate limit, approve it in XenForo's approval queue; *Clear user* on the review page ends a running hold or rate limit.

**Members on mobile keep getting "new network" points.**
Mobile networks change address ranges often, so that check is only worth 6 points. Set *New network or country* to Low or Off in *Account checks* if it still causes noise.

**Can it ban someone by mistake?**
No. There is no ban step, and by default TrustGuard only reports. The strongest opt-in action is logout on all devices plus a quarantine group. It is off by default and needs a quarantine group you create. *Clear user* removes the group again. Whether the logout really ends every session is still on the [VERIFY.md](VERIFY.md) list (item 40).

**Does it send data anywhere?**
No. TrustGuard makes no network calls. Reports stay on your board; the only outgoing message is the optional staff email, sent through XenForo's mail queue.

**I set the threat level to High and forgot about it.**
The hourly cron switches it back to Normal after 72 hours by default and writes a line to the server error log. Set *Switch High back to Normal after* to 0 if you want it to stay on.

**How do I uninstall?**
Uninstall it from the add-on list as usual. TrustGuard drops its five tables, its secret and its registry keys. Reports it filed stay in the report queue. Quarantine group memberships it added stay in place so staff can review them; they are stored as user group changes under the key `nsxTgQuarantine`. Clear those members first if you want them gone.

## Roadmap

[ROADMAP.md](ROADMAP.md) lists the checks from the design spec that are not in 0.1.0 (login-time signals, link velocity, signature links, open redirects and more) and where each would get its data. Adding one takes three steps: [docs/ADDING_A_CHECK.md](docs/ADDING_A_CHECK.md).

## Contributing

Bug reports, false-positive reports and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) first. If you have run TrustGuard on a real 2.2 or 2.3 board, results against [VERIFY.md](VERIFY.md) help more than anything else.

Run the tests with `php tests/run.php`. Without PHP, use `tools/phpwasm/` (`npm install`, then `npm test`).

## Security

Please don't report vulnerabilities in public issues. See [SECURITY.md](SECURITY.md).

## Licence

MIT. See [LICENSE](LICENSE).

## Credits

Made by NSX Studios. The design draws on XenForo's public documentation and the research in `research/`. The README layout follows the projects listed in [docs/README_STUDY.md](docs/README_STUDY.md).
