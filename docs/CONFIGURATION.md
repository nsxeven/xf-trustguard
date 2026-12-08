# Configuration

TrustGuard's settings are eight option groups under *Setup > Options*. Groups 1 to 6 hold the 11 settings most boards need. Group 7, Optional actions, is all off by default. Group 8, Advanced, holds point values, lines, windows, counts and extra lists. Each option's explanation on the page ends with its default. The screenshots come from the static preview in `docs/preview/`.

Some rules hold across every group:

- TrustGuard flags; it does not gatekeep. Each item gets a score from 0 to 100. Watch (40 and up at Normal) is logged; Report (70 and up) files one report into XenForo's report queue. Every action that changes what a member can do is in group 7 and off by default.
- Each check is On (Low, Medium or High) or Off. [HOW_SCORING_WORKS.md](HOW_SCORING_WORKS.md) explains how the points combine and how they map to 0-100.
- If TrustGuard hits an error, posts go through unchecked and a warning appears at the top of these pages and the review page.

## 1. Status & mode

![Status & mode](img/options-01-status.png)

What TrustGuard checks, and whether it only logs or also reports.

| Option | Default | What it does |
|---|---|---|
| Mode | Shadow (log only) | Off: nothing is checked. Shadow: items are scored and logged on the review page; no reports. Live: items that reach Report (70 of 100) get one report in the report queue. Run Shadow for one or two weeks first. |
| Check scope | Links only | Links only: posts, edits and messages without an external link are skipped before any database work, and text-only spam is left to member reports. All posts and DMs: text-only posts and conversations are checked too (near-duplicate text, repeated layout, messages to many people), at the cost of a few queries per post. |
| Threat level | Normal | Moves the lines on the 0-100 score. Low: Watch 50, Report 85. Normal: Watch 40, Report 70. High: Watch 30, Report 55, for an active spam wave; it switches back to Normal after 72 hours. |

Live mode files reports only for items at Report or above, and only with a reporter account set (group 2).

## 2. Reports

![Reports](img/options-02-reports.png)

Reports go into XenForo's normal report queue. At most one open report per member, one per member per day.

| Option | Default | What it does |
|---|---|---|
| Reporter account | empty | User name the reports are filed as. Create a plain member account such as "TrustGuard" for this. It must be an active, unbanned account that is allowed to report posts. Without one, or if the account cannot report (banned, disabled or no permission), items stay log-only and the review page shows a warning. |
| Most automatic reports per hour | 20 | Past this, items are only logged and the review page shows a warning, so a wave cannot flood the report queue. |

## 3. Trust & domain lists

![Trust & domain lists](img/options-03-trust.png)

Who gets a discount, and which hosts are known good or bad. example.com matches that host (with or without www.); *.example.com also covers its subdomains.

| Option | Default | What it does |
|---|---|---|
| Trusted user groups | none | Uploaders, developers, translators. Their link and repeat points are multiplied by 0.3; account checks still count in full. Staff are never checked. |
| Allow list | 18 entries | Known file and store hosts. Only a small credit: file, disguise and look-alike checks still apply and repeats count at a reduced rate. Your forum's own domain is always internal. |
| Deny list | empty | Confirmed malicious domains. A link to one is raised to Report, whatever the score. |

Exempt groups, the quarantine group and *Log staff posts* are under Advanced. Lists are checked when you save: each line must be a host name (optionally starting with `*.`), at most 500 lines.

## 4. Link checks

![Link checks](img/options-04-links.png)

What the links themselves look like. Off skips a check; Low, Medium and High use half, the normal or one and a half times its points (point values are under Advanced).

| Check | Default |
|---|---|
| Domain not on the allow list | Medium |
| Shortener, raw IP, punycode or suspicious TLD | Medium |
| Executable or archive link | Medium |
| Disguised link | Medium |
| Look-alike of a known brand | Medium |
| Many links or link-only post | Medium |

## 5. Repeat checks

![Repeat checks](img/options-05-repeats.png)

Posting the same thing again and again, across threads, accounts or conversations.

| Check | Default |
|---|---|
| Same link repeated | Medium |
| Same domain across threads | Medium |
| Near-duplicate text | Medium |
| Same post layout repeated | Medium |
| Domain new to this user | Medium |
| Edit added a link | Medium |
| Messages to many recipients | Medium |

## 6. Account checks

![Account checks](img/options-06-account.png)

The state of the account. These only count on items that contain a link (or, with All posts and DMs, on messages to many people), and trusted groups get no discount on them.

| Check | Default |
|---|---|
| New account or few messages | Medium |
| Dormant account posting links | Medium |
| Recent password or email change | Medium |
| New network or country | Medium |

Trusted groups get no discount on these: a hijacked trusted account does the most damage.

## 7. Optional actions

![Optional actions](img/options-07-actions.png)

All off by default. Each starts at Report (70+) or Very high (90+). Turn one on only when reports at that level are reliably right. TrustGuard never bans.

| Option | Default | What it does |
|---|---|---|
| Email staff from | Off | Sends the staff alert email (address below), at most once per member every few hours. |
| Staff alert email | empty | Leave empty for no email. |
| Send posts to the approval queue from | Off | The post or thread waits for approval instead of appearing. |
| Hold later link posts from | Off | The member's link posts go to the approval queue for the next 24 hours. |
| Rate-limit link posts from | Off | For 24 hours, a link post less than 10 minutes after the member's last one waits for approval. |
| Refuse conversations from | Off | The conversation is not sent; the member sees a neutral message. Text-only messages to staff are never refused. |
| Log out and quarantine from | Off | Ends the member's sessions and adds the quarantine group below. |
| Quarantine user group | none | Added by "Log out and quarantine". Create a group that cannot post links, start conversations or post without approval, then choose it here. |

"Log out and quarantine from" needs the quarantine group; the page refuses to save it otherwise.

## 8. Advanced

Point values, lines, windows, counts and extra lists. The defaults suit most boards.

The screenshot is long: [img/options-08-advanced.png](img/options-08-advanced.png).

| Option | Default | What it does |
|---|---|---|
| Watch line at Normal (score) | 40 | Logged on the review page from this score. Low adds 10, High takes 10 off. |
| Report line at Normal (score) | 70 | One report from this score. Low adds 15, High takes 15 off. |
| Very high line at Normal (score) | 90 | The report says "high confidence" from this score. Low adds 5, High takes 10 off. |
| Switch High back to Normal after (hours) | 72 hours | 0 keeps the High threat level on until you change it. |
| File reports from | Report (70+) | Off logs only, even in Live mode. |
| Mark reports high confidence from | Very high (90+) |   |
| Exempt user groups | none | Never reported or actioned, like staff. Moderators and administrators are always exempt. |
| Keep the review log for (days) | 90 days | Older events are deleted. At most 365. |
| Domain not on the allow list (points) | 4 points | Per distinct domain that is not on the allow list. |
| Deny-listed domain (points) | 40 points | A deny-listed link is also raised to Report, whatever the score. |
| Link shortener or locker (points) | 10 points | Hosts from the shortener list. |
| Executable file (points) | 12 points | Links ending in .exe, .scr, .apk and similar, on any host. |
| Disguised link (points) | 12 points | hxxp, [.] or (dot) tricks, user@host links and invisible characters inside a URL. |
| Look-alike of a protected brand (points) | 25 points | Hosts imitating a name from the protected brands list. |
| Same link repeated (points) | 8 points | When one member posts the same link in the repeat count of posts. |
| Same domain across threads (points) | 10 points | When one member links a domain in several threads or conversations. |
| Near-duplicate text (points) | 8 points | For the first close match with a recent post. |
| Account younger than 7 days (points) | 15 points | On link posts. |
| Dormant account posting links (points) | 12 points | Inactive for the "Dormant after" days (below) before this visit. |
| Password changed recently (points) | 10 points | Takeovers often change the password. "Recently" is set below. |
| Messages to many people (points) | 10 points | When the recipient count (below) is reached. |
| One report per member per (hours) | 24 hours | Later items are only logged. |
| Alert cooldown (hours) | 6 hours | At most one staff alert per member in this time. |
| Link hold period (hours) | 24 hours | How long a member's link posts stay held. |
| Rate limit period (hours) | 24 hours |   |
| Rate limit gap between link posts (minutes) | 10 |   |
| Log staff posts | Off | Score and log staff and exempt members (never reported or actioned). |
| Trusted multiplier | 0.3 | 0.3 keeps 30% of the points. |
| Link shorteners and lockers | 15 entries | Hosts that hide the real destination. |
| Suspicious TLDs | 10 entries | One TLD per line, without the dot. |
| Protected brand names | 8 entries | Names without the TLD. Hosts imitating them score as look-alikes. |
| Keep link history for (days) | 90 days | How long a domain stays "known" for a member after they last linked it. At most 365. |
| Log items from (score) | 15 | Items below Watch are logged only from this score (0-100), so ordinary link posts do not fill the log. |
| Credit per allow-listed domain (points) | 5 points | Subtracted per allow-listed domain. Can cancel link points only, never behaviour or account points. |
| Raw IP address (points) | 15 points | Links to an IP address, including decimal and hex forms. |
| Non-Latin or punycode host (points) | 12 points | Hosts with xn-- labels or non-ASCII characters. |
| Suspicious TLD (points) | 5 points | Hosts on a TLD from the suspicious TLD list, allow-listed or not. |
| Archive link (points) | 6 points | .zip, .rar or .7z links on any host, allow-listed or not. |
| Link text shows another domain (points) | 15 points | The visible link text names a different domain from the real target. |
| Link-only post (points) | 5 points | A post with an unlisted link and fewer than four words, or mostly links. |
| Same link from several accounts (points) | 12 points | When several accounts post the same link. Limited for members with no risk of their own. |
| Same post layout (points) | 12 points | When a post template is reused by one member or several accounts. |
| Domain new to this member (points) | 3 points | Per unlisted domain the member has not linked before. |
| Edit added a link (points) | 8 points | When an edit adds an unlisted link. Doubled for old posts. |
| Fewer than 5 messages (points) | 10 points | On link posts. |
| Long-dormant account posting links (points) | 18 points | Used instead of the dormant points after the "Long dormant after" days. |
| Email changed recently (points) | 12 points | Takeovers often change the email. |
| New network (points) | 6 points | The IP range is not in the member's XenForo IP log. Mobile users change ranges often; keep this small. |
| New country (points) | 10 points | Only with a country header set below. |
| Country header name | empty | Off (empty) by default. Warning: only enter a header that your proxy always overwrites, for example CF-IPCountry when the origin accepts traffic from Cloudflare only. If visitors can reach the server directly they can send any country they like. |
| DM fan-out: recipient count | 5 | Distinct people in new conversations within the window, this one included. |
| Score half-life (hours) | 24 hours | A member's running score halves every this many hours, so slow spam still adds up. |
| Share of each item added to the running score | 0.5 | 0.5 adds half. |
| Cap on points from other accounts (points) | 8 points | Shared-link and shared-layout points are limited to this unless the member shows risk of their own. |
| Own-thread multiplier | 0.2 | Behaviour points on replies in a thread the member started. |
| Forum multipliers | empty | One forum per line as node ID=multiplier, for example 12=0.7. |
| Dampening after a staff clear (days) | 7 days | How long a cleared member's scores are reduced. |
| Dampening multiplier | 0.5 | 0.5 halves a cleared member's scores. |
| Executable file extensions | 14 entries | One per line, without the dot. |
| Archive file extensions | 3 entries | One per line, without the dot. |
| IP history to compare (days) | 90 days | Counted back from the member's previous visit. |
| Same link: points per extra repeat (points) | 4 points |   |
| Same link: maximum (points) | 24 points |   |
| Same link: repeat count | 3 | Posts with the same link, this one included. |
| Same link: window (hours) | 24 hours |   |
| Shared link: account count | 3 |   |
| Repeats on allow-listed hosts: multiplier | 0.5 | 0.5 counts allow-listed repeats at half. |
| Domain spread: thread count | 3 |   |
| Domain spread: window (hours) | 24 hours |   |
| Near-duplicate: points per extra match (points) | 4 points |   |
| Near-duplicate: maximum (points) | 20 points |   |
| Near-duplicate: closeness (bits) | 3 bits | How many of 64 fingerprint bits may differ. Lower is stricter. |
| Near-duplicate: window (hours) | 24 hours |   |
| Layout: repeats by one member | 3 |   |
| Layout: account count | 3 |   |
| Layout: window (hours) | 24 hours |   |
| Many domains: points per extra domain (points) | 3 points |   |
| Many domains: domains allowed per post | 4 |   |
| Many domains: maximum (points) | 12 points |   |
| New domains: maximum (points) | 9 points |   |
| First external link ever seen (points) | 8 points | History starts at install. |
| Risky host: maximum (points) | 30 points |   |
| Risky file: maximum (points) | 18 points |   |
| Invisible characters (points) | 5 points | Inside a URL, or more than two in the text. |
| Disguised link: maximum (points) | 20 points |   |
| Unlisted domains: maximum (points) | 12 points |   |
| Allow-list credit: maximum (points) | 10 points |   |
| Account younger than 30 days (points) | 8 points |   |
| Account younger than 90 days (points) | 3 points |   |
| Fewer than 20 messages (points) | 4 points |   |
| Dormant after (days) | 180 days |   |
| Long dormant after (days) | 365 days |   |
| Password change counts for (hours) | 72 hours |   |
| Email change counts for (days) | 7 days |   |
| DM fan-out: points per extra recipient (points) | 2 points |   |
| DM fan-out: maximum (points) | 30 points |   |
| DM fan-out: window (hours) | 1 hours |   |
| Edit added a link: old post after (days) | 30 days |   |
| Edit added a link: maximum (points) | 16 points |   |

Retention is capped at 365 days whatever value is saved.

## Common changes

| You want to... | Change this |
|---|---|
| Get fewer TrustGuard reports | *Threat level* = Low (1), or turn down the checks that fire most (4 to 6) |
| Get no reports at all, only the log | *Mode* = Shadow (1) |
| Also check text-only posts and DMs | *Check scope* = All posts and DMs (1) |
| Stop a known uploader being reported | Add their group to *Trusted user groups* and their hosts to the allow list (3) |
| Never report a group | *Exempt user groups* (8) |
| Flag a confirmed bad domain | Add it to the *Deny list* (3); `*.domain` for subdomains. Links to it are raised to Report |
| Turn off one check | Set it to Off in its list (4 to 6) |
| Hold posts instead of only reporting them | *Send posts to the approval queue from* (7), for example Very high |
| Be stricter or gentler in one forum | *Forum multipliers* (8), for example `12=1.5` or `12=0.5` |
| React to a spam wave | *Threat level* = High (1); it switches back after 72 hours |
| Get emails for serious cases | *Email staff from* and *Staff alert email* (7) |
