# Rolling out TrustGuard

TrustGuard is a flag system. It does not replace your moderators or add a new queue for them: it files a report into XenForo's normal report queue when a post or an account clearly looks like spam or a takeover, and logs everything else on its own review page. Members report posts, moderators work the report queue and act, and TrustGuard adds a few reports of its own to that same queue.

The safe order is: shadow mode, read the log, tune until the tier 2 rate is low and right, turn on reports, and only then think about any of the opt-in actions. Plan on two weeks before the first automatic report.

```mermaid
flowchart LR
    A[Install<br/>Shadow mode] --> B[Days 1-3<br/>let history build]
    B --> C[Days 3-14<br/>read the log and the tier panel, tune]
    C --> D{Tier 2 items<br/>nearly all spam?<br/>Rate low enough?}
    D -- no --> C
    D -- yes --> E[Enforce<br/>reports only]
    E --> F{Moderators act on<br/>almost every report?}
    F -- no --> C
    F -- yes --> G[Optional: opt-in actions<br/>one at a time]
    E -. spam wave .-> H[Heightened<br/>for up to 72 h]
    H -. switches back .-> E
```

## Day 0: install

- Install on a staging copy first if you have one. [INSTALL.md](INSTALL.md) has the steps.
- Leave *Mode* on *Shadow (log only)*.
- Create a plain member account for the reports, for example "TrustGuard", and enter it as *Reporter account* in *Flags & actions*. Reports appear in the report queue as written by this account.
- Set *Trusted user groups* (uploaders, developers, translators) and look over the allow list.
- Put your forum's name and the services your members are phished with in *Protected brand names* (under Advanced).

## Days 1 to 3: let the history build

TrustGuard starts knowing nothing about who links where. Until it has seen a member post a link, their first link gets "first external link seen" (8) and "domain new to this user" (3 per domain). Many ordinary members will show up at low scores.

Look at the review page once a day, but don't tune yet. Check only that:

- events appear at all (if not, see the FAQ in the [README](../README.md#faq-and-troubleshooting));
- there is no warning box at the top of the review page about skipped checks, and *Logs > Server error log* has no lines starting with "TrustGuard".

## Days 3 to 14: read the log and tune

The panel at the top of the review page shows how many scored link posts reached each tier in the last 24 hours and 7 days, as counts and percentages, with a short tuning hint. Tier 2 and up is what will become reports. Pick a target: on a busy board, a few reports a day from TrustGuard is plenty, so tier 2 and up should be a small fraction of a percent of scored posts.

Once a day, open *Logs > TrustGuard review* with the filter on *Tier 2 and up* and *Last 24 hours*. For each row ask: would a moderator act on a report about this?

When the answer is no, hover the chips to see why it scored, then:

| The chips say | Usual fix |
|---|---|
| Domain not on the allow list, Same link repeated, Same domain across threads, on a well-known file host | Add the host to the allow list (*Domain lists*; use `*.host` for subdomains) |
| The same uploader again and again | Add their group to *Trusted user groups* |
| Link-only post, Many links, in a downloads or links forum | A forum multiplier below 1 for that forum, for example `12=0.5` (Advanced) |
| New network on members who post from phones | Lower *New network* (Advanced), or set it to 0 |
| Same link from several accounts, on a link everyone shares (a game's official page) | Allow-list that host |
| Archive link on a file host, nothing else | Normal: a single archive from an aged account stays far below tier 2. If it reached tier 2, look at the other chips |

When the answer is yes, note which signals fired. Those are the ones doing the work on your board. If real spam sits at tier 1, lower the tier 2 score a little.

Change one thing at a time and give it a day, so you can tell what helped.

## Switching to Enforce (reports only)

Switch *Mode* to *Enforce* when, over several days, nearly every tier 2 item is something a moderator would act on and the tier 2 rate is one your team can absorb.

With the default settings Enforce changes only one thing: tier 2 and up files a report.

- At most one open report per member, and at most one per member per 24 hours.
- At most 20 automatic reports per hour (*Most automatic reports per hour*). Past that, items are only logged and the review page shows a warning. If you ever see that warning outside a spam wave, the thresholds are too low.
- Reports from tier 3 up say "high confidence" in their first line.
- Nothing is held, nobody is refused and nobody is logged out. Members see nothing.

Tell your moderators that reports from the TrustGuard account list the score and the reasons in plain words, and that the review page (linked from each report) shows the member's other flagged posts.

For the first week in Enforce, look at how many TrustGuard reports moderators close without action. If it is more than a few, go back to tuning.

## Opt-in actions (optional)

Each action has its own "from tier" option in *Flags & actions*; all are Off by default. Turn them on one at a time, and only for tiers whose reports are reliably right.

| Option | What it does | Suggested earliest tier |
|---|---|---|
| Email staff from | Sends the staff alert email, at most once per member every 6 hours | 3 |
| Send posts to the approval queue from | The post or thread waits for approval | 3 |
| Hold later link posts from | The member's link posts wait for approval for 24 hours | 3 |
| Rate-limit link posts from | For 24 hours, a link post less than 10 minutes after the last one waits for approval | 3 |
| Refuse conversations from | The conversation is not sent; the member sees a neutral message. Text-only messages to staff are never refused | 3 |
| Log out and quarantine from | Ends sessions and adds the quarantine group (create it first, choose it under Advanced) | 4 |

Check [VERIFY.md](../VERIFY.md) item 40 before relying on the logout: whether it ends existing sessions on your XenForo version has not been confirmed.

## During a spam wave: Heightened

Switch *Threat level* to *Heightened* (*Status & mode*) when a wave starts. It lowers the tiers to 18 / 35 / 50 / 70, multiplies points by 1.5, lowers the repeat counts by one, keeps scores for 72 hours instead of 24, and makes the trusted discount milder (0.5 instead of 0.3). It switches back to Normal after 72 hours by default.

While it is on:

- Expect more reports, up to the hourly limit. Raise *Most automatic reports per hour* for the wave if your team can take it.
- Add the wave's domains to the deny list as you confirm them. Deny-listed links are always raised to the report tier, and the list stays after Heightened ends.
- If the wave is still going when Heightened switches off, turn it on again.

## Ongoing

- Weekly: look at the tier panel, skim the review page for tier 2 and up, and look at the deny list.
- After each XenForo upgrade: post a test link from a test account and check that an event appears and that no warning shows. [VERIFY.md](../VERIFY.md) section B lists the hooks that could change.
- Report false positives you can't tune away with the false-positive issue template. They help set better defaults.
