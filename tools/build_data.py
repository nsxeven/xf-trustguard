"""
Builds the XenForo _data/*.xml files for TrustGuard.

Option groups, labels and explain text come from tools/options_spec.py;
default values are read from Core/Settings.php (DEFAULTS), so each value has
one source. Run after changing an option, a phrase or a template:

    python tools/build_data.py

tests/ScorerTest checks that options.xml and Settings::DEFAULTS agree.
"""
import json
import re
from pathlib import Path
from xml.sax.saxutils import quoteattr

from options_spec import GROUPS, NOT_BASIC

ROOT = Path(__file__).resolve().parent.parent
ADDON = ROOT / "src" / "addons" / "NSX" / "TrustGuard"
DATA = ADDON / "_data"
TEMPLATES = Path(__file__).resolve().parent / "templates"

VERSION_ID = "10070"
VERSION_STRING = "0.1.0"
PREFIX = "nsxTg"
VALIDATOR = "NSX\\TrustGuard\\Option\\Validator"

PHRASES = {
    "admin_navigation.nsxTrustGuard": "TrustGuard review",
    "admin_permission.nsxTrustGuard": "Use TrustGuard review page",
    "cron_entry.nsxTgPrune": "TrustGuard: prune old data and end the High threat level",
    "nsx_tg_message_not_sent":
        "Your message could not be sent right now. Please try again later or contact the staff.",
    "nsx_tg_review_title": "TrustGuard review",
    "nsx_tg_review_description":
        "Scored items, newest first. Scores run from 0 to 100: Watch from 40, Report from 70 at the Normal threat level. Reports go to the normal report queue; handle the content there. "
        "\"Clear user\" resets the member's score, link hold and rate limit.",
    "nsx_tg_rates_title": "Share of scored items by level",
    "nsx_tg_rates_last_day": "Last 24 hours",
    "nsx_tg_rates_last_week": "Last 7 days",
    "nsx_tg_rates_scored": "Scored",
    "nsx_tg_rates_reports": "Reports filed",
    "nsx_tg_level_0": "OK",
    "nsx_tg_level_1": "Watch",
    "nsx_tg_level_2": "Report",
    "nsx_tg_level_3": "Very high",
    "nsx_tg_strength_off": "Off",
    "nsx_tg_strength_low": "Low",
    "nsx_tg_strength_medium": "Medium",
    "nsx_tg_strength_high": "High",
    "nsx_tg_tuning_hint": "Tuning",
    "nsx_tg_report_budget_x_y": "Automatic reports in the last 24 hours: {count} (limit {limit} per hour)",
    "nsx_tg_shadow_notice": "Shadow mode: items are scored and logged, but no reports are filed and nothing is held.",
    "nsx_tg_newer": "Newer",
    "nsx_tg_older": "Older",
    "nsx_tg_total_capped_x": "More than {total} events",
    "nsx_tg_filter_tier": "Level",
    "nsx_tg_filter_period": "Period",
    "nsx_tg_filter_all_tiers": "All (including logged)",
    "nsx_tg_filter_tier_x_up": "{tier} and up",
    "nsx_tg_period_day": "Last 24 hours",
    "nsx_tg_period_week": "Last 7 days",
    "nsx_tg_period_month": "Last 30 days",
    "nsx_tg_period_all": "Everything kept",
    "nsx_tg_filter_show_cleared": "Include cleared",
    "nsx_tg_filter_apply": "Filter",
    "nsx_tg_column_time": "Time",
    "nsx_tg_column_member": "Member",
    "nsx_tg_column_where": "Where",
    "nsx_tg_column_score": "Score",
    "nsx_tg_column_tier": "Level",
    "nsx_tg_column_signals": "Top signals",
    "nsx_tg_column_action": "Action",
    "nsx_tg_deleted_user": "Deleted user {id}",
    "nsx_tg_more_signals_x": "+{count} more",
    "nsx_tg_cleared": "Cleared",
    "nsx_tg_clear_user": "Clear user",
    "nsx_tg_view_member": "Member",
    "nsx_tg_user_cleared": "Member cleared. Their score and link hold were reset.",
    "nsx_tg_no_events": "Nothing matches these filters. Items appear here once they reach Watch "
                        "or the \"Log items from\" score.",
    "nsx_tg_total_x": "{total} events",
    "nsx_tg_alert_subject": "TrustGuard: {name} reached {tier}",
    "nsx_tg_alert_body":
        "Member {name} (user ID {id}) reached {tier} with a score of {score} of 100 (event {event}). "
        "Details are on the TrustGuard review page:",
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
        elif raw == "[]":
            values[key] = []
        else:
            values[key] = raw
    return values


def option_id(key):
    return PREFIX + key[0].upper() + key[1:]


def radio_phrase(key, value):
    return f"nsx_tg_{key.lower()}_{value}"


def unit(label):
    match = re.search(r"\((points|hours|days|bits)\)$", label)
    return match.group(1) if match else ""


def default_text(label, fmt, default):
    """Human form of a default, for the explain text and the preview."""
    kind = fmt["kind"]
    if kind == "radio":
        return dict(fmt["choices"]).get(str(default), default)
    if kind == "onoff":
        return "On" if str(default) == "1" else "Off"
    if kind in ("groups", "group"):
        return "none"
    if kind == "checks":
        return "all Medium"
    if kind == "lines":
        entries = [line for line in str(default).split("\n") if line]
        return f"{len(entries)} entries" if entries else "empty"
    if kind == "text":
        return default or "empty"
    value = str(default)
    return f"{value} {unit(label)}".strip()


def explain_with_default(label, explain, fmt, default):
    text = explain.strip()
    if text and not text.endswith("."):
        text += "."
    return (text + " " if text else "") + f"Default: {default_text(label, fmt, default)}."


def cdata(text):
    return "<![CDATA[" + text.replace("]]>", "]]]]><![CDATA[>") + "]]>"


def version_attrs():
    return f'version_id="{VERSION_ID}" version_string="{VERSION_STRING}"'


def write(name, body):
    DATA.mkdir(parents=True, exist_ok=True)
    (DATA / name).write_text('<?xml version="1.0" encoding="utf-8"?>\n' + body + "\n", encoding="utf-8", newline="\n")


def option_xml(key, fmt, default, group_id, order):
    kind = fmt["kind"]
    params = ""
    if kind == "radio":
        edit, data_type = "radio", "string"
        params = "\n".join(f"{value}={{{{ phrase('{radio_phrase(key, value)}') }}}}" for value, _ in fmt["choices"])
    elif kind == "onoff":
        edit, data_type = "onoff", "boolean"
    elif kind == "int":
        edit, data_type = "spinbox", "unsigned_integer"
        params = f"min={fmt['min']}\nmax={fmt['max']}"
    elif kind == "float":
        edit, data_type = "spinbox", "unsigned_numeric"
        params = f"min={fmt['min']}\nmax={fmt['max']}\nstep={fmt['step']}"
    elif kind == "lines":
        edit, data_type = "textbox", "string"
        params = f"rows={fmt['rows']}"
    elif kind == "groups":
        edit, data_type = "callback", "array"
        params = "XF\\Option\\UserGroup::renderSelectMultiple"
    elif kind == "group":
        edit, data_type = "callback", "unsigned_integer"
        params = "XF\\Option\\UserGroup::renderSelect"
    elif kind == "checks":
        edit, data_type = "callback", "array"
        params = "NSX\\TrustGuard\\Option\\CheckStrengths::renderOption"
    else:
        edit, data_type = "textbox", "string"

    stored = json.dumps(default) if isinstance(default, list) else str(default)
    validation = ""
    if fmt.get("validator"):
        validation = f' validation_class={quoteattr(VALIDATOR)} validation_method="{fmt["validator"]}"'
    parts = [f'  <option option_id="{option_id(key)}" edit_format="{edit}" data_type="{data_type}" advanced="0"{validation}>',
             f"    <default_value>{cdata(stored) if stored else ''}</default_value>"]
    if params:
        parts.append(f"    <edit_format_params>{cdata(params)}</edit_format_params>")
    parts.append(f'    <relation group_id="{group_id}" display_order="{order}"/>')
    parts.append("  </option>")
    return "\n".join(parts)


# Build ----------------------------------------------------------------------------

def build():
    defaults = php_defaults()
    options, groups, phrases = [], [], dict(PHRASES)
    seen = set()
    basic = 0

    for group_index, (group_id, title, description, entries) in enumerate(GROUPS, start=1):
        groups.append(f'  <group group_id="{group_id}" icon="fa-shield-alt" display_order="{2000 + group_index * 10}" '
                      f'advanced="0" debug_only="0"/>')
        phrases[f"option_group.{group_id}"] = f"TrustGuard {group_index}. {title}"
        phrases[f"option_group_description.{group_id}"] = description
        for item_index, (key, label, explain, fmt) in enumerate(entries, start=1):
            if key not in defaults:
                raise SystemExit(f"{key} is not in Settings::DEFAULTS")
            if key in seen:
                raise SystemExit(f"{key} is listed twice")
            seen.add(key)
            if group_id not in NOT_BASIC:
                basic += 1
            options.append(option_xml(key, fmt, defaults[key], group_id, item_index * 10))
            phrases[f"option.{option_id(key)}"] = label
            phrases[f"option_explain.{option_id(key)}"] = explain_with_default(label, explain, fmt, defaults[key])
            if fmt["kind"] == "radio":
                for value, text in fmt["choices"]:
                    phrases[radio_phrase(key, value)] = text

    missing = set(defaults) - seen
    if missing:
        raise SystemExit("Settings without an ACP option: " + ", ".join(sorted(missing)))

    write("options.xml", "<options>\n" + "\n".join(options) + "\n</options>")
    write("option_groups.xml", "<option_groups>\n" + "\n".join(groups) + "\n</option_groups>")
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

    write("template_modifications.xml",
          '<template_modifications>\n'
          '  <modification type="admin" template="option_list" modification_key="nsx_tg_option_warnings" '
          'description="TrustGuard warnings on its own option pages" execution_order="10" enabled="1" '
          'action="preg_replace">\n'
          '    <find>' + cdata(r"/\A/") + '</find>\n'
          '    <replace>' + cdata('<xf:callback class="NSX\\TrustGuard\\Admin\\Notice" method="getOptionWarnings" '
                                  'params="{{ [$group.group_id] }}" />') + '</replace>\n'
          '  </modification>\n'
          '</template_modifications>')

    write("cron.xml",
          '<cron>\n'
          '  <entry entry_id="nsxTgPrune" cron_class="NSX\\TrustGuard\\Cron\\Prune" cron_method="run" active="1">'
          + cdata('{"day_type":"dom","dom":[-1],"hours":[-1],"minutes":[17]}') + '</entry>\n</cron>')

    write("admin_navigation.xml",
          '<admin_navigation>\n'
          '  <navigation navigation_id="nsxTrustGuard" parent_navigation_id="logs" display_order="5000" '
          'link="trustguard" icon="fa-shield-alt" admin_permission_id="nsxTrustGuard" debug_only="0" '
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

    print(f"options: {len(options)} ({basic} in the basic view) in {len(groups)} groups, "
          f"phrases: {len(phrases)}, templates: {len(templates)}")


if __name__ == "__main__":
    build()
