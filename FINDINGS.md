# Hijacked aged accounts and XenForo's built-in protections

A short summary for the F95zone staff. It is based only on public XenForo documentation and resource pages (sources in the footnotes). I can't see your admin panel, your XenForo version or your settings, so everything below describes XenForo's behaviour by default or when an option is enabled, not how F95zone is set up. The public page markup points to XenForo 2.x, probably 2.3, but I couldn't confirm the exact version, and a few option labels below should be checked against your own ACP.

## What XenForo checks automatically

### Checks that mostly apply to new accounts

- Registration checks. The guest CAPTCHA, the registration timer, DNS blocklists and the StopForumSpam lookup all run when someone signs up or posts as a guest.[^1][^2] An account that already exists never sees them again.
- Email confirmation and registration approval. Both happen once, at signup. Approval is a moderation step for new registrations, and it doesn't re-screen accounts that are already valid.[^7][^24]
- Spam check on early messages. Spam phrases and the Akismet content check run on a user's first configured number of messages (the option is usually called something like "Maximum messages to check for spam"; please check the exact label and default on your install). Once a user is past that count, these checks are normally skipped. Post count matters here, not account age.[^1][^9]
- Link limits for low-post users. I could not confirm that core XenForo has an option like "maximum links for users with fewer than X messages". Restrictions of that kind usually come from first-N-message moderation, group permissions or an add-on.[^1][^18][^25]
- Spam cleaner. This is a staff tool, not an automatic filter. Its eligibility criteria are message count, days since registration and reaction score, so with the default criteria an old, high-post account may not show the Spam link at all. Setting all three criteria to zero makes every account eligible.[^4]

### Checks that apply to everyone

- Flood control limits how quickly any account can post (commonly cited as 30 seconds between posts). It slows bursts down, but an attacker who paces posts gets through, and it says nothing about where a link goes.[^22]
- Moderation permissions, site-wide or per forum, can send any user's posts to the approval queue, if staff set them up that way.[^6][^24]
- Login attempt limits apply after four failed attempts: a CAPTCHA or, by default, a 15-minute lockout.[^3]
- Two-step verification protects any account that has it turned on.[^3]
- Discouragement is a manual staff action against a user or IP.[^8]

## Why a hijacked aged account gets through

1. It already passed signup. CAPTCHA, the blocklists, email confirmation and approval all happened years ago, and a new login doesn't repeat them.[^1][^2][^7]
2. It is past the spam-check message count, so spam phrases and Akismet usually don't look at its posts.[^1][^20]
3. User group promotions run on criteria like message count. Whoever controls the account inherits the trust it earned, and nothing re-applies new-user restrictions after a login from a different network.[^5][^6][^12]
4. A correct stolen password doesn't trip the failed-login limits, and an already logged-in session skips login entirely. Without 2FA enrolled there is no second factor.[^3]
5. Flood control still applies, but a slow attacker stays under it.[^22]

The documentation doesn't mention a built-in email for logins from a new device, or a guaranteed email after a password change. A paid add-on sells new-device login emails, which suggests this is a gap, but I couldn't prove it is missing from every 2.3 release.[^21][^26]

## Suggested mitigations, in priority order

### 1. Things core XenForo can do today

- Optional, for staff only: "Require two-step verification" is a user group permission, so it can be required for moderator and admin groups, whose accounts can do the most damage. Forcing it on every member adds friction many don't want, and it doesn't stop attackers registering accounts now and letting them age, so this write-up treats link checking as the main fix.[^3][^6]
- Raise the spam-check message threshold, so the content checks cover more of each user's history. Check the option name and default on your build first.[^1]
- Make old accounts cleanable. Set the spam cleaner criteria to zero so moderators can clean veteran accounts in one go.[^4]
- Use moderation permissions or per-forum rules to queue posts where external links rarely belong, since I couldn't confirm a core link-limit option.[^6][^24]
- When a veteran account suddenly posts spam, the admin user page shows its IP history and change log (email and password changes), and you can apply a security lock. If the account email looks like a throwaway, a reset by email may go straight to the attacker.[^7][^9][^3]
- Accounts added to groups by hand are not removed when they stop matching promotion criteria, so it is worth reviewing who holds manually assigned trusted groups.[^5]

### 2. The add-on (NSX/TrustGuard)

TrustGuard is a free, MIT-licensed XenForo 2.x add-on. It scores posts and DMs that contain links, from every account, at submit time, whatever the account's age or post count. Text-only posts are skipped by default and left to member reports (there's an option to check everything). The signals are:

- the same link posted repeatedly, near-duplicate posts, and risky link types (shorteners, raw IPs, lookalike domains, executable or archive links)
- domains the user has never posted before
- account age and message count
- a long-dormant account that suddenly bursts into activity
- a password or email change followed by posting
- a new IP compared with the account's history
- DMs fanned out to many people
- edits that add links to old posts

It's a flag system, not a gatekeeper. Each item gets a score from 0 to 100: 40 and up is "Watch" (logged on an admin page), 70 and up is "Report" (one report goes into XenForo's normal report queue, at most one open report per member and a set number per hour). So moderators keep working the report queue they already use. A Low / Normal / High threat level moves those lines, and each check can be switched off or set to Low, Medium or High. Shadow mode (log only, no reports) is on by default. Holding posts, holding links, rate limits, refusing DMs and logging a member out are all optional and off by default. It never bans anyone. IPs and URLs are stored as hashes, and the checks done during posting are kept small.

It has not been tested on a real XenForo install, because I don't have a licensed one. Please try it on a staging copy in shadow mode for a week or two, check what it would have reported, and adjust the threat level, check strengths and trusted groups before turning reports on. There is a paid add-on (Xon's Signup abuse detection and blocking) that already covers link scoring and some login signals, so it may be worth comparing the two.[^18]

### 3. Advice for members

- Use a unique password for F95zone. If the same password was used on a site that leaked, anyone with that list can log in here too, and the failed-login limits never trigger.[^3]
- Turn on two-step verification if you want your account protected (optional).[^3]
- Use an email address you actually keep. If the account email is a burner, whoever controls that inbox can reset the password, and staff can't use it to give the account back.

## Limits

- None of this stops a stolen password on day one. The add-on reacts to what the account does after login: if a taken-over account starts posting malicious links, those links get flagged. Members who want their account itself protected can turn on 2FA.
- Scoring will flag some legitimate users, especially uploaders who post many mirror links. That is why shadow mode, trusted groups and staff review come first, and why it only reports instead of acting on its own.
- With the default "links only" scope, text-only spam isn't scored at all. That's on purpose, to keep the cost per post at zero for the bulk of posts.
- Some option names, defaults and hooks above need to be checked on your XenForo version before anyone relies on them.

## Sources

[^1]: https://docs.xenforo.com/manual/configuration/spam
[^2]: https://docs.xenforo.com/manual/configuration/options-list/captcha
[^3]: https://docs.xenforo.com/manual/users/user-security
[^4]: https://docs.xenforo.com/manual/configuration/spam/spam-cleaner
[^5]: https://docs.xenforo.com/manual/access-privileges/promotions
[^6]: https://docs.xenforo.com/manual/access-privileges/permissions
[^7]: https://docs.xenforo.com/manual/users/user-profile
[^8]: https://docs.xenforo.com/manual/users/discipline/discouragement
[^9]: https://docs.xenforo.com/manual/maintenance/logs
[^12]: https://docs.xenforo.com/devs/criteria
[^18]: https://xenforo.com/community/resources/signup-abuse-detection-and-blocking.6812
[^20]: https://xenforo.com/community/threads/content_id-is-missing-in-extrafields-passed-to-content-spam-checker.208165
[^21]: https://xenforo.com/community/resources/login-security-users-known-devices-new-device-login-email-notification-shared-devices-detector.10442
[^22]: https://xenforo.com/community/resources/flood-permissions.6800
[^24]: https://docs.xenforo.com/manual/access-privileges/staff
[^25]: https://docs.xenforo.com/manual/access-privileges/promotion-new-users
[^26]: https://xenforo.com/community/threads/email-a-password-change-confirmation.83077
