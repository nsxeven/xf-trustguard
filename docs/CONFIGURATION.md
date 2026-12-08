# Configuration

TrustGuard's settings are ten option groups under *Setup > Options*. Groups 1 to 9 hold the 35 options most boards need; caps, windows, counts, extra lists and the Heightened values are in group 10, Advanced. Each option's explanation on the page ends with its default. The screenshots come from the static preview in `docs/preview/`.

Some rules hold across every group:

- TrustGuard flags; it does not gatekeep. By default tier 1 is logged and tier 2 and up files one report into XenForo's report queue. Every action that changes what a member can do is opt-in, in group 2.
- Set any check's points to 0 to turn that check off.
- Points are added up per item. [HOW_SCORING_WORKS.md](HOW_SCORING_WORKS.md) explains how they combine.
- The Heightened threat level raises points and lowers thresholds on top of what you save here. Your saved values stay as they are.
- If TrustGuard hits an error, posts go through unchecked and a warning appears at the top of these pages and the review page.

## 1. Status & mode

![Status & mode](img/options-01-status.png)

Switch TrustGuard off, run it in shadow mode, or let it file reports; pick the Normal or Heightened preset.

| Option | Default | What it does |
|---|---|---|
| Mode | Shadow (log only) | Off: nothing is checked. Shadow: link posts are scored and logged on the review page; no reports, nothing held. Enforce: reports are filed and any actions you switched on are applied. Run Shadow for one or two weeks first. |
| Threat level | Normal | Heightened is for an active spam wave: lower thresholds, higher signal points, longer score memory. The Heightened values are under Advanced. |
| Switch Heightened off after (hours) | 72 hours | The hourly cron sets the threat level back to Normal this long after Heightened was turned on. 0 keeps it on until you change it. |

## 2. Flags & actions

![Flags & actions](img/options-02-thresholds.png)

Scores for each tier, and what each tier does. By default TrustGuard only logs (tier 1) and files one report into the normal report queue (tier 2 and up). Everything else is opt-in. It never bans.

| Option | Default | What it does |
|---|---|---|
| Tier 1 (points) | 25 points | Logged on the TrustGuard review page. |
| Tier 2 (points) | 45 points | With the default settings, one report is filed for moderators. |
| Tier 3 (points) | 65 points | The report says "high confidence". |
| Tier 4 (points) | 85 points | The strongest tier; only used by actions you switch on below. |
| File a report from | Tier 2 | One report in XenForo's report queue, written by the reporter account below, listing the score and the main reasons. At most one open report per member, and at most one per member per day. |
| Reporter account | empty | User name the reports are filed as. Create a plain member account such as "TrustGuard" for this. Without one nothing is reported and the review page shows a warning. |
| Most automatic reports per hour | 20 | Past this, items are only logged and the review page shows a warning, so a wave cannot flood the report queue. |
| Email staff from | Off | Sends the staff alert email (address below), at most once per member every few hours. |
| Staff alert email | empty | Leave empty for no email. |
| Send posts to the approval queue from | Off | Opt-in. The post or thread waits for approval instead of appearing. |
| Hold later link posts from | Off | Opt-in. The member's link posts go to the approval queue for the next 24 hours. |
| Rate-limit link posts from | Off | Opt-in. For 24 hours, a link post less than 10 minutes after the member's last one waits for approval. |
| Refuse conversations from | Off | Opt-in. The conversation is not sent; the member sees a neutral message. Text-only messages to staff are never refused. |
| Log out and quarantine from | Off | Opt-in. Ends the member's sessions and adds the quarantine group (set under Advanced). Leave Off until reports at that tier are reliably right. |

The tier scores must rise from tier 1 to tier 4; the options page refuses anything else. "Log out and quarantine from" needs a quarantine group (Advanced); the page refuses to save it otherwise. Reports need the reporter account: without one nothing is reported and the review page and these option pages show a warning.

Each "from" option is a tier: the action happens at that tier and above. Off means never. Reports are limited to one open report per member, one per member per 24 hours (Advanced), and the hourly limit above.

## 3. Link checks

![Link checks](img/options-03-links.png)

Points for what the links themselves look like. Set any value to 0 to turn that check off.

| Option | Default | What it does |
|---|---|---|
| Domain not on the allow list (points) | 4 points | Per distinct domain that is not on the allow list. |
| Deny-listed domain (points) | 40 points | A deny-listed link is also raised to the report tier, whatever the score. |
| Link shortener or locker (points) | 10 points | Hosts from the shortener list. |
| Executable file (points) | 12 points | Links ending in .exe, .scr, .apk and similar, on any host. |
| Disguised link (points) | 12 points | hxxp, [.] or (dot) tricks, user@host links and invisible characters inside a URL. |
| Look-alike of a protected brand (points) | 25 points | Hosts imitating a name from the protected brands list. |

Archive, executable, disguise and look-alike checks also run on allow-listed hosts; the allow list only gives a credit (Advanced).

## 4. Repeat & duplicate checks

![Repeat & duplicate checks](img/options-04-repeats.png)

Points for posting the same thing again and again, across threads or across accounts.

| Option | Default | What it does |
|---|---|---|
| Same link repeated (points) | 8 points | When one member posts the same link in the repeat count of posts. |
| Same domain across threads (points) | 10 points | When one member links a domain in several threads or conversations. |
| Near-duplicate text (points) | 8 points | For the first close match with a recent post. |

## 5. Account & login checks

![Account & login checks](img/options-05-account.png)

Points from the state of the account. They only count on posts with links or on mass messages.

| Option | Default | What it does |
|---|---|---|
| Account younger than 7 days (points) | 15 points | On link posts. |
| Dormant account posting links (points) | 12 points | Inactive for the "Dormant after" days under Advanced before this visit. |
| Password changed recently (points) | 10 points | Takeovers often change the password. "Recently" is set under Advanced. |

These only count on posts with links or on mass messages, and they are never reduced for trusted groups. The 30-day, 90-day, message-count, email, network and country variants are under Advanced.

## 6. DM checks

![DM checks](img/options-06-dm.png)

Conversations started with many different people in a short time. Only the sender is scored.

| Option | Default | What it does |
|---|---|---|
| Messages to many people (points) | 10 points | When the recipient count (under Advanced) is reached. |

Only the sender is scored. A conversation without links only updates this counter until the sender reaches the recipient count (5 people in an hour by default, under Advanced); then it gets the full check.

## 7. Trusted groups & exemptions

![Trusted groups & exemptions](img/options-07-trust.png)

Who gets a discount and who is never reported or actioned.

| Option | Default | What it does |
|---|---|---|
| Trusted user groups | none | Uploaders, developers, translators. Their link and behaviour points are multiplied by the trusted multiplier; account checks still count in full. |
| Exempt user groups | none | Never reported or actioned, like staff. Moderators and administrators are always exempt. |

## 8. Domain lists

![Domain lists](img/options-08-lists.png)

One entry per line. example.com matches that host (with or without www.); *.example.com also covers its subdomains.

| Option | Default | What it does |
|---|---|---|
| Allow list | 18 entries | Known file and store hosts. Only a small credit: file, disguise and look-alike checks still apply and repeats count at a reduced rate. Your forum's own domain is always internal. |
| Deny list | empty | Confirmed malicious domains. Use *.example.com to include subdomains. |

Lists are checked when you save: each line must be a host name (optionally starting with `*.`), at most 500 lines. Your forum's own domain is always internal. Shorteners, suspicious TLDs, file extensions and protected brand names are under Advanced.

## 9. Data & privacy

![Data & privacy](img/options-09-privacy.png)

How long TrustGuard keeps its log. An hourly cron deletes older rows.

| Option | Default | What it does |
|---|---|---|
| Keep the review log for (days) | 90 days | Older events are deleted. At most 365. |

Retention is capped at 365 days whatever value is saved. Link history retention and the "Log items from" score are under Advanced.

## 10. Advanced

Caps, time windows, counts, lists and the Heightened values. The defaults suit most boards.

The screenshot is long: [img/options-10-advanced.png](img/options-10-advanced.png).

| Option | Default | What it does |
|---|---|---|
| Mark reports high confidence from tier | 3 |   |
| One report per member per (hours) | 24 hours | Later items are only logged. |
| Alert cooldown (hours) | 6 hours | At most one staff alert per member in this time. |
| Link hold period (hours) | 24 hours | How long a member's link posts stay held. |
| Rate limit period (hours) | 24 hours |   |
| Rate limit gap between link posts (minutes) | 10 |   |
| Quarantine user group | none | Added by "Log out and quarantine". Create a group that cannot post links, start conversations or post without approval, then choose it here. |
| Log staff posts | Off | Score and log staff and exempt members (never reported or actioned). |
| Trusted multiplier | 0.3 | 0.3 keeps 30% of the points. |
| Link shorteners and lockers | 15 entries | Hosts that hide the real destination. |
| Suspicious TLDs | 10 entries | One TLD per line, without the dot. |
| Protected brand names | 8 entries | Names without the TLD. Hosts imitating them score as look-alikes. |
| Keep link history for (days) | 90 days | How long a domain stays "known" for a member after they last linked it. At most 365. |
| Log items from (points) | 10 points | Items below tier 1 are logged only from this score, so ordinary link posts do not fill the log. |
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
| Heightened tier 1 (points) | 18 points | Used instead of tier 1 with the Heightened threat level. |
| Heightened tier 2 (points) | 35 points | Used instead of tier 2 with the Heightened threat level. |
| Heightened tier 3 (points) | 50 points | Used instead of tier 3 with the Heightened threat level. |
| Heightened tier 4 (points) | 70 points | Used instead of tier 4 with the Heightened threat level. |
| Heightened points factor | 1.5 | Signal points and caps are multiplied by this. |
| Heightened trusted multiplier | 0.5 | Trusted multiplier while Heightened is on. |
| Heightened score half-life (hours) | 72 hours | Score memory while Heightened is on. |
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

## Common changes

| You want to... | Change this |
|---|---|
| Get fewer TrustGuard reports | Raise *Tier 2* (2), or lower the points of the checks that fire most |
| Get no reports at all, only the log | *File a report from* = Off (2) |
| Stop a known uploader being reported | Add their group to *Trusted user groups* (7) and their hosts to the allow list (8) |
| Never report a group | *Exempt user groups* (7) |
| Flag a confirmed bad domain | Add it to the *Deny list* (8); `*.domain` for subdomains. Links to it are raised to the report tier |
| Hold posts instead of only reporting them | *Send posts to the approval queue from* (2), for example tier 3 |
| Be stricter or gentler in one forum | *Forum multipliers* (10), for example `12=1.5` or `12=0.5` |
| React to a spam wave | *Threat level* = Heightened (1) |
| Get emails for serious cases | *Email staff from* and *Staff alert email* (2) |
| Turn off one check | Set its points to 0 |
