# Installing TrustGuard

This guide covers a first install, upgrades and uninstalling. TrustGuard 0.1.0 has not been run on a live XenForo board yet, so install it on a test or staging copy of your forum first and work through [VERIFY.md](../VERIFY.md) there.

## Before you start

- XenForo 2.2.0 or later. 2.3 is the main target.
- PHP 7.2 or later.
- An admin account with permission to manage add-ons.
- Optional: the PHP `intl` extension. TrustGuard has its own punycode code for when it is missing.

TrustGuard adds five small tables (`xf_nsx_tg_user_state`, `xf_nsx_tg_counter`, `xf_nsx_tg_event`, `xf_nsx_tg_stat` for hourly tier counts, `xf_nsx_tg_erase` for user cleanups waiting for the cron), one admin permission, one admin page under *Logs*, ten option groups, one template modification (a warning box on its own option pages) and one hourly cron entry. It extends five XenForo services (thread creator, thread replier, post editor, conversation creator, conversation replier) and listens for user deletion so it can erase that member's data.

## Install

### 1. Get the zip

Download `NSX-TrustGuard-0.1.0.zip` from the Releases page. To build it from source instead:

```
python tools/build_release.py
```

The zip is written to `dist/NSX-TrustGuard-0.1.0.zip`. It contains `upload/src/addons/NSX/TrustGuard/...`.

### 2. Install the add-on

Either:

- In the admin control panel go to *Add-ons*, choose *Install/upgrade from archive*, pick the zip and confirm; or
- Unzip it, upload the contents of `upload/` to your forum root (so the files land in `src/addons/NSX/TrustGuard/`), then go to *Add-ons* and click *Install* next to *TrustGuard*.

From the command line, after uploading the files:

```
php cmd.php xf-addon:install NSX/TrustGuard
```

Installing creates the tables and a random secret used to hash URLs and domains.

### 3. Give admins access to the review page

Go to *Users > Administrators*, edit each admin who will review events, and tick *Use TrustGuard review page*. Admins without it don't see *Logs > TrustGuard review*.

### 4. Check the mode

Open *Setup > Options > TrustGuard 1. Status & mode*. *Mode* should be *Shadow (log only)*, which is the default. In shadow mode nothing is reported, held, refused or emailed.

![Status & mode](img/options-01-status.png)

### 5. Create the reporter account

TrustGuard files its reports into XenForo's report queue as a normal member account. Register a plain account, for example "TrustGuard", and enter its user name as *Reporter account* in *TrustGuard 2. Flags & actions*. Without it nothing is reported, and the review page says so.

![Flags & actions](img/options-02-thresholds.png)

### 6. Set trusted groups and the allow list

- *TrustGuard 7. Trusted groups & exemptions*: pick the groups that post many links for good reasons (uploaders, developers, translators). Their link and behaviour points are multiplied by 0.3.
- *TrustGuard 8. Domain lists*: look over the allow list (18 file and store hosts by default) and add the hosts your members use. An entry matches that host with or without `www.`; write `*.example.com` to include subdomains. Put your own forum's name in *Protected brand names* (Advanced).

![Trusted groups & exemptions](img/options-07-trust.png)

![Domain lists](img/options-08-lists.png)

Then follow [ROLLOUT.md](ROLLOUT.md) for the first weeks.

## Check that it runs

On a test board, with debug mode on:

1. Post a reply with an external link from a normal (non-staff) test account. Staff are skipped unless *Log staff posts* is on.
2. To get a visible event quickly, add the link's domain to the deny list first. A deny-listed link is always raised to the report tier (tier 2 by default).
3. Open *Logs > TrustGuard review*. Choose *All (including logged)* if the row does not show.
4. Look in *Logs > Server error log* for lines starting with "TrustGuard", and at the top of the review page for a warning box. There should be neither.
5. In Enforce mode with a reporter account set, the same deny-listed link files a report: check *Reports* in the moderator area.

[VERIFY.md](../VERIFY.md) section G lists more behaviour to confirm by hand.

## Upgrade

Use *Install/upgrade from archive* with the new zip, or upload the new files and click *Upgrade* in the add-on list. Your option values are kept. Read [CHANGELOG.md](../CHANGELOG.md) first.

## Uninstall

Uninstall from *Add-ons* as usual, or:

```
php cmd.php xf-addon:uninstall NSX/TrustGuard
```

This drops the five `xf_nsx_tg_*` tables, the secret and TrustGuard's registry keys. Reports TrustGuard filed stay in the report queue like any other report. Quarantine group memberships TrustGuard added are left in place so staff can review them. They are stored as user group changes under the key `nsxTgQuarantine`. Use *Clear user* on the review page before uninstalling if you want them removed.

## If something goes wrong

- If installing from the archive fails, try the upload method and check the server error log.
- If any TrustGuard check throws an error, the post still goes through unchecked. The review page and TrustGuard's option pages show a warning with the number of skipped checks, and *Logs > Server error log* gets one entry per hour. Set the mode to *Off* to stop all checks without uninstalling.
- Please report install problems with the bug report template, including your XenForo and PHP versions.
