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
- [Presets: Normal and Heightened](#presets-normal-and-heightened)
- [Performance](#performance)
- [Privacy and data](#privacy-and-data)
- [FAQ and troubleshooting](#faq-and-troubleshooting)
- [Roadmap](#roadmap), [Contributing](#contributing), [Security](#security), [Licence](#licence)

## Why

Most of XenForo's spam checks look at new accounts: CAPTCHA and blocklists at signup, and content checks on a member's first few messages. When someone takes over an account with years of history and hundreds of posts, none of those checks run again, so the account can post malware or phishing links like any trusted member. TrustGuard compares what the account does now with what it normally does.

It is a flag system and a baseline safeguard, not a gatekeeper. It adds nothing to your moderators' workflow: members report posts, moderators work the report queue, and TrustGuard files a few reports of its own into that same queue when a post or account clearly looks like spam or a takeover. Everything else is only logged. [FINDINGS.md](FINDINGS.md) explains which XenForo protections apply to whom, with sources.

## Features

- Scores new replies, new threads, edits, new conversations and conversation replies that contain external links. Message count and account age exempt nobody.
- 18 checks ("signals"), each in its own small class: unlisted, deny-listed and look-alike domains, link shorteners, raw IPs, punycode hosts, suspicious TLDs, executable and archive links, disguised links, the same link or post layout repeated, one domain spread over many threads, near-duplicate text, edits that add links to old posts, messages to many strangers, dormant accounts that start posting links, recent password or email changes, and new networks or countries.
- A running score per member that halves every 24 hours, so slow campaigns still add up.
- Four tiers. By default tier 1 is logged and tier 2 and up files one report into XenForo's report queue, with the score and the reasons in plain words. At most one open report per member, one per member per 24 hours, and 20 per hour in total.
- Approval queue, link hold, link rate limit, refusing conversations, staff email, and logout plus quarantine group are opt-in per tier, all off by default. There is no ban step.
- Shadow mode (log only, no reports) is the default.
- Normal and Heightened presets. Heightened switches itself back to Normal after 72 hours.
- Trusted groups (uploaders, developers) keep only 30% of their link and behaviour points. Exempt groups and staff are never actioned.
- An admin review page that shows which checks fired for each member and why, and what share of scored posts reached each tier, so you can tune to a flag rate your team can handle.
- Every weight, threshold and time window is an admin option with a plain label and its default.
- Stores no message text and no IP addresses. URLs and domains are kept only as keyed hashes.
- No network calls while a member is posting.

## How it works

```mermaid
flowchart TD
    A[Member submits a post, thread, edit or conversation] --> B{External link in it?<br/>Or a new conversation?}
    B -- no --> Z[Saved as normal.<br/>No database work.]
    B -- conversation without links --> Y[Fan-out counter only,<br/>full check from 5 recipients/hour]
    B -- yes --> C[Link extraction<br/>URLs, bare hosts, disguised links,<br/>quotes of other members set aside]
    C --> D[18 signals<br/>link, behaviour, account]
    D --> E[Item score<br/>link and behaviour points x multipliers<br/>+ account points]
    E --> F[Running score<br/>old score halved every 24 h<br/>+ half of this item]
    F --> G[Decision score:<br/>the higher of the two]
    G --> H{Tier ladder<br/>25 / 45 / 65 / 85}
    H --> M{Mode}
    M -- Shadow --> L[Logged with what would have happened.<br/>The post goes through.]
    M -- Enforce --> T1[Tier 1: logged on the review page]
    T1 --> T2[Tier 2: one report in the report queue]
    T2 --> T3[Tier 3 and 4: report marked high confidence]
    T3 -.-> O[Opt-in per tier, off by default:<br/>approval queue, link hold, rate limit,<br/>refuse conversation, staff email, quarantine]
```

| Tier | Default score | What happens in Enforce mode (defaults) |
|---|---|---|
| 0 | below 25 | Nothing. Logged if a check added points and the item scored at least 10 |
| 1 | 25 | Logged on the review page |
| 2 | 45 | One report in XenForo's report queue, filed as your reporter account |
| 3 | 65 | The report says "high confidence" |
| 4 | 85 | Same as tier 3 |

Two things raise an item to the report tier whatever the score: a link to a deny-listed domain and a post too large to check fully. If the hourly report limit is reached, further items are only logged and the review page says so. If TrustGuard itself fails, the post goes through as if TrustGuard were not installed; the failure is counted and shown on the review page and the option pages. A conversation with no links sent only to staff is never refused or reported, so a member who has just got their account back can always report it.

[docs/HOW_SCORING_WORKS.md](docs/HOW_SCORING_WORKS.md) explains the maths with a worked example and lists every signal.

## Requirements

- XenForo 2.2.0 or later (2.3 is the main target).
- PHP 7.2 or later. The tests have run on native PHP 7.4 and 8.3 and on 8.4 in php-wasm. For 7.2 and 7.3 only a syntax scan has been done.
- MySQL or MariaDB, as XenForo itself needs.
- Optional: the PHP `intl` extension. Without it TrustGuard uses its own punycode code.

## Quick start

1. Download `NSX-TrustGuard-0.1.0.zip` from the Releases page, or build it yourself with `python tools/build_release.py` (it lands in `dist/`).
2. In the admin control panel go to *Add-ons*, choose *Install/upgrade from archive* and pick the zip. Or upload the contents of the zip's `upload/` folder to your forum root and install *TrustGuard* from the add-on list.
3. Under *Users > Administrators*, give the *Use TrustGuard review page* permission to the admins who will read the log.
4. Open *Setup > Options > TrustGuard 1. Status & mode*. It should say *Shadow (log only)*. Leave it there for now.

   ![Status & mode options](docs/img/options-01-status.png)

5. Register a plain member account for the reports, for example "TrustGuard", and enter it as *Reporter account* in *TrustGuard 2. Flags & actions*.
6. In *TrustGuard 7. Trusted groups & exemptions*, pick the groups that post many links for good reasons (uploaders, developers, translators). Then look over the allow list in *TrustGuard 8. Domain lists* and add the file hosts your members use.

   ![Trusted groups & exemptions](docs/img/options-07-trust.png)

Events now appear under *Logs > TrustGuard review*. [docs/INSTALL.md](docs/INSTALL.md) has the same steps in more detail, with upgrading and uninstalling.

## Your first weeks in shadow mode

In shadow mode every post with an external link is scored and the notable ones are logged. No report is filed, nothing is held, refused or changed, and no email is sent.

- Days 1 to 3: TrustGuard starts with no link history, so many members get "domain new to this user" and "first external link seen" points the first time it sees them post a link. Expect noise and don't tune yet.
- Days 3 to 14: read the review page once a day. The panel at the top shows what share of scored posts reached each tier. Tier 2 and up is what would become reports: for each of those, ask whether a moderator would act on the report. If not, look at the signal chips. Most false alarms go away when you add a domain to the allow list, add a group to the trusted groups, or lower one check's points.
- When nearly every tier 2 item is worth a report and the rate is one your team can absorb, switch the mode to *Enforce*. With the defaults that only turns on reports. Leave the opt-in actions off until the reports are reliably right.

[docs/ROLLOUT.md](docs/ROLLOUT.md) has a day-by-day checklist, including when to use Heightened during a spam wave.

## Configuration

The settings are in ten option groups under *Setup > Options*, in this order. Every option has a plain label with its unit (points, hours, days), and its explanation ends with the default. Set any check's points to 0 to turn it off.

| # | Group | What is in it |
|---|---|---|
| 1 | Status & mode | Off, Shadow or Enforce; Normal or Heightened; when Heightened turns itself off |
| 2 | Flags & actions | The four tier scores, the reporter account, the hourly report limit, and the opt-in actions with the tier each starts at |
| 3 | Link checks | Points for what links look like: unlisted, deny-listed, shortener, raw IP, look-alike, executable and so on |
| 4 | Repeat & duplicate checks | Same link, same domain across threads, near-duplicate text, same layout, new domains, edits that add links |
| 5 | Account & login checks | Young accounts, few messages, dormant accounts, recent password or email change, new network or country |
| 6 | DM checks | Conversations started with many people in an hour |
| 7 | Trusted groups & exemptions | Trusted groups and their multiplier, exempt groups, quarantine group, staff logging |
| 8 | Domain lists | Allow list, deny list, shorteners, suspicious TLDs, protected brand names |
| 9 | Data & privacy | How long the log and link history are kept, and the lowest score that gets logged |
| 10 | Advanced | Caps, time windows, repeat counts, Heightened values, forum multipliers, file extensions, country header |

![Flags & actions](docs/img/options-02-thresholds.png)

The settings most boards will touch:

| Setting | Group | Default | Notes |
|---|---|---|---|
| Mode | 1 | Shadow | Switch to Enforce after one or two weeks |
| Preset | 1 | Normal | Heightened for spam waves |
| Switch Heightened off after | 1 | 72 hours | 0 keeps it on |
| Tier 1 / 2 / 3 / 4 | 2 | 25 / 45 / 65 / 85 points | Must rise from tier 1 to tier 4; the options page refuses anything else |
| File a report from | 2 | Tier 2 | Off means the review page only |
| Reporter account | 2 | empty | Reports are filed as this member. Without it nothing is reported and the review page warns |
| Most automatic reports per hour | 2 | 20 | Past this, items are only logged |
| Email staff, approval queue, hold links, rate limit, refuse conversations, log out and quarantine | 2 | Off | Each can start at a tier you pick |
| Trusted user groups | 7 | none | Their link and behaviour points are multiplied by 0.3 |
| Exempt user groups | 7 | none | Never actioned. Staff are always exempt |
| Allow list | 8 | 18 file and store hosts | mega.nz, pixeldrain.com, gofile.io, patreon.com, github.com and others |
| Deny list | 8 | empty | Any non-staff link to these is raised to the report tier. `*.example.com` includes subdomains |
| Protected brand names | 10 | 8 names | f95zone, patreon, subscribestar, discord, steam, mega, pixeldrain, gofile. Put your own forum's name here |
| Keep the review log for | 9 | 90 days | |
| Log items from | 9 | 10 points | Items below tier 1 are logged only from this score |

[docs/CONFIGURATION.md](docs/CONFIGURATION.md) walks through all ten groups with a screenshot of each.

## The review page

*Logs > TrustGuard review* lists scored items, newest first. Above the list, a panel shows how many scored items reached each tier in the last 24 hours and 7 days (counts and percentages), how many reports were filed, and a short tuning hint. Warnings appear above it when the hourly report limit was reached, when checks were skipped because of errors, or when reports are on without a reporter account.

Each row shows:

- when it happened, the member, and where (post, thread or conversation);
- the item score and the member's running score;
- the tier, as a coloured number;
- the three strongest signals as chips with their points (hover a chip for the reason, for example "Inactive for 412 days before this visit");
- what was done: reported, not reported and why (open report, cooldown, hourly limit), any opt-in action, or "logged only" in shadow mode;
- a *Clear user* button.

Filters at the top: tier (default *Tier 1 and up*), period (24 hours, 7 days, 30 days, everything kept) and *Include cleared*. Pages hold 50 rows, with Newer and Older links.

*Clear user* marks the member's open events as reviewed, resets their running score, link hold and rate limit, removes the quarantine group if TrustGuard added it, and halves their scores for the next 7 days. It does not close reports or approve posts. Do that in the report queue or approval queue as usual.

Members never see scores, signal names or reports. With the defaults they see nothing at all. If you turn on opt-in actions they see XenForo's normal "awaiting approval" notice, or "Your message could not be sent right now" when a conversation is refused.

## Presets: Normal and Heightened

Switch to Heightened during an active spam wave. It switches back by itself after the hours set in group 1.

| | Normal | Heightened |
|---|---|---|
| Tier 1 (log) | 25 | 18 |
| Tier 2 (report) | 45 | 35 |
| Tier 3 (high confidence) | 65 | 50 |
| Tier 4 | 85 | 70 |
| Signal points and caps | as set | x 1.5 (deny list, allow-list credit and the cross-account cap stay as they are) |
| Allow-list credit per domain | 5 | 3 |
| Repeat counts (same link, layout, spread, recipients, domains per post) | as set | one lower, never below 2 |
| Running score half-life | 24 hours | 72 hours |
| Trusted multiplier | 0.3 | 0.5 |
| Near-duplicate closeness | 3 bits | 4 bits |

The Heightened values live in group 10 (Advanced).

## Performance

<!-- BENCH -->
> **Placeholder.** Numbers from the sandbox benchmark go here. The full report will be [docs/benchmark/BENCHMARK.md](docs/benchmark/BENCHMARK.md).
<!-- /BENCH -->

What the code does, whatever the numbers turn out to be:

- A post without external links returns before any database work: one options read and one bounded regex pass.
- A post with a link reads the per-install secret, the member's state row (by primary key), the history counters (one query), the change log and the IP log, all through indexes. A quoted post adds one lookup. After save it writes the counters (one multi-row upsert), merges the state row under a row lock, bumps the hourly tier count and, for notable items, adds one log row, all in one transaction. [VERIFY.md](VERIFY.md) item 52 asks you to confirm the query count on a live board.
- A new conversation without links to fewer than 5 people in an hour only reads and writes the sender's fan-out counter.
- Reports are only filed for tier 2 and up, at most 20 per hour by default.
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
It should not, and you control it. In shadow mode (the default) it files no reports at all, and you can watch the tier panel for as long as you like before switching. In Enforce mode only tier 2 and up becomes a report, a member with an open report gets no second one, a member gets at most one per 24 hours, and the whole board gets at most 20 per hour (*Most automatic reports per hour*). Past the limit items are only logged and the review page shows a warning. If the reports are not worth acting on, raise the tier 2 score until they are; nothing else changes for your moderators.

**It flagged a legit uploader. What do I change?**
Open the review page and look at the chips on their row. If the points come from link and behaviour checks (unlisted domain, same link repeated, domain spread), add their group to *Trusted user groups*, which keeps 30% of those points, and add their file hosts to the allow list. Then press *Clear user* and close the report as usual. Archive links on file hosts still score a little even when the host is allow-listed, but a single one from an ordinary aged account stays far below the report tier. If account checks fired (dormant, password changed, new network), something about the account itself changed. Trusted status never reduces account points, because a hijacked trusted account does the most damage. Check with the member before you clear them.

**How do I exempt a group completely?**
Add it to *Exempt user groups* in group 7. Exempt members and staff are never actioned. They are not scored at all unless you turn on *Log staff posts*, which logs them without acting.

**Nothing gets flagged.**
Check these in order. The mode is not *Off*, and for reports it is *Enforce* with a *Reporter account* set. The review page shows *Tier 1 and up* and the last 7 days by default, so pick *All (including logged)*. Only posts with external links are scored, and links to your own forum count as internal. Items below tier 1 are logged only if a check added points and the score reached *Log items from* (10). Staff posts are skipped. Last, look in *Logs > Server error log* for lines starting with "TrustGuard".

**Conversation checks show nothing.**
Only the sender is scored, never the recipients. A new conversation with a link is scored; one without links only adds its recipients to the sender's counter until they reach the recipient count (5 different people in an hour by default), and from then on it is scored too. Replies are scored only when they contain a link. If XenForo's conversation service on your version is not what TrustGuard expects, it skips the check and counts it as a failed check (see the warning on the review page). See [VERIFY.md](VERIFY.md) items 20 to 23.

**A member says their post is stuck "awaiting approval".**
With the default settings TrustGuard never holds posts, so look elsewhere first. If you turned on the approval queue, link hold or rate limit, approve it in XenForo's approval queue; *Clear user* on the review page ends a running hold or rate limit.

**Members on mobile keep getting "new network" points.**
Mobile networks change address ranges often, so that check is only worth 6 points. Lower it or set it to 0 in group 5 if it still causes noise.

**Can it ban someone by mistake?**
No. There is no ban step, and by default TrustGuard only reports. The strongest opt-in action is logout on all devices plus a quarantine group. It is off by default and needs a quarantine group you create. *Clear user* removes the group again. Whether the logout really ends every session is still on the [VERIFY.md](VERIFY.md) list (item 40).

**Does it send data anywhere?**
No. TrustGuard makes no network calls. Reports stay on your board; the only outgoing message is the optional staff email, sent through XenForo's mail queue.

**I turned on Heightened and forgot about it.**
The hourly cron switches it back to Normal after 72 hours by default and writes a line to the server error log. Set *Switch Heightened off after* to 0 if you want it to stay on.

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
