"""
TrustGuard ACP options: groups, labels, explain text and edit formats.

Shared by tools/build_data.py (writes the XenForo _data XML) and
tools/build_preview.py (writes the static HTML preview). Default values are
not repeated here; they are read from Core/Settings.php so there is one
source of truth. Explain text ends with the default, added by the builders.

Units in labels: "points", "hours", "days". Multipliers are plain numbers.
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

TIER = {"kind": "int", "min": 1, "max": 500, "validator": "tier"}


# Option groups, in display order ------------------------------------------------
# (group id, title, one-line description, [(key, label, explain, format), ...])

GROUPS = [
    ("nsxTgStatus", "Status & mode",
     "Switch TrustGuard off, run it in shadow mode, or let it act; pick the Normal or Heightened preset.", [
         ("mode", "Mode",
          "Off: nothing is checked. Shadow: link posts are scored and logged, nothing is held or refused. "
          "Enforce: the action thresholds are applied. Run Shadow for one or two weeks before Enforce.",
          radio(("off", "Off"), ("shadow", "Shadow (log only)"), ("enforce", "Enforce"))),
         ("preset", "Preset",
          "Heightened is for an active spam wave: lower thresholds, higher signal points, longer score "
          "memory. The Heightened values are under Advanced.",
          radio(("normal", "Normal"), ("heightened", "Heightened"))),
         ("heightenedExpiryHours", "Switch Heightened off after (hours)",
          "The hourly cron sets the preset back to Normal this long after Heightened was turned on. "
          "0 keeps it on until you change it.", count(0, 720)),
     ]),
    ("nsxTgThresholds", "Action thresholds",
     "What happens at each score. Each tier also does everything the tiers below it do. TrustGuard never bans.", [
         ("tier1", "Tier 1: approval queue (points)",
          "The post or thread goes to the approval queue; a conversation is refused with a neutral message.", TIER),
         ("tier2", "Tier 2: hold links (points)",
          "Also holds every link post from this member for review for the hold period below.", TIER),
         ("tier3", "Tier 3: alert staff (points)",
          "Also emails the staff alert address.", TIER),
         ("tier4", "Tier 4: contain (points)",
          "Also logs the member out on all devices and adds the quarantine group, if containment is on.", TIER),
         ("holdLinksHours", "Link hold period (hours)",
          "How long a member's link posts stay held after tier 2.", count(1, 720)),
         ("alertEmail", "Staff alert email",
          "Where tier 3 alerts go. Leave empty for no email; events are always on the review page.", TEXT),
         ("containmentEnabled", "Allow tier 4 containment",
          "Needs a quarantine group (under Trusted groups & exemptions). Leave off until tier 3 rarely "
          "catches innocent members.", dict(ONOFF, validator="containment")),
     ]),
    ("nsxTgLinks", "Link checks",
     "Points for what the links themselves look like. Set any value to 0 to turn that check off.", [
         ("unlistedDomainPoints", "Domain not on the allow list (points)",
          "Per distinct domain that is not on the allow list.", points()),
         ("allowCreditPoints", "Credit per allow-listed domain (points)",
          "Subtracted per allow-listed domain. Can cancel link points only, never behaviour or account points.", points(50)),
         ("denyDomainPoints", "Deny-listed domain (points)",
          "A deny-listed link always goes to review as well, whatever the score.", points()),
         ("shortenerPoints", "Link shortener or locker (points)", "Hosts from the shortener list.", points()),
         ("rawIpPoints", "Raw IP address (points)", "Links to an IP address, including decimal and hex forms.", points()),
         ("punycodePoints", "Non-Latin or punycode host (points)", "Hosts with xn-- labels or non-ASCII characters.", points()),
         ("suspiciousTldPoints", "Suspicious TLD (points)", "Hosts on a TLD from the suspicious TLD list, allow-listed or not.", points()),
         ("executablePoints", "Executable file (points)", "Links ending in .exe, .scr, .apk and similar.", points()),
         ("archivePoints", "Archive link (points)", ".zip, .rar or .7z links on any host, allow-listed or not.", points()),
         ("obfuscatedPoints", "Disguised link (points)",
          "hxxp, [.] or (dot) tricks, user@host links and invisible characters inside a URL.", points()),
         ("anchorMismatchPoints", "Link text shows another domain (points)",
          "The visible link text names a different domain from the real target.", points()),
         ("lookalikePoints", "Look-alike of a protected brand (points)",
          "Hosts imitating a name from the protected brands list.", points()),
         ("linkOnlyPoints", "Link-only post (points)",
          "A post with an unlisted link and fewer than four words, or mostly links.", points()),
     ]),
    ("nsxTgRepeats", "Repeat & duplicate checks",
     "Points for posting the same thing again and again, across threads or across accounts.", [
         ("repeatUrlPoints", "Same link repeated (points)",
          "When one member posts the same link in the repeat count of posts.", points()),
         ("sharedUrlPoints", "Same link from several accounts (points)",
          "When several accounts post the same link. Limited for members with no risk of their own.", points()),
         ("domainSpreadPoints", "Same domain across threads (points)",
          "When one member links a domain in several threads or conversations.", points()),
         ("nearDuplicatePoints", "Near-duplicate text (points)", "For the first close match with a recent post.", points()),
         ("structurePoints", "Same post layout (points)",
          "When a post template is reused by one member or several accounts.", points()),
         ("newDomainPoints", "Domain new to this member (points)",
          "Per unlisted domain the member has not linked before.", points()),
         ("editLinkPoints", "Edit added a link (points)",
          "When an edit adds an unlisted link. Doubled for old posts (age set under Advanced).", points()),
     ]),
    ("nsxTgAccount", "Account & login checks",
     "Points from the state of the account. They only count on posts with links or on mass messages.", [
         ("newAccount7dPoints", "Account younger than 7 days (points)", "On link posts.", points()),
         ("lowMessage5Points", "Fewer than 5 messages (points)", "On link posts.", points()),
         ("dormantPoints", "Dormant account posting links (points)",
          "Inactive for the \"Dormant after\" days under Advanced before this visit.", points()),
         ("longDormantPoints", "Long-dormant account posting links (points)",
          "Used instead of the line above after the \"Long dormant after\" days.", points()),
         ("passwordChangePoints", "Password changed recently (points)",
          "Takeovers often change the password. \"Recently\" is set under Advanced.", points()),
         ("emailChangePoints", "Email changed recently (points)",
          "Takeovers often change the email. \"Recently\" is set under Advanced.", points()),
         ("newNetworkPoints", "New network (points)",
          "The IP range is not in the member's XenForo IP log. Mobile users change ranges often; keep this small.", points()),
         ("newCountryPoints", "New country (points)", "Only with a country header set under Advanced.", points()),
     ]),
    ("nsxTgDm", "DM checks",
     "Conversations started with many different people in a short time. Only the sender is scored.", [
         ("dmFanoutPoints", "Messages to many people (points)", "When the recipient count is reached.", points()),
         ("dmFanoutMinRecipients", "Recipient count",
          "Distinct people in new conversations within the hour, this one included.", count(2, 16)),
     ]),
    ("nsxTgTrust", "Trusted groups & exemptions",
     "Who gets a discount, who is never actioned, and where quarantined members go.", [
         ("trustedGroupIds", "Trusted user groups",
          "Uploaders, developers, translators. Their link and behaviour points are multiplied by the trusted "
          "multiplier; account checks still count in full.", GROUP_PICKER),
         ("trustedMultiplier", "Trusted multiplier", "0.3 keeps 30% of the points.", factor(1)),
         ("exemptGroupIds", "Exempt user groups",
          "Never actioned, like staff. Moderators and administrators are always exempt.", GROUP_PICKER),
         ("quarantineGroupId", "Quarantine user group",
          "Added at tier 4. Create a group that cannot post links, start conversations or post without "
          "approval, then choose it here.", ONE_GROUP),
         ("logStaff", "Log staff posts", "Score and log staff and exempt members (never actioned).", ONOFF),
     ]),
    ("nsxTgLists", "Domain lists",
     "One entry per line. example.com matches that host (with or without www.); *.example.com also covers its subdomains.", [
         ("allowDomains", "Allow list",
          "Known file and store hosts. Only a small credit: file, disguise and look-alike checks still apply and "
          "repeats count at a reduced rate. Your forum's own domain is always internal.", lines(10, "domainList")),
         ("denyDomains", "Deny list",
          "Confirmed malicious domains. Use *.example.com to include subdomains.", lines(6, "domainList")),
         ("shortenerDomains", "Link shorteners and lockers", "Hosts that hide the real destination.", lines(6, "domainList")),
         ("suspiciousTlds", "Suspicious TLDs", "One TLD per line, without the dot.", lines(4, "wordList")),
         ("protectedBrands", "Protected brand names",
          "Names without the TLD. Hosts imitating them score as look-alikes.", lines(4, "wordList")),
     ]),
    ("nsxTgPrivacy", "Data & privacy",
     "How long TrustGuard keeps its log and hashed history. An hourly cron deletes older rows.", [
         ("logRetentionDays", "Keep the review log for (days)", "Older events are deleted.", count(30, 365)),
         ("historyRetentionDays", "Keep link history for (days)",
          "How long a domain stays \"known\" for a member after they last linked it.", count(7, 365)),
         ("logMinScore", "Log items from (points)",
          "Items below tier 1 are logged only from this score, so ordinary link posts do not fill the log.", points()),
     ]),
    ("nsxTgAdvanced", "Advanced",
     "Caps, time windows, counts and the Heightened values. The defaults suit most boards.", [
         ("heightenedTier1", "Heightened tier 1 (points)", "Used instead of tier 1 with the Heightened preset.", TIER),
         ("heightenedTier2", "Heightened tier 2 (points)", "Used instead of tier 2 with the Heightened preset.", TIER),
         ("heightenedTier3", "Heightened tier 3 (points)", "Used instead of tier 3 with the Heightened preset.", TIER),
         ("heightenedTier4", "Heightened tier 4 (points)", "Used instead of tier 4 with the Heightened preset.", TIER),
         ("heightenedWeightFactor", "Heightened points factor", "Signal points and caps are multiplied by this.", factor(3)),
         ("heightenedTrustedMultiplier", "Heightened trusted multiplier", "Trusted multiplier while Heightened is on.", factor(1)),
         ("heightenedHalfLifeHours", "Heightened score half-life (hours)", "Score memory while Heightened is on.", count(1, 720)),
         ("halfLifeHours", "Score half-life (hours)",
          "A member's running score halves every this many hours, so slow spam still adds up.", count(1, 720)),
         ("userScoreShare", "Share of each item added to the running score", "0.5 adds half.", factor(1)),
         ("crossAccountCap", "Cap on points from other accounts (points)",
          "Shared-link and shared-layout points are limited to this unless the member shows risk of their own.", points(50)),
         ("ownThreadMultiplier", "Own-thread multiplier", "Behaviour points on replies in a thread the member started.", factor(1)),
         ("nodeMultipliers", "Forum multipliers",
          "One forum per line as node ID=multiplier, for example 12=0.7.", lines(4, "nodeMultipliers")),
         ("alertCooldownHours", "Alert cooldown (hours)", "At most one staff alert per member in this time.", count(1, 168)),
         ("dampenerDays", "Dampening after a staff clear (days)", "How long a cleared member's scores are reduced.", count(0, 90)),
         ("dampenerMultiplier", "Dampening multiplier", "0.5 halves a cleared member's scores.", factor(1)),
         ("executableExtensions", "Executable file extensions", "One per line, without the dot.", lines(4, "wordList")),
         ("archiveExtensions", "Archive file extensions", "One per line, without the dot.", lines(3, "wordList")),
         ("countryHeader", "Country header name",
          "Empty turns the country check off. Behind Cloudflare with IP geolocation, enter CF-IPCountry. "
          "Only use a header your proxy always sets.", TEXT),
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
