"""
Builds the XenForo _data/*.xml files for TrustGuard.

Default values are read from Core/Settings.php (DEFAULTS), so this file only
holds the ACP labels, explain text and edit formats. Run after changing an
option, a phrase or a template:

    python tools/build_data.py

tests/ScorerTest checks that options.xml and Settings::DEFAULTS agree.
"""
import re
from pathlib import Path
from xml.sax.saxutils import quoteattr

ROOT = Path(__file__).resolve().parent.parent
ADDON = ROOT / "src" / "addons" / "NSX" / "TrustGuard"
DATA = ADDON / "_data"
TEMPLATES = Path(__file__).resolve().parent / "templates"

VERSION_ID = "1000010"
VERSION_STRING = "0.1.0"
GROUP_ID = "nsxTrustGuard"
PREFIX = "nsxTg"

# Edit formats --------------------------------------------------------------

def radio(*choices):
    return ("radio", choices)

ONOFF = ("onoff",)

def count(lo, hi):
    return ("int", lo, hi)

def points(hi=150):
    return ("float", 0, hi, 1)

def factor(hi=5):
    return ("float", 0, hi, 0.1)

def lines(rows=6):
    return ("lines", rows)

TEXT = ("text",)

# Option sections: (title, [(key, label, explain, format), ...]) -----------------

SECTIONS = [
    ("General", [
        ("mode", "Mode",
         "Off: TrustGuard does nothing. Shadow: every link post is scored and logged, but nothing is held, "
         "refused or changed. Enforce: the action ladder below is applied. Run in Shadow for one or two weeks "
         "first and read the review page before switching to Enforce.",
         radio(("off", "Off"), ("shadow", "Shadow (log only)"), ("enforce", "Enforce"))),
        ("preset", "Preset",
         "Normal uses the values on this page. Heightened lowers the tier thresholds to the heightened values, "
         "multiplies signal points by the heightened factor, lowers repeat counts by one and keeps scores longer. "
         "Use it during an active spam wave.",
         radio(("normal", "Normal"), ("heightened", "Heightened"))),
        ("logStaff", "Log staff",
         "Staff and exempt groups are never actioned. Turn this on to still score and log their posts, "
         "for example while testing.", ONOFF),
        ("exemptGroupIds", "Exempt user group IDs",
         "Comma-separated user group IDs that are treated like staff: never actioned. Staff members "
         "(moderators and administrators) are always exempt.", TEXT),
        ("trustedGroupIds", "Trusted user group IDs",
         "Comma-separated user group IDs such as uploaders, developers and translators. Their link and "
         "behaviour points are multiplied by the trusted multiplier. Account signals (dormancy, password "
         "change, new network) still count in full, because a hijacked trusted account is the worst case.", TEXT),
        ("trustedMultiplier", "Trusted multiplier",
         "Multiplier for link and behaviour points of trusted groups. 0.3 keeps 30% of the points.", factor(1)),
        ("heightenedTrustedMultiplier", "Trusted multiplier (heightened)",
         "Same as above while the Heightened preset is on.", factor(1)),
        ("ownThreadMultiplier", "Own-thread multiplier",
         "Multiplier for behaviour points on replies in a thread the poster started, where repeating "
         "one's own links is normal.", factor(1)),
        ("nodeMultipliers", "Forum multipliers",
         "One forum per line as node ID=multiplier, for example 12=0.7 for a downloads forum or 30=1.2 for "
         "off-topic. Applies to link and behaviour points. Forums not listed use 1.", lines(4)),
    ]),
    ("Thresholds and score memory", [
        ("tier1", "Tier 1 threshold: moderation queue",
         "Score at which the item goes to the approval queue (conversations are refused).", count(1, 500)),
        ("tier2", "Tier 2 threshold: hold links",
         "Score at which, in addition, all of this user's link posts are held for review for the hold period.",
         count(1, 500)),
        ("tier3", "Tier 3 threshold: staff alert",
         "Score at which, in addition, a staff alert email is sent.", count(1, 500)),
        ("tier4", "Tier 4 threshold: containment",
         "Score at which, in addition, the user is logged out everywhere and moved to the quarantine group, "
         "if containment is switched on below.", count(1, 500)),
        ("heightenedTier1", "Tier 1 threshold (heightened)", "Used instead of tier 1 with the Heightened preset.", count(1, 500)),
        ("heightenedTier2", "Tier 2 threshold (heightened)", "Used instead of tier 2 with the Heightened preset.", count(1, 500)),
        ("heightenedTier3", "Tier 3 threshold (heightened)", "Used instead of tier 3 with the Heightened preset.", count(1, 500)),
        ("heightenedTier4", "Tier 4 threshold (heightened)", "Used instead of tier 4 with the Heightened preset.", count(1, 500)),
        ("heightenedWeightFactor", "Heightened points factor",
         "With the Heightened preset, every signal's points and caps are multiplied by this.", factor(3)),
        ("halfLifeHours", "User score half-life (hours)",
         "Each user keeps a running score that halves every this many hours, so slow spam still adds up. "
         "Decisions use the higher of the item score and the running score.", count(1, 720)),
        ("heightenedHalfLifeHours", "User score half-life, heightened (hours)",
         "Used instead of the half-life above with the Heightened preset.", count(1, 720)),
        ("userScoreShare", "Share of each item added to the user score",
         "0.5 adds half of each item's score to the user's running score.", factor(1)),
    ]),
    ("Actions", [
        ("holdLinksHours", "Link hold period (hours)",
         "After tier 2, every post from this user that contains an external link goes to the approval queue "
         "for this long.", count(1, 720)),
        ("alertEmail", "Staff alert email address",
         "Where tier 3 alerts are sent. Leave empty for no emails; events are always on the review page.", TEXT),
        ("alertCooldownHours", "Alert cooldown (hours)",
         "At most one alert per user in this period.", count(1, 168)),
        ("containmentEnabled", "Enable tier 4 containment",
         "When on, tier 4 logs the user out on all devices and adds the quarantine group. Off by default; "
         "turn it on once tier 3 rarely catches innocent members. TrustGuard never bans.", ONOFF),
        ("quarantineGroupId", "Quarantine user group ID",
         "Secondary group added at tier 4. Create a group whose permissions remove links, conversations "
         "and unmoderated posting, then enter its ID. 0 disables the group step.", count(0, 1000000)),
        ("dampenerDays", "Dampening after a staff clear (days)",
         "When staff clear a user on the review page, that user's scores are multiplied by the dampening "
         "multiplier for this many days.", count(0, 90)),
        ("dampenerMultiplier", "Dampening multiplier",
         "0.5 halves the user's scores during the dampening period.", factor(1)),
    ]),
    ("Retention", [
        ("logRetentionDays", "Keep review log for (days)", "Older log rows are deleted by the hourly cron.", count(30, 365)),
        ("historyRetentionDays", "Keep link history for (days)",
         "How long TrustGuard remembers which domains a user has linked before. Short-window counters are kept "
         "for 7 days.", count(7, 365)),
    ]),
    ("Lists", [
        ("allowDomains", "Allow list",
         "One domain per line. Links to these hosts and their subdomains get a small credit and are left out "
         "of repeat and spread counting. Your own forum's domain is always treated as internal.", lines(10)),
        ("denyDomains", "Deny list",
         "One domain per line. Any non-staff link to these goes to review whatever the score. Only add domains "
         "you have confirmed as malicious.", lines(6)),
        ("shortenerDomains", "URL shorteners and link lockers", "One domain per line.", lines(6)),
        ("suspiciousTlds", "Suspicious TLDs", "One TLD per line, without the dot.", lines(6)),
        ("executableExtensions", "Executable file extensions", "One extension per line, without the dot.", lines(6)),
        ("archiveExtensions", "Archive file extensions",
         "One extension per line. Only counted on hosts outside the allow list.", lines(3)),
        ("protectedBrands", "Protected brand names",
         "One name per line, without the TLD. Hosts that imitate these (digit swaps, Cyrillic look-alike "
         "letters, small typos) score as look-alikes.", lines(6)),
    ]),
    ("Signal: same link repeated", [
        ("repeatUrlPoints", "Points", "Points when one link reaches the repeat count. 0 turns this part off.", points()),
        ("repeatUrlExtraPoints", "Points per extra repeat", "Added for each repeat above the count.", points()),
        ("repeatUrlCap", "Maximum points", "Upper limit for the per-user part of this signal.", points()),
        ("repeatUrlMinCount", "Repeat count", "Number of posts with the same link (this one included) before it fires.", count(2, 100)),
        ("repeatUrlWindowHours", "Window (hours)", "Time window for repeat counting.", count(1, 720)),
        ("sharedUrlPoints", "Points for a link shared by several accounts",
         "Points when the same link comes from several different accounts in the window. 0 turns this part off.", points()),
        ("sharedUrlMinUsers", "Accounts for a shared link", "Number of accounts (this one included) before it fires.", count(2, 16)),
    ]),
    ("Signal: same domain across threads", [
        ("domainSpreadPoints", "Points", "0 turns this signal off.", points()),
        ("domainSpreadMinThreads", "Thread count",
         "Number of different threads or conversations with links to one domain (this one included).", count(2, 16)),
        ("domainSpreadWindowHours", "Window (hours)", "Time window for thread counting.", count(1, 720)),
    ]),
    ("Signal: near-duplicate text", [
        ("nearDuplicatePoints", "Points", "Points for the first close match. 0 turns this signal off.", points()),
        ("nearDuplicateExtraPoints", "Points per extra match", "Added for each further close match.", points()),
        ("nearDuplicateCap", "Maximum points", "Upper limit for this signal.", points()),
        ("nearDuplicateDistance", "Closeness (bits)",
         "How many of the 64 fingerprint bits may differ for two posts to count as near-duplicates. "
         "Lower is stricter; 3 catches posts that differ only in numbers, links, case or punctuation.", count(0, 16)),
        ("nearDuplicateWindowHours", "Window (hours)", "How far back to compare.", count(1, 720)),
    ]),
    ("Signal: same post layout", [
        ("structurePoints", "Points", "0 turns this signal off.", points()),
        ("structureUserMinCount", "Repeats by one user",
         "Posts by this user with the same layout (line types and linked domains) before it fires.", count(2, 100)),
        ("structureGlobalMinUsers", "Accounts using the layout",
         "Different accounts using the same layout before it fires.", count(2, 16)),
        ("structureWindowHours", "Window (hours)", "Time window for layout counting.", count(1, 720)),
    ]),
    ("Signal: many links or link-only post", [
        ("linkCountPoints", "Points per extra domain", "Points for each distinct domain above the limit.", points()),
        ("linkCountMaxDomains", "Domain limit", "Distinct link domains allowed in one post before points are added.", count(1, 50)),
        ("linkCountCap", "Maximum points", "Upper limit for the domain-count part.", points()),
        ("linkOnlyPoints", "Points for a link-only post",
         "When a post with a non-allow-listed link has fewer than four words, or links make up most of it.", points()),
    ]),
    ("Signal: domain new to this user", [
        ("newDomainPoints", "Points per new domain", "For each non-allow-listed domain this user has not linked before.", points()),
        ("newDomainCap", "Maximum points", "Upper limit for new domains in one post.", points()),
        ("firstLinkPoints", "Points for a first external link",
         "When TrustGuard has never seen an external link from this user. History starts at install.", points()),
    ]),
    ("Signal: risky host", [
        ("shortenerPoints", "Shortener or link locker", "Points when a link uses a host from the shortener list.", points()),
        ("rawIpPoints", "Raw IP address", "Points for links to an IP address, including decimal and hex forms.", points()),
        ("punycodePoints", "Punycode or non-Latin host", "Points for hosts with xn-- labels or non-ASCII characters.", points()),
        ("suspiciousTldPoints", "Suspicious TLD", "Points for non-allow-listed hosts on a TLD from the list.", points()),
        ("riskyHostCap", "Maximum points", "Upper limit for this signal.", points()),
    ]),
    ("Signal: executable or archive link", [
        ("executablePoints", "Executable", "Points for links ending in an executable extension.", points()),
        ("archivePoints", "Archive", "Points for archive links on hosts outside the allow list.", points()),
        ("riskyFileCap", "Maximum points", "Upper limit for this signal.", points()),
    ]),
    ("Signal: disguised link", [
        ("obfuscatedPoints", "Defanged or hidden URL",
         "Points for hxxp, [.] or (dot) tricks, user@host links, and invisible characters inside a URL.", points()),
        ("invisibleCharPoints", "Invisible characters",
         "Points for zero-width or direction-control characters inside a URL or more than two anywhere.", points()),
        ("anchorMismatchPoints", "Anchor shows another domain",
         "Points when the visible link text names a different domain from the real target.", points()),
        ("obfuscationCap", "Maximum points", "Upper limit for this signal.", points()),
    ]),
    ("Signal: look-alike domain", [
        ("lookalikePoints", "Points", "Points when a host imitates a protected brand. 0 turns this signal off.", points()),
    ]),
    ("Signal: allow and deny lists", [
        ("denyDomainPoints", "Deny list points", "Points for a deny-listed domain. The item always goes to review as well.", points(150)),
        ("unlistedDomainPoints", "Points per unlisted domain", "For each distinct domain that is not on the allow list.", points()),
        ("unlistedDomainCap", "Maximum unlisted points", "Upper limit for unlisted domains in one post.", points()),
        ("allowCreditPoints", "Credit per allow-listed domain",
         "Subtracted for each allow-listed domain. Can only cancel link points, never behaviour or account points.", points(50)),
        ("allowCreditCap", "Maximum credit", "Upper limit for the allow-list credit.", points(50)),
    ]),
    ("Signal: new account or few messages", [
        ("newAccount7dPoints", "Account younger than 7 days", "Points on link posts.", points()),
        ("newAccount30dPoints", "Account younger than 30 days", "Points on link posts.", points()),
        ("newAccount90dPoints", "Account younger than 90 days", "Points on link posts.", points()),
        ("lowMessage5Points", "Fewer than 5 messages", "Points on link posts.", points()),
        ("lowMessage20Points", "Fewer than 20 messages", "Points on link posts.", points()),
    ]),
    ("Signal: dormant account posting links", [
        ("dormantDays", "Dormant after (days)", "Days without activity before this visit.", count(1, 3650)),
        ("dormantPoints", "Points", "Points on link posts after that much inactivity.", points()),
        ("longDormantDays", "Long dormant after (days)", "A longer threshold with higher points.", count(1, 3650)),
        ("longDormantPoints", "Points (long dormant)", "Points on link posts after the longer threshold.", points()),
    ]),
    ("Signal: recent password or email change", [
        ("passwordChangePoints", "Password change points", "Points when the password changed recently.", points()),
        ("passwordChangeHours", "Password change window (hours)", "How recent counts as recent.", count(1, 720)),
        ("emailChangePoints", "Email change points", "Points when the email address changed recently.", points()),
        ("emailChangeDays", "Email change window (days)", "How recent counts as recent.", count(1, 30)),
    ]),
    ("Signal: new network or country", [
        ("newNetworkPoints", "New network points",
         "Points when the poster's IP range (/24 for IPv4, /48 for IPv6) does not appear in their XenForo IP "
         "history. Mobile users change ranges often, so keep this small.", points()),
        ("newNetworkHistoryDays", "IP history to compare (days)", "How far back to look in the IP log.", count(7, 365)),
        ("newCountryPoints", "New country points", "Points when the country header shows a country this user has not posted from.", points()),
        ("countryHeader", "Country header name",
         "Leave empty to turn the country check off. If your forum is behind Cloudflare with IP geolocation "
         "on, enter CF-IPCountry. Only use a header your proxy sets and overwrites, never one visitors can send.", TEXT),
    ]),
    ("Signal: messages to many recipients", [
        ("dmFanoutPoints", "Points", "Points when new conversations reach the recipient count. 0 turns this signal off.", points()),
        ("dmFanoutExtraPoints", "Points per extra recipient", "Added for each recipient above the count.", points()),
        ("dmFanoutCap", "Maximum points", "Upper limit for this signal.", points()),
        ("dmFanoutMinRecipients", "Recipient count",
         "Distinct people this user started conversations with in the window (this one included).", count(2, 16)),
        ("dmFanoutWindowHours", "Window (hours)", "Time window for recipient counting.", count(1, 168)),
    ]),
    ("Signal: edit added a link", [
        ("editLinkPoints", "Points", "Points when an edit adds a non-allow-listed link. 0 turns this signal off.", points()),
        ("editLinkOldPostDays", "Old post after (days)", "Points double when the edited post is older than this.", count(1, 3650)),
        ("editLinkCap", "Maximum points", "Upper limit for this signal.", points()),
    ]),
]

# Other phrases ----------------------------------------------------------------

PHRASES = {
    "option_group.nsxTrustGuard": "TrustGuard",
    "option_group_description.nsxTrustGuard":
        "Risk scoring for link spam from taken-over accounts. Start in Shadow mode.",
    "admin_navigation.nsxTrustGuard": "TrustGuard review",
    "admin_permission.nsxTrustGuard": "Use TrustGuard review page",
    "cron_entry.nsxTgPrune": "TrustGuard: prune old data",
    "nsx_tg_message_not_sent":
        "Your message could not be sent right now. Please try again later or contact the staff.",
    "nsx_tg_review_title": "TrustGuard review",
    "nsx_tg_review_description":
        "Items where at least one signal fired, newest first. Clearing a user resets their score and link hold; "
        "approve or delete the content itself in the approval queue.",
    "nsx_tg_filter_all": "All",
    "nsx_tg_filter_tier1": "Tier 1 and up",
    "nsx_tg_filter_tier3": "Tier 3 and up",
    "nsx_tg_filter_show_cleared": "Include cleared",
    "nsx_tg_column_user": "User",
    "nsx_tg_column_date": "Date",
    "nsx_tg_column_content": "Content",
    "nsx_tg_column_result": "Result",
    "nsx_tg_column_signals": "Signals",
    "nsx_tg_deleted_user": "Deleted user {id}",
    "nsx_tg_tier_x": "Tier {tier}",
    "nsx_tg_scores_x_y": "Item {item}, user {user}",
    "nsx_tg_logged_only": "Logged only",
    "nsx_tg_cleared": "Cleared",
    "nsx_tg_clear_user": "Clear user",
    "nsx_tg_user_cleared": "User cleared. Their score and link hold were reset.",
    "nsx_tg_no_events": "Nothing logged yet.",
    "nsx_tg_total_x": "{total} events",
    "nsx_tg_alert_subject": "TrustGuard: {name} reached tier {tier}",
    "nsx_tg_alert_body":
        "Member {name} (user ID {id}) reached tier {tier} with a score of {score} (event {event}). "
        "Their link posts are being held for review. Details are on the TrustGuard review page:",
}

# Helpers ------------------------------------------------------------------------

def php_defaults():
    """Read Settings::DEFAULTS from Core/Settings.php."""
    source = (ADDON / "Core" / "Settings.php").read_text(encoding="utf-8")
    block = source.split("const DEFAULTS = [", 1)[1].split("\n    ];", 1)[0]
    values = {}
    for key, raw in re.findall(r"^\s*'(\w+)' => (.+),$", block, re.M):
        if raw.startswith('"'):
            values[key] = raw[1:-1].replace("\\n", "\n")
        elif raw.startswith("'"):
            values[key] = raw[1:-1]
        else:
            values[key] = raw
    return values


def radio_phrase(key, value):
    return f"nsx_tg_{key.lower()}_{value}"


def cdata(text):
    return "<![CDATA[" + text.replace("]]>", "]]]]><![CDATA[>") + "]]>"


def version_attrs():
    return f'version_id="{VERSION_ID}" version_string="{VERSION_STRING}"'


def write(name, body):
    DATA.mkdir(parents=True, exist_ok=True)
    (DATA / name).write_text('<?xml version="1.0" encoding="utf-8"?>\n' + body + "\n", encoding="utf-8", newline="\n")


def option_xml(key, fmt, default, order):
    option_id = PREFIX + key[0].upper() + key[1:]
    kind = fmt[0]
    params = ""
    if kind == "radio":
        edit, data_type = "radio", "string"
        params = "\n".join(f"{value}={{{{ phrase('{radio_phrase(key, value)}') }}}}" for value, _ in fmt[1])
    elif kind == "onoff":
        edit, data_type = "onoff", "boolean"
    elif kind == "int":
        edit, data_type = "spinbox", "unsigned_integer"
        params = f"min={fmt[1]}\nmax={fmt[2]}"
    elif kind == "float":
        edit, data_type = "spinbox", "unsigned_numeric"
        params = f"min={fmt[1]}\nmax={fmt[2]}\nstep={fmt[3]}"
    elif kind == "lines":
        edit, data_type = "textbox", "string"
        params = f"rows={fmt[1]}"
    else:
        edit, data_type = "textbox", "string"

    parts = [f'  <option option_id="{option_id}" edit_format="{edit}" data_type="{data_type}" advanced="0">',
             f"    <default_value>{cdata(default) if default else ''}</default_value>"]
    if params:
        parts.append(f"    <edit_format_params>{cdata(params)}</edit_format_params>")
    parts.append(f'    <relation group_id="{GROUP_ID}" display_order="{order}"/>')
    parts.append("  </option>")
    return option_id, "\n".join(parts)


def build():
    defaults = php_defaults()
    options, phrases = [], dict(PHRASES)
    seen = set()

    for section_index, (section, entries) in enumerate(SECTIONS, start=1):
        for item_index, (key, label, explain, fmt) in enumerate(entries, start=1):
            if key not in defaults:
                raise SystemExit(f"{key} is not in Settings::DEFAULTS")
            seen.add(key)
            option_id, xml = option_xml(key, fmt, defaults[key], section_index * 100 + item_index)
            options.append(xml)
            title = label
            if section.startswith("Signal:"):
                title = f"{section[len('Signal: '):].capitalize()}: {label[0].lower() + label[1:]}"
            phrases[f"option.{option_id}"] = title
            phrases[f"option_explain.{option_id}"] = explain
            if fmt[0] == "radio":
                for value, text in fmt[1]:
                    phrases[radio_phrase(key, value)] = text

    missing = set(defaults) - seen
    if missing:
        raise SystemExit("Settings without an ACP option: " + ", ".join(sorted(missing)))

    write("options.xml", "<options>\n" + "\n".join(options) + "\n</options>")
    write("option_groups.xml",
          f'<option_groups>\n  <group group_id="{GROUP_ID}" icon="fa-shield-alt" display_order="2000" '
          f'advanced="0" debug_only="0"/>\n</option_groups>')

    write("phrases.xml", "<phrases>\n" + "\n".join(
        f'  <phrase title={quoteattr(title)} {version_attrs()}>{cdata(text)}</phrase>'
        for title, text in sorted(phrases.items())) + "\n</phrases>")

    templates = []
    for kind_dir in sorted(TEMPLATES.iterdir()):
        for file in sorted(kind_dir.glob("*.html")):
            templates.append(f'  <template type="{kind_dir.name}" title="{file.stem}" {version_attrs()}>'
                             f'{cdata(file.read_text(encoding="utf-8").rstrip())}</template>')
    write("templates.xml", "<templates>\n" + "\n".join(templates) + "\n</templates>")

    extensions = [
        ("XF\\Service\\Thread\\Replier", "NSX\\TrustGuard\\XF\\Service\\Thread\\Replier"),
        ("XF\\Service\\Thread\\Creator", "NSX\\TrustGuard\\XF\\Service\\Thread\\Creator"),
        ("XF\\Service\\Post\\Editor", "NSX\\TrustGuard\\XF\\Service\\Post\\Editor"),
        ("XF\\Service\\Conversation\\Creator", "NSX\\TrustGuard\\XF\\Service\\Conversation\\Creator"),
        ("XF\\Service\\Conversation\\Replier", "NSX\\TrustGuard\\XF\\Service\\Conversation\\Replier"),
    ]
    write("class_extensions.xml", "<class_extensions>\n" + "\n".join(
        f'  <extension from_class={quoteattr(src)} to_class={quoteattr(dst)} execute_order="10" active="1"/>'
        for src, dst in extensions) + "\n</class_extensions>")

    write("code_event_listeners.xml",
          '<code_event_listeners>\n'
          '  <listener event_id="entity_post_delete" execute_order="10" callback_class="NSX\\TrustGuard\\Listener" '
          'callback_method="userPostDelete" active="1" hint="XF\\Entity\\User" '
          'description="Remove TrustGuard data when a user is deleted"/>\n'
          '</code_event_listeners>')

    write("cron.xml",
          '<cron>\n'
          '  <entry entry_id="nsxTgPrune" cron_class="NSX\\TrustGuard\\Cron\\Prune" cron_method="run" active="1">'
          + cdata('{"day_type":"dom","dom":[-1],"hours":[-1],"minutes":[17]}') + '</entry>\n</cron>')

    write("admin_navigation.xml",
          '<admin_navigation>\n'
          '  <navigation navigation_id="nsxTrustGuard" parent_navigation_id="logs" display_order="5000" '
          'link="trustguard" icon="" admin_permission_id="nsxTrustGuard" debug_only="0" '
          'development_only="0" hide_no_children="0"/>\n'
          '</admin_navigation>')

    write("admin_permission.xml",
          '<admin_permission>\n  <permission admin_permission_id="nsxTrustGuard" display_order="5000"/>\n'
          '</admin_permission>')

    write("routes.xml",
          '<routes>\n'
          '  <route route_type="admin" route_prefix="trustguard" controller="NSX\\TrustGuard:Review" '
          'context="nsxTrustGuard"/>\n'
          '</routes>')

    print(f"options: {len(options)}, phrases: {len(phrases)}, templates: {len(templates)}")


if __name__ == "__main__":
    build()
