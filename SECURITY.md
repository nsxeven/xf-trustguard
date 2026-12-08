# Security policy

TrustGuard runs inside XenForo on every post with a link, so a bug in it can affect a whole forum. Thank you for reporting problems privately.

## Supported versions

| Version | Supported |
|---|---|
| 0.1.x | Yes |
| Older | No (there are none) |

Fixes go into the latest 0.1.x release. TrustGuard is in beta and has not yet run on a live board, so expect fixes to come as new releases rather than patches to old ones.

## How to report

Please don't open a public issue for a vulnerability.

Use GitHub's private reporting: open the repository's **Security** tab and choose **Report a vulnerability**. Include:

- what the problem is and what an attacker could do with it;
- the steps or a sample post that shows it;
- your XenForo and PHP versions, if it depends on them;
- whether you have seen it on a live board or only in a test.

You should get a reply within 7 days. We'll agree a disclosure date with you, normally after a fixed release is out. If you want credit in the changelog, say how you'd like to be named.

## In scope

- Ways to post a malicious link that TrustGuard should catch but can't see at all (hidden from link extraction, quote tricks, encoding tricks).
- Ways for one member to raise another member's score or get them reported, queued, held or quarantined.
- Ways to fill the report queue with automatic reports despite the per-member and hourly limits.
- Ways to make the review page, the alert email or the log show attacker-controlled HTML or script.
- Missing permission or CSRF checks on the review page and the *Clear user* action.
- Anything that stores message text, raw URLs or IP addresses, or leaks the hashing secret.
- Input that makes a check use a lot of CPU or memory (very long posts, regex blow-ups).
- Anything that blocks posting for everyone when TrustGuard fails.

## Out of scope

- A spam post that scores lower than you'd like. That is tuning; please use the false-positive or feature request templates.
- Weaknesses in XenForo itself. Report those to XenForo.
- Problems that need admin access to the control panel. Admins can already change every option.
- Attacks on a forum's own server setup (a missing country header, a misconfigured proxy).

## What TrustGuard does not claim

It does not stop a stolen password from logging in, and it does not replace two-step verification. It reacts to what an account does after login. [FINDINGS.md](FINDINGS.md) says more about where it fits.
