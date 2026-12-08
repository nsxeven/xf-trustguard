# Rolling out TrustGuard

TrustGuard is a flag system. It does not replace your moderators or add a new queue for them: it files a report into XenForo's normal report queue when a post or an account clearly looks like spam or a takeover, and logs everything else on its own review page. Members report posts, moderators work the report queue and act, and TrustGuard adds a few reports of its own to that same queue.

Each item gets a score from 0 to 100. At the Normal threat level, 40 and up is Watch (logged on the review page) and 70 and up is Report (one report into the queue). The safe order is: shadow mode, read the log, tune until the Report rate is low and right, switch to Live, and only then think about any of the optional actions. Plan on two weeks before the first automatic report.

```mermaid
flowchart LR
    A[Install<br/>Shadow mode] --> B[Days 1-3<br/>let history build]
    B --> C[Days 3-14<br/>read the log and the level panel, tune]
    C --> D{Report items<br/>nearly all spam?<br/>Rate low enough?}
    D -- no --> C
    D -- yes --> E[Live<br/>reports only]
    E --> F{Moderators act on<br/>almost every report?}
    F -- no --> C
    F -- yes --> G[Optional actions<br/>one at a time]
    E -. spam wave .-> H[Threat level High<br/>for up to 72 h]
    H -. switches back .-> E
```

## Day 0: install

- Install on a staging copy first if you have one. [INSTALL.md](INSTALL.md) has the steps.
- Leave *Mode* on *Shadow (log only)* and *Check scope* on *Links only*.
- Create a plain member account for the reports, for example "TrustGuard", and enter it as *Reporter account* in group 2, *Reports*. Reports appear in the report queue as written by this account.
- Set *Trusted user groups* (uploaders, developers, translators) and look over the allow list in group 3.
- Put your forum's name and the services your members are phished with in *Protected brand names* (under Advanced).

## Days 1 to 3: let the history build

TrustGuard starts knowing nothing about who links where. Until it has seen a member post a link, their first link gets "first external link seen" (8) and "domain new to this user" (3 per domain). Many ordinary members will show up at low scores.

Look at the review page once a day, but don't tune yet. Check only that:

- events appear at all (if not, see the FAQ in the [README](../README.md#faq-and-troubleshooting));
- there is no warning box at the top of the review page about skipped checks, and *Logs > Server error log* has no lines starting with "TrustGuard".

## Days 3 to 14: read the log and tune

The panel at the top of the review page shows how many scored items reached each level (OK, Watch, Report, Very high) in the last 24 hours and 7 days, as counts and percentages, with a short tuning hint. Report and up is what will become reports. Pick a target: on a busy board, a few reports a day from TrustGuard is plenty, so Report and up should be a small fraction of a percent of scored posts.

Once a day, open *Logs > TrustGuard review* with the filter on *Report and up* and *Last 24 hours*. For each row ask: would a moderator act on a report about this?

When the answer is no, hover the chips to see why it scored, then:

| The chips say | Usual fix |
|---|---|
| Domain not on the allow list, Same link repeated, Same domain across threads, on a well-known file host | Add the host to the allow list (*Domain lists*; use `*.host` for subdomains) |
| The same uploader again and again | Add their group to *Trusted user groups* |
| Link-only post, Many links, in a downloads or links forum | A forum multiplier below 1 for that forum, for example `12=0.5` (Advanced) |
| New network on members who post from phones | Set *New network or country* to Low or Off in *Account checks* |
| Same link from several accounts, on a link everyone shares (a game's official page) | Allow-list that host |
| Archive link on a file host, nothing else | Normal: a single archive from an aged account stays far below Report. If it reached Report, look at the other chips |
| One check behind most false reports | Set it to Low (or Off) in its list |
| Too many reports overall | *Threat level* = Low (Watch 50, Report 85) |

When the answer is yes, note which checks fired. Those are the ones doing the work on your board. If real spam sits at Watch, set those checks to High, or try the High threat level for a few days and compare.

Change one thing at a time and give it a day, so you can tell what helped.

## Switching to Live (reports only)

Switch *Mode* to *Live* when, over several days, nearly every Report item is something a moderator would act on and the Report rate is one your team can absorb.

With the default settings Live changes only one thing: Report and up files a report.

- At most one open report per member, and at most one per member per 24 hours.
- At most 20 automatic reports per hour (*Most automatic reports per hour*). Past that, items are only logged and the review page shows a warning. If you ever see that warning outside a spam wave, try the Low threat level.
- Reports at Very high (90 and up) say "high confidence" in their first line.
- Nothing is held, nobody is refused and nobody is logged out. Members see nothing.

Tell your moderators that reports from the TrustGuard account list the score and the reasons in plain words, and that the review page (linked from each report) shows the member's other flagged posts.

For the first week in Live mode, look at how many TrustGuard reports moderators close without action. If it is more than a few, go back to tuning.

## Optional actions

Each action in group 7, *Optional actions*, starts at Report (70+) or Very high (90+); all are Off by default. Turn them on one at a time, and only at a level whose reports are reliably right.

| Option | What it does | Suggested |
|---|---|---|
| Email staff from | Sends the staff alert email, at most once per member every 6 hours | Very high |
| Send posts to the approval queue from | The post or thread waits for approval | Very high |
| Hold later link posts from | The member's link posts wait for approval for 24 hours | Very high |
| Rate-limit link posts from | For 24 hours, a link post less than 10 minutes after the last one waits for approval | Very high |
| Refuse conversations from | The conversation is not sent; the member sees a neutral message. Text-only messages to staff are never refused | Very high |
| Log out and quarantine from | Ends sessions and adds the quarantine group (create it first, choose it in the same group) | Very high, last |

Check [VERIFY.md](../VERIFY.md) item 40 before relying on the logout: whether it ends existing sessions on your XenForo version has not been confirmed.

## During a spam wave: High

Set *Threat level* to *High* (group 1) when a wave starts. It moves the lines down to Watch 30, Report 55, Very high 80; the points stay the same. It switches back to Normal after 72 hours by default. If one kind of spam gets through, also set the check that catches it to High.

While it is on:

- Expect more reports, up to the hourly limit. Raise *Most automatic reports per hour* for the wave if your team can take it.
- Add the wave's domains to the deny list as you confirm them. Deny-listed links are always raised to Report, and the list stays after the wave.
- If the wave is still going when High switches off, turn it on again.
- If the wave is text-only (no links), *Check scope* = *All posts and DMs* lets TrustGuard see it, at a few queries per post.

## Ongoing

- Weekly: look at the level panel, skim the review page for Report and up, and look at the deny list.
- After each XenForo upgrade: post a test link from a test account and check that an event appears and that no warning shows. [VERIFY.md](../VERIFY.md) section B lists the hooks that could change.
- Report false positives you can't tune away with the false-positive issue template. They help set better defaults.
