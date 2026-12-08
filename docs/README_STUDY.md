# README study

Before rewriting the README we read the READMEs and docs of a few well-known projects to see what makes them easy to pick up. Star counts were read from the GitHub API on 2026-12-08.

| Project | URL | Stars | What we borrow |
|---|---|---|---|
| Fail2ban | https://github.com/fail2ban/fail2ban | 19,208 | A one-line statement of what it does at the very top, then install, then configuration. Security tooling explained in terms of the attack it stops. |
| CrowdSec | https://github.com/crowdsecurity/crowdsec | 15,989 | Badges in one row, a screenshot of the console near the top, a short "how it works" diagram before the install steps, links out to longer guides instead of one huge page. |
| OWASP Core Rule Set | https://github.com/coreruleset/coreruleset | 3,394 | Anomaly scoring with a threshold, paranoia levels and "detection only first, then tune false positives" as the normal rollout. We copy that shape for shadow mode, presets and the rollout guide, and a separate security policy file. |
| Best-README-Template | https://github.com/othneildrew/Best-README-Template | 16,507 | Section order: about, built with, getting started (prerequisites, installation), usage, roadmap, contributing, licence, contact, acknowledgements. A table of contents for long READMEs. |
| awesome-readme | https://github.com/matiassingers/awesome-readme | 21,824 | The READMEs it lists share a few habits: a screenshot or GIF early, a short "why", copy-paste install steps, and a FAQ built from the questions users ask most. |
| WordPress Two-Factor | https://github.com/WordPress/two-factor | 830 | A plugin README with "Requires PHP" and "Requires WordPress" badges, then description, usage, contribute, testing, changelog, credits, security. Version requirements up front. |
| WP Discourse | https://github.com/discourse/wp-discourse | 544 | Plugin README for forum admins: what it does, installation, then a FAQ. Short and practical. |
| CleanTalk XenForo 2 anti-spam | https://github.com/CleanTalk/xenforo2-antispam | 10 | One of the few XenForo 2 anti-spam add-ons on GitHub. Its README is only "how to install" and "requirements", which shows what forum admins look for first. Popular XenForo add-ons mostly live on xenforo.com, so this is the closest GitHub example. |

## What we took from them

1. Title, one-line pitch and badges (licence, platform version, PHP version, status) at the top.
2. A screenshot right under the badges, so readers see the admin page before reading anything.
3. A short "why" that names the problem in two or three sentences and links to the longer write-up.
4. A diagram of how a request flows through the tool before any settings talk.
5. Requirements, then a numbered quick start of five steps or fewer.
6. A "first week" or tuning section, because scoring tools all start in a log-only mode and need tuning (CRS and CrowdSec both say this).
7. Configuration by group, with defaults in a table and longer detail in a separate guide.
8. FAQ written from the admin's side ("it flagged a legit uploader").
9. Separate SECURITY.md, CONTRIBUTING.md, CODE_OF_CONDUCT.md and issue templates, linked from the README.
10. Longer material in `docs/` guides, so the README stays readable.
