"""
TrustGuard ACP options: groups, labels, explain text and edit formats.

Shared by tools/build_data.py (writes the XenForo _data XML) and
tools/build_preview.py (writes the static HTML preview). Default values are
not repeated here; they are read from Core/Settings.php so there is one
source of truth. Explain text ends with the default, added by the builders.

Units in labels: "points", "hours", "days", "score" (the 0-100 scale).
Multipliers are plain numbers. Groups in NOT_BASIC are not counted in the basic
view (target: about 15 items).
"""

# Edit formats --------------------------------------------------------------


def radio(*choices):
    return {"kind": "radio", "choices": choices}


ONOFF = {"kind": "onoff"}
TEXT = {"kind": "text"}


def count(lo, hi):
    return {"kind": "int", "min": lo, "max": hi}


def points(hi=150):
    return {"kind": "float", "min": 0, "max": hi, "step": 1}


def factor(hi=5):
    return {"kind": "float", "min": 0, "max": hi, "step": 0.1}


def lines(rows=6, validator=None):
    return {"kind": "lines", "rows": rows, "validator": validator}


GROUP_PICKER = {"kind": "groups"}
ONE_GROUP = {"kind": "group"}

LINE = {"kind": "int", "min": 1, "max": 100, "validator": "line"}


def from_level(validator="fromTier"):
    """Radio for "starting at level": 0 is Off, 2 Report, 3 Very high."""
    return {"kind": "radio", "validator": validator, "choices": (
        ("0", "Off"), ("2", "Report (70+)"), ("3", "Very high (90+)"))}


def checks(group):
    """On/Off and strength for every check in one signal group."""
    return {"kind": "checks", "group": group, "validator": "checkStrengths"}


# Option groups, in display order ------------------------------------------------
# (group id, title, one-line description, [(key, label, explain, format), ...])

NOT_BASIC = {"nsxTgActions", "nsxTgAdvanced"}

GROUPS = [
    ("nsxTgStatus", "Status & mode",
     "What TrustGuard checks, and whether it only logs or also reports.", [
         ("mode", "Mode",
          "Off: nothing is checked. Shadow: items are scored and logged on the review page; no reports. "
          "Live: items that reach Report (70 of 100) get one report in the report queue. Run Shadow for one or "
          "two weeks first.",
          radio(("off", "Off"), ("shadow", "Shadow (log only)"), ("enforce", "Live (reports)"))),
         ("scope", "Check scope",
          "Links only: posts, edits and messages without an external link are skipped before any database work, "
          "and text-only spam is left to member reports. All posts and DMs: text-only posts and conversations are "
          "checked too (near-duplicate text, repeated layout, messages to many people), at the cost of a few "
          "queries per post.",
          radio(("links", "Links only"), ("all", "All posts and DMs"))),
         ("threatLevel", "Threat level",
          "Moves the lines on the 0-100 score. Low: Watch 50, Report 85. Normal: Watch 40, Report 70. "
          "High: Watch 30, Report 55, for an active spam wave; it switches back to Normal after 72 hours.",
          radio(("low", "Low"), ("normal", "Normal"), ("high", "High"))),
     ]),
    ("nsxTgReports", "Reports",
     "Reports go into XenForo's normal report queue. At most one open report per member, one per member per day.", [
         ("reporterUsername", "Reporter account",
          "User name the reports are filed as. Create a plain member account such as \"TrustGuard\" for this. "
          "It must be an active, unbanned account that is allowed to report posts. "
          "Without one, or if the account cannot report (banned, disabled or no permission), items stay "
          "log-only and the review page shows a warning.",
          dict(TEXT, validator="reporter")),
         ("reportsPerHour", "Most automatic reports per hour",
          "Past this, items are only logged and the review page shows a warning, so a wave cannot flood the "
          "report queue.", count(1, 1000)),
     ]),
    ("nsxTgTrust", "Trust & domain lists",
     "Who gets a discount, and which hosts are known good or bad. example.com matches that host (with or without "
     "www.); *.example.com also covers its subdomains.", [
         ("trustedGroupIds", "Trusted user groups",
          "Uploaders, developers, translators. Their link and repeat points are multiplied by 0.3; account checks "
          "still count in full. Staff are never checked.", GROUP_PICKER),
         ("allowDomains", "Allow list",
          "Known file and store hosts. Only a small credit: file, disguise and look-alike checks still apply and "
          "repeats count at a reduced rate. Your forum's own domain is always internal.", lines(10, "domainList")),
         ("denyDomains", "Deny list",
          "Confirmed malicious domains. A link to one is raised to Report, whatever the score.",
          lines(6, "domainList")),
     ]),
    ("nsxTgLinks", "Link checks",
     "What the links themselves look like. Off skips a check; Low, Medium and High use half, the normal or one "
     "and a half times its points (point values are under Advanced).", [
         ("linkChecks", "Link checks", "", checks("content")),
     ]),
    ("nsxTgRepeats", "Repeat checks",
     "Posting the same thing again and again, across threads, accounts or conversations.", [
         ("repeatChecks", "Repeat checks", "", checks("behaviour")),
     ]),
    ("nsxTgAccount", "Account checks",
     "The state of the account. These only count on items that contain a link (or, with All posts and DMs, on "
     "messages to many people), and trusted groups get no discount on them.", [
         ("accountChecks", "Account checks", "", checks("account")),
     ]),
    ("nsxTgActions", "Optional actions",
     "All off by default. Each starts at Report (70+) or Very high (90+). Turn one on only when reports at that "
     "level are reliably right. TrustGuard never bans.", [
         ("alertFromTier", "Email staff from",
          "Sends the staff alert email (address below), at most once per member every few hours.", from_level()),
         ("alertEmail", "Staff alert email", "Leave empty for no email.", TEXT),
         ("moderateFromTier", "Send posts to the approval queue from",
          "The post or thread waits for approval instead of appearing.", from_level()),
         ("holdLinksFromTier", "Hold later link posts from",
          "The member's link posts go to the approval queue for the next 24 hours.", from_level()),
         ("rateLimitFromTier", "Rate-limit link posts from",
          "For 24 hours, a link post less than 10 minutes after the member's last one waits for approval.",
          from_level()),
         ("refuseDmFromTier", "Refuse conversations from",
          "The conversation is not sent; the member sees a neutral message. Text-only messages to staff are "
          "never refused.", from_level()),
         ("containFromTier", "Log out and quarantine from",
          "Ends the member's sessions and adds the quarantine group below.", from_level("containment")),
         ("quarantineGroupId", "Quarantine user group",
          "Added by \"Log out and quarantine\". Create a group that cannot post links, start conversations or "
          "post without approval, then choose it here.", ONE_GROUP),
     ]),
    ("nsxTgAdvanced", "Advanced",
     "Point values, lines, windows, counts and extra lists. The defaults suit most boards.", [
         ("watchLine", "Watch line at Normal (score)", "Logged on the review page from this score. Low adds 10, High takes 10 off.", LINE),
         ("reportLine", "Report line at Normal (score)", "One report from this score. Low adds 15, High takes 15 off.", LINE),
         ("veryHighLine", "Very high line at Normal (score)",
          "The report says \"high confidence\" from this score. Low adds 5, High takes 10 off.", LINE),
         ("highExpiryHours", "Switch High back to Normal after (hours)",
          "0 keeps the High threat level on until you change it.", count(0, 720)),
         ("reportFromTier", "File reports from",
          "Off logs only, even in Live mode.", from_level()),
         ("highConfidenceTier", "Mark reports high confidence from", "", from_level()),
         ("exemptGroupIds", "Exempt user groups",
          "Never reported or actioned, like staff. Moderators and administrators are always exempt.", GROUP_PICKER),
         ("logRetentionDays", "Keep the review log for (days)", "Older events are deleted. At most 365.", count(7, 365)),
         ("unlistedDomainPoints", "Domain not on the allow list (points)",
          "Per distinct domain that is not on the allow list.", points()),
         ("denyDomainPoints", "Deny-listed domain (points)",
          "A deny-listed link is also raised to Report, whatever the score.", points()),
         ("shortenerPoints", "Link shortener or locker (points)", "Hosts from the shortener list.", points()),
         ("executablePoints", "Executable file (points)", "Links ending in .exe, .scr, .apk and similar, on any host.", points()),
         ("obfuscatedPoints", "Disguised link (points)",
          "hxxp, [.] or (dot) tricks, user@host links and invisible characters inside a URL.", points()),
         ("lookalikePoints", "Look-alike of a protected brand (points)",
          "Hosts imitating a name from the protected brands list.", points()),
         ("repeatUrlPoints", "Same link repeated (points)",
          "When one member posts the same link in the repeat count of posts.", points()),
         ("domainSpreadPoints", "Same domain across threads (points)",
          "When one member links a domain in several threads or conversations.", points()),
         ("nearDuplicatePoints", "Near-duplicate text (points)", "For the first close match with a recent post.", points()),
         ("newAccount7dPoints", "Account younger than 7 days (points)", "On link posts.", points()),
         ("dormantPoints", "Dormant account posting links (points)",
          "Inactive for the \"Dormant after\" days (below) before this visit.", points()),
         ("passwordChangePoints", "Password changed recently (points)",
          "Takeovers often change the password. \"Recently\" is set below.", points()),
         ("dmFanoutPoints", "Messages to many people (points)", "When the recipient count (below) is reached.", points()),
         ("reportCooldownHours", "One report per member per (hours)", "Later items are only logged.", count(1, 168)),
         ("alertCooldownHours", "Alert cooldown (hours)", "At most one staff alert per member in this time.", count(1, 168)),
         ("holdLinksHours", "Link hold period (hours)", "How long a member's link posts stay held.", count(1, 720)),
         ("rateLimitHours", "Rate limit period (hours)", "", count(1, 720)),
         ("rateLimitMinutes", "Rate limit gap between link posts (minutes)", "", count(1, 1440)),
         ("logStaff", "Log staff posts", "Score and log staff and exempt members (never reported or actioned).", ONOFF),
         ("trustedMultiplier", "Trusted multiplier", "0.3 keeps 30% of the points.", factor(1)),
         ("shortenerDomains", "Link shorteners and lockers", "Hosts that hide the real destination.", lines(6, "domainList")),
         ("suspiciousTlds", "Suspicious TLDs", "One TLD per line, without the dot.", lines(4, "wordList")),
         ("protectedBrands", "Protected brand names",
          "Names without the TLD. Hosts imitating them score as look-alikes.", lines(4, "wordList")),
         ("historyRetentionDays", "Keep link history for (days)",
          "How long a domain stays \"known\" for a member after they last linked it. At most 365.", count(7, 365)),
         ("logMinScore", "Log items from (score)",
          "Items below Watch are logged only from this score (0-100), so ordinary link posts do not fill the log.", count(0, 100)),
         ("allowCreditPoints", "Credit per allow-listed domain (points)",
          "Subtracted per allow-listed domain. Can cancel link points only, never behaviour or account points.", points(50)),
         ("rawIpPoints", "Raw IP address (points)", "Links to an IP address, including decimal and hex forms.", points()),
         ("punycodePoints", "Non-Latin or punycode host (points)", "Hosts with xn-- labels or non-ASCII characters.", points()),
         ("suspiciousTldPoints", "Suspicious TLD (points)", "Hosts on a TLD from the suspicious TLD list, allow-listed or not.", points()),
         ("archivePoints", "Archive link (points)", ".zip, .rar or .7z links on any host, allow-listed or not.", points()),
         ("anchorMismatchPoints", "Link text shows another domain (points)",
          "The visible link text names a different domain from the real target.", points()),
         ("linkOnlyPoints", "Link-only post (points)",
          "A post with an unlisted link and fewer than four words, or mostly links.", points()),
         ("sharedUrlPoints", "Same link from several accounts (points)",
          "When several accounts post the same link. Limited for members with no risk of their own.", points()),
         ("structurePoints", "Same post layout (points)",
          "When a post template is reused by one member or several accounts.", points()),
         ("newDomainPoints", "Domain new to this member (points)",
          "Per unlisted domain the member has not linked before.", points()),
         ("editLinkPoints", "Edit added a link (points)", "When an edit adds an unlisted link. Doubled for old posts.", points()),
         ("lowMessage5Points", "Fewer than 5 messages (points)", "On link posts.", points()),
         ("longDormantPoints", "Long-dormant account posting links (points)",
          "Used instead of the dormant points after the \"Long dormant after\" days.", points()),
         ("emailChangePoints", "Email changed recently (points)", "Takeovers often change the email.", points()),
         ("newNetworkPoints", "New network (points)",
          "The IP range is not in the member's XenForo IP log. Mobile users change ranges often; keep this small.", points()),
         ("newCountryPoints", "New country (points)", "Only with a country header set below.", points()),
         ("countryHeader", "Country header name",
          "Off (empty) by default. Warning: only enter a header that your proxy always overwrites, for example "
          "CF-IPCountry when the origin accepts traffic from Cloudflare only. If visitors can reach the server "
          "directly they can send any country they like.", TEXT),
         ("dmFanoutMinRecipients", "DM fan-out: recipient count",
          "Distinct people in new conversations within the window, this one included.", count(2, 16)),
         ("halfLifeHours", "Score half-life (hours)",
          "A member's running score halves every this many hours, so slow spam still adds up.", count(1, 720)),
         ("userScoreShare", "Share of each item added to the running score", "0.5 adds half.", factor(1)),
         ("crossAccountCap", "Cap on points from other accounts (points)",
          "Shared-link and shared-layout points are limited to this unless the member shows risk of their own.", points(50)),
         ("ownThreadMultiplier", "Own-thread multiplier", "Behaviour points on replies in a thread the member started.", factor(1)),
         ("nodeMultipliers", "Forum multipliers",
          "One forum per line as node ID=multiplier, for example 12=0.7.", lines(4, "nodeMultipliers")),
         ("dampenerDays", "Dampening after a staff clear (days)", "How long a cleared member's scores are reduced.", count(0, 90)),
         ("dampenerMultiplier", "Dampening multiplier", "0.5 halves a cleared member's scores.", factor(1)),
         ("executableExtensions", "Executable file extensions", "One per line, without the dot.", lines(4, "wordList")),
         ("archiveExtensions", "Archive file extensions", "One per line, without the dot.", lines(3, "wordList")),
         ("newNetworkHistoryDays", "IP history to compare (days)", "Counted back from the member's previous visit.", count(7, 365)),
         ("repeatUrlExtraPoints", "Same link: points per extra repeat (points)", "", points()),
         ("repeatUrlCap", "Same link: maximum (points)", "", points()),
         ("repeatUrlMinCount", "Same link: repeat count", "Posts with the same link, this one included.", count(2, 100)),
         ("repeatUrlWindowHours", "Same link: window (hours)", "", count(1, 720)),
         ("sharedUrlMinUsers", "Shared link: account count", "", count(2, 16)),
         ("allowRepeatFactor", "Repeats on allow-listed hosts: multiplier", "0.5 counts allow-listed repeats at half.", factor(1)),
         ("domainSpreadMinThreads", "Domain spread: thread count", "", count(2, 16)),
         ("domainSpreadWindowHours", "Domain spread: window (hours)", "", count(1, 720)),
         ("nearDuplicateExtraPoints", "Near-duplicate: points per extra match (points)", "", points()),
         ("nearDuplicateCap", "Near-duplicate: maximum (points)", "", points()),
         ("nearDuplicateDistance", "Near-duplicate: closeness (bits)",
          "How many of 64 fingerprint bits may differ. Lower is stricter.", count(0, 16)),
         ("nearDuplicateWindowHours", "Near-duplicate: window (hours)", "", count(1, 720)),
         ("structureUserMinCount", "Layout: repeats by one member", "", count(2, 100)),
         ("structureGlobalMinUsers", "Layout: account count", "", count(2, 16)),
         ("structureWindowHours", "Layout: window (hours)", "", count(1, 720)),
         ("linkCountPoints", "Many domains: points per extra domain (points)", "", points()),
         ("linkCountMaxDomains", "Many domains: domains allowed per post", "", count(1, 50)),
         ("linkCountCap", "Many domains: maximum (points)", "", points()),
         ("newDomainCap", "New domains: maximum (points)", "", points()),
         ("firstLinkPoints", "First external link ever seen (points)", "History starts at install.", points()),
         ("riskyHostCap", "Risky host: maximum (points)", "", points()),
         ("riskyFileCap", "Risky file: maximum (points)", "", points()),
         ("invisibleCharPoints", "Invisible characters (points)", "Inside a URL, or more than two in the text.", points()),
         ("obfuscationCap", "Disguised link: maximum (points)", "", points()),
         ("unlistedDomainCap", "Unlisted domains: maximum (points)", "", points()),
         ("allowCreditCap", "Allow-list credit: maximum (points)", "", points(50)),
         ("newAccount30dPoints", "Account younger than 30 days (points)", "", points()),
         ("newAccount90dPoints", "Account younger than 90 days (points)", "", points()),
         ("lowMessage20Points", "Fewer than 20 messages (points)", "", points()),
         ("dormantDays", "Dormant after (days)", "", count(1, 3650)),
         ("longDormantDays", "Long dormant after (days)", "", count(1, 3650)),
         ("passwordChangeHours", "Password change counts for (hours)", "", count(1, 720)),
         ("emailChangeDays", "Email change counts for (days)", "", count(1, 30)),
         ("dmFanoutExtraPoints", "DM fan-out: points per extra recipient (points)", "", points()),
         ("dmFanoutCap", "DM fan-out: maximum (points)", "", points()),
         ("dmFanoutWindowHours", "DM fan-out: window (hours)", "", count(1, 168)),
         ("editLinkOldPostDays", "Edit added a link: old post after (days)", "", count(1, 3650)),
         ("editLinkCap", "Edit added a link: maximum (points)", "", points()),
     ]),
]
