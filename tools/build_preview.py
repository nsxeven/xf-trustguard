"""
Writes a static HTML preview of the TrustGuard ACP pages to docs/preview/.

XenForo cannot run in this repository, so these pages show what the options
pages and the review page are meant to look like. Labels, explain text,
groups and defaults come from the same sources as the real _data files
(tools/options_spec.py and Core/Settings.php). The review rows are sample
data. Styling only approximates the XenForo 2.x admin control panel.

    python tools/build_preview.py
"""
import html
import re
from pathlib import Path

from build_data import default_text, explain_with_default, php_defaults
from options_spec import GROUPS, NOT_BASIC

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "docs" / "preview"

CSS = """
* { box-sizing: border-box; }
body { margin: 0; font: 13px/1.45 "Segoe UI", "Helvetica Neue", Arial, sans-serif; color: #141414; background: #f5f7fa; }
.mock-banner { background: #fff3cd; color: #6b5200; border-bottom: 1px solid #f0d58a; padding: 6px 16px; font-weight: 600; }
.p-header { background: #183254; color: #fff; padding: 10px 16px; display: flex; align-items: center; gap: 16px; }
.p-header b { font-size: 16px; }
.p-header span { opacity: .75; }
.p-body { display: flex; }
.p-nav { width: 220px; background: #fff; border-right: 1px solid #dfe5ec; min-height: calc(100vh - 80px); padding: 10px 0; }
.p-nav a { display: block; padding: 5px 16px; color: #2b5d8a; text-decoration: none; }
.p-nav a.is-selected { background: #e8f0f8; font-weight: 600; border-left: 3px solid #2b5d8a; padding-left: 13px; }
.p-nav h4 { margin: 10px 16px 4px; font-size: 11px; text-transform: uppercase; color: #8a97a5; letter-spacing: .04em; }
.p-main { flex: 1; padding: 16px 24px 40px; max-width: 1180px; }
h1 { font-size: 20px; font-weight: 400; margin: 0 0 4px; }
.p-description { color: #6b7785; margin: 0 0 14px; }
.block { background: #fff; border: 1px solid #d8dfe6; border-radius: 3px; margin-bottom: 18px; }
.block-header { padding: 9px 12px; background: #edf2f7; border-bottom: 1px solid #d8dfe6; font-size: 15px; color: #183254; }
.block-desc { padding: 7px 12px; color: #5f6b78; border-bottom: 1px solid #e6ebf0; font-size: 12px; background: #fafbfc; }
.formRow { display: flex; margin: 0; border-bottom: 1px solid #eef1f4; }
.formRow:last-child { border-bottom: 0; }
.formRow dt { width: 34%; padding: 10px 12px; text-align: right; background: #f7f9fb; color: #24313f; font-weight: 500; }
.formRow dd { flex: 1; margin: 0; padding: 9px 12px; }
.explain { color: #6b7785; font-size: 12px; margin-top: 4px; }
input[type=text], input[type=number], select, textarea { font: inherit; padding: 4px 7px; border: 1px solid #c6d0da; border-radius: 3px; background: #fff; }
input[type=number] { width: 90px; }
input[type=text] { width: 320px; }
textarea { width: 320px; }
.radio label { display: block; margin: 2px 0; }
.chips-select { display: inline-flex; gap: 4px; flex-wrap: wrap; border: 1px solid #c6d0da; border-radius: 3px; padding: 3px; min-width: 320px; background: #fff; }
.chips-select span { background: #e8f0f8; border-radius: 3px; padding: 1px 6px; }
.chips-select em { color: #9aa6b2; font-style: normal; padding: 1px 4px; }
.formSubmit { padding: 10px 12px; background: #edf2f7; border-top: 1px solid #d8dfe6; text-align: center; }
.button { display: inline-block; white-space: nowrap; padding: 4px 11px; border-radius: 3px; border: 1px solid #c3cfdb; background: #fff; color: #2b5d8a; text-decoration: none; font-size: 12px; }
.button--primary { background: #2577b1; border-color: #1f6699; color: #fff; padding: 6px 16px; font-size: 13px; }
.button.is-active { background: #185886; border-color: #185886; color: #fff; }
.groupList a { display: block; padding: 9px 12px; border-bottom: 1px solid #eef1f4; text-decoration: none; color: #2b5d8a; font-weight: 600; }
.groupList a small { display: block; color: #6b7785; font-weight: 400; }
.filters { display: flex; flex-wrap: wrap; gap: 8px 22px; align-items: center; margin-bottom: 10px; }
.filters b { margin-right: 4px; }
table.dataList { width: 100%; border-collapse: collapse; }
.dataList th { text-align: left; font-weight: 600; color: #4a5a6a; background: #f7f9fb; padding: 7px 9px; border-bottom: 1px solid #d8dfe6; font-size: 12px; }
.dataList td { padding: 8px 9px; border-bottom: 1px solid #eef1f4; vertical-align: top; }
.dataList a { color: #2b5d8a; text-decoration: none; }
.score { font-size: 15px; font-weight: 700; }
.muted { color: #8a97a5; font-size: 11px; }
.tier { display: inline-block; min-width: 20px; text-align: center; padding: 1px 6px; border-radius: 3px; color: #fff; font-weight: 700; background: #8a9aa9; }
.tier-0 { background: #7a8a99; } .tier-1 { background: #c9a227; } .tier-2 { background: #d9822b; } .tier-3 { background: #8e1b1b; }
table.checks td { padding: 3px 14px 3px 0; } table.checks td:first-child { min-width: 270px; }
.chip { display: inline-block; margin: 1px 2px; padding: 1px 7px; border-radius: 10px; font-size: 11px; white-space: nowrap; background: #eef3f8; border: 1px solid #d3dde8; }
.chip-high { background: #fde8e8; border-color: #f2b8b8; color: #8a1f1f; }
.chip-medium { background: #fff4e0; border-color: #f0d29a; color: #7a5200; }
.label-green { background: #dff3e1; color: #22662c; border-radius: 3px; padding: 0 5px; font-size: 11px; margin-left: 4px; }
.block-footer { padding: 7px 12px; color: #6b7785; background: #f7f9fb; border-top: 1px solid #d8dfe6; font-size: 12px; }
.pageNav { display: flex; gap: 4px; margin-top: 8px; }
.pageNav span, .pageNav a { padding: 3px 9px; border: 1px solid #c6d0da; border-radius: 3px; background: #fff; color: #2b5d8a; text-decoration: none; }
.pageNav .current { background: #2577b1; color: #fff; border-color: #1f6699; }
.empty { padding: 18px 12px; color: #6b7785; }
.blockMessage { padding: 9px 12px 9px 34px; border-radius: 3px; margin-bottom: 12px; border: 1px solid; position: relative; }
.blockMessage::before { position: absolute; left: 12px; top: 8px; font-weight: 700; }
.blockMessage--warning { background: #fff4e5; border-color: #f0c27b; color: #6b4300; }
.blockMessage--warning::before { content: "!"; }
.blockMessage--important { background: #eaf3fb; border-color: #9cc3e5; color: #1d4c75; }
.blockMessage--important::before { content: "i"; }
.sample-note { color: #8a97a5; font-size: 11px; margin: -8px 0 12px; }
table.rates { border-collapse: collapse; width: 100%; max-width: 640px; }
.rates th, .rates td { padding: 5px 10px; text-align: right; border-bottom: 1px solid #e3e8ee; }
.rates th:first-child, .rates td:first-child { text-align: left; }
.rates th { color: #4a5a6a; font-weight: 600; font-size: 12px; }
.pct { color: #6b7785; font-size: 11px; margin-left: 5px; }
.hint { margin-top: 10px; color: #46525e; }
.block-body { padding: 10px 12px; }
"""


def esc(text):
    return html.escape(str(text), quote=True)


def page(title, nav_selected, body):
    nav = [("Setup", ["Options", "Add-ons"]), ("Logs", ["Server error log", "TrustGuard review", "Moderator log"])]
    nav_html = ""
    for heading, items in nav:
        nav_html += f"<h4>{heading}</h4>"
        for item in items:
            cls = ' class="is-selected"' if item == nav_selected else ""
            nav_html += f'<a href="#"{cls}>{esc(item)}</a>'
    return f"""<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{esc(title)} - Preview (static mock)</title>
<style>{CSS}</style></head><body>
<div class="mock-banner">Preview (static mock): not a live XenForo page. Generated by tools/build_preview.py.</div>
<div class="p-header"><b>Admin control panel</b><span>Example board</span></div>
<div class="p-body"><nav class="p-nav">{nav_html}</nav><main class="p-main">{body}</main></div>
</body></html>
"""


LEVELS = {0: "OK", 1: "Watch", 2: "Report", 3: "Very high"}


def signal_checks():
    """Signal group => [label, ...] in Registry order, read from the PHP files."""
    signal_dir = ROOT / "src" / "addons" / "NSX" / "TrustGuard" / "Signal"
    order = re.findall(r"new (\w+)\(\)", (signal_dir / "Registry.php").read_text(encoding="utf-8"))
    groups = {}
    for name in order:
        source = (signal_dir / f"{name}.php").read_text(encoding="utf-8")
        signal_id = re.search(r"function id\(\)\s*\{\s*return '(\w+)'", source).group(1)
        if signal_id == "deny_list":
            continue
        label = re.search(r"function label\(\)\s*\{\s*return '([^']+)'", source).group(1)
        group = re.search(r"GROUP_(CONTENT|BEHAVIOUR|ACCOUNT)", source.split("function group", 1)[1]).group(1).lower()
        groups.setdefault(group, []).append(label)
    return groups


SIGNAL_CHECKS = signal_checks()


def control(key, fmt, default):
    kind = fmt["kind"]
    if kind == "checks":
        options = "".join(f"<option{' selected' if s == 'Medium' else ''}>{s}</option>" for s in ("Off", "Low", "Medium", "High"))
        rows = "".join(f'<tr><td>{esc(label)}</td><td><select>{options}</select></td></tr>'
                       for label in SIGNAL_CHECKS[fmt["group"]])
        return f'<table class="checks">{rows}</table>'
    if kind == "radio":
        rows = "".join(
            f'<label><input type="radio" name="{key}"{" checked" if value == str(default) else ""}> {esc(text)}</label>'
            for value, text in fmt["choices"])
        return f'<div class="radio">{rows}</div>'
    if kind == "onoff":
        checked = " checked" if str(default) == "1" else ""
        return f'<label><input type="checkbox"{checked}> Enabled</label>'
    if kind in ("int", "float"):
        return f'<input type="number" value="{esc(default)}" step="{fmt.get("step", 1)}"> '
    if kind == "lines":
        return f'<textarea rows="{min(fmt["rows"], 6)}">{esc(default)}</textarea>'
    if kind == "groups":
        return '<span class="chips-select"><span>Uploaders</span><span>Developers</span><em>Choose groups...</em></span>'
    if kind == "group":
        return '<select><option>(None)</option><option>Quarantine</option></select>'
    return f'<input type="text" value="{esc(default)}">'


def options_page():
    defaults = php_defaults()
    index = "".join(
        f'<a href="#{gid}">TrustGuard {i}. {esc(title)}<small>{esc(desc)} ({len(entries)} options)</small></a>'
        for i, (gid, title, desc, entries) in enumerate(GROUPS, start=1))
    basic = sum(len(entries) for gid, _, _, entries in GROUPS if gid not in NOT_BASIC)
    body = ('<h1>Options</h1><p class="p-description">TrustGuard settings are split into eight groups. '
            f'Groups 1 to 6 hold the {basic} settings most boards need; Optional actions (all off) and Advanced follow. '
            'Each group opens as its own options page in XenForo; they are shown one after another here.</p>'
            '<div class="blockMessage blockMessage--warning">TrustGuard skipped 3 checks in the last 24 hours because '
            'of errors. Those posts went through unchecked. See Logs &gt; Server error log (one entry per hour).</div>'
            '<p class="sample-note">Sample warning. It appears at the top of TrustGuard\'s option pages only when checks '
            'failed or the report limit was reached in the last 24 hours.</p>'
            f'<div class="block"><div class="block-header">TrustGuard option groups</div>'
            f'<div class="groupList">{index}</div></div>')
    for i, (gid, title, desc, entries) in enumerate(GROUPS, start=1):
        rows = ""
        for key, label, explain, fmt in entries:
            default = defaults[key]
            shown = ", ".join(default) if isinstance(default, list) else default
            rows += (f'<dl class="formRow"><dt>{esc(label)}</dt><dd>{control(key, fmt, shown)}'
                     f'<div class="explain">{esc(explain_with_default(label, explain, fmt, default))}</div></dd></dl>')
        body += (f'<div class="block" id="{gid}"><div class="block-header">TrustGuard {i}. {esc(title)}</div>'
                 f'<div class="block-desc">{esc(desc)}</div>{rows}'
                 f'<div class="formSubmit"><span class="button button--primary">Save</span></div></div>')
    return page("Options: TrustGuard", "Options", body)


SAMPLE_EVENTS = [
    ("Today at 14:02", "oldtimer_2019", "Post #88412", 100, 100, 3, [
        ("Dormant account posting links", 18, "high"), ("Same link repeated", 16, "high"),
        ("Executable or archive link", 12, "medium")], 4, "Not reported: member already has an open report", False),
    ("Today at 13:47", "oldtimer_2019", "Post #88407", 83, 61, 2, [
        ("Dormant account posting links", 18, "high"), ("Same domain across threads", 10, "medium"),
        ("New network or country", 6, "medium")], 3, "Reported", False),
    ("Today at 11:20", "fresh_account", "Thread #20931", 77, 77, 2, [
        ("New account or few messages", 25, "high"), ("Shortener, raw IP, punycode or suspicious TLD", 10, "medium"),
        ("Domain new to this user", 11, "medium")], 1, "Not reported: hourly report limit reached", False),
    ("Yesterday at 22:15", "translator_kim", "Post #88120", 43, 32, 1, [
        ("Same link repeated", 8, "medium"), ("Domain not on the allow list", 4, "medium"),
        ("Domain new to this user", 3, "medium")], 0, "Logged", True),
    ("Yesterday at 09:41", "Deleted user 5512", "Conversation #4410", 72, 53, 2, [
        ("Messages to many recipients", 16, "high"), ("Shortener, raw IP, punycode or suspicious TLD", 10, "medium")],
     0, "Reported", False),
]

# Level counts for the sample rate panel: (level, last 24 h, last 7 days).
SAMPLE_RATES = [(0, 11408, 80115), (1, 212, 1390), (2, 10, 66), (3, 3, 17)]
SAMPLE_REPORTS = (13, 81)


def rates_panel():
    day_total = sum(day for _, day, _ in SAMPLE_RATES)
    week_total = sum(week for _, _, week in SAMPLE_RATES)

    def cell(n, total):
        return f'{n:,}<span class="pct">{n * 100 / total:.2f}%</span>'

    rows = f'<tr><td>Scored</td><td>{day_total:,}</td><td>{week_total:,}</td></tr>'
    for tier, day, week in SAMPLE_RATES:
        label = f'<span class="tier tier-{tier}">{LEVELS[tier]}</span>'
        rows += f'<tr><td>{label}</td><td>{cell(day, day_total)}</td><td>{cell(week, week_total)}</td></tr>'
    rows += f'<tr><td>Reports filed</td><td>{SAMPLE_REPORTS[0]}</td><td>{SAMPLE_REPORTS[1]}</td></tr>'
    report_pct = sum(week for tier, _, week in SAMPLE_RATES if tier >= 2) * 100 / week_total
    hint = ("Aim for reports that moderators nearly always act on. If they do, the thresholds are about right."
            if report_pct <= 2 else "Set the threat level to Low.")
    return ('<div class="block"><div class="block-header">Share of scored items by level</div><div class="block-body">'
            '<table class="rates"><tr><th></th><th>Last 24 hours</th><th>Last 7 days</th></tr>' + rows + '</table>'
            f'<div class="hint"><b>Tuning:</b> {esc(hint)}</div>'
            f'<div class="hint">Automatic reports in the last 24 hours: {SAMPLE_REPORTS[0]} (limit 20 per hour)</div>'
            '</div></div>')


def review_page():
    filters = ('<div class="filters"><span><b>Level</b> <a class="button">All (including logged)</a> '
               '<a class="button is-active">Watch and up</a> <a class="button">Report and up</a> '
               '<a class="button">Very high and up</a></span>'
               '<span><b>Period</b> <a class="button">Last 24 hours</a> <a class="button is-active">Last 7 days</a> '
               '<a class="button">Last 30 days</a> <a class="button">Everything kept</a></span>'
               '<a class="button">Include cleared</a></div>')
    rows = ""
    for when, member, where, score, running, tier, chips, more, action, cleared in SAMPLE_EVENTS:
        chip_html = "".join(f'<span class="chip chip-{tone}">{esc(label)} +{points}</span>' for label, points, tone in chips)
        if more:
            chip_html += f'<span class="chip">+{more} more</span>'
        member_html = esc(member) if member.startswith("Deleted") else f'<a href="#">{esc(member)}</a>'
        where_html = esc(where) if "not sent" in where else f'<a href="#">{esc(where)}</a>'
        status = '<span class="label-green">Cleared</span>' if cleared else ""
        button = "" if cleared else '<span class="button">Clear user</span>'
        rows += (f'<tr><td>{esc(when)}</td><td>{member_html}</td><td>{where_html}</td>'
                 f'<td><span class="score">{score}</span><div class="muted">member {running}</div></td>'
                 f'<td><span class="tier tier-{tier}">{LEVELS[tier]}</span></td><td>{chip_html}</td>'
                 f'<td>{esc(action)}{status}</td><td>{button}</td></tr>')
    table = ('<table class="dataList"><tr><th>Time</th><th>Member</th><th>Where</th><th>Score</th><th>Level</th>'
             f'<th>Top signals</th><th>Action</th><th></th></tr>{rows}</table>')
    body = ('<h1>TrustGuard review</h1><p class="p-description">Scored items, newest first. Scores run from 0 to '
            '100: Watch from 40, Report from 70 at the Normal threat level. Chips show the points of each check. '
            'Reports go to the normal report queue; handle the content there. "Clear user" resets the member\'s score, link hold and '
            'rate limit.</p>'
            '<div class="blockMessage blockMessage--warning">The limit of 20 automatic reports per hour was reached in '
            'the last 24 hours; 4 items were only logged. Check the list below, and raise the limit or the thresholds '
            'if needed.</div>'
            '<p class="sample-note">Sample warning. Shown only when the hourly report limit was reached or checks failed '
            'in the last 24 hours. In Shadow mode a blue note says that no reports are filed.</p>'
            + rates_panel()
            + filters
            + f'<div class="block">{table}<div class="block-footer">5 events</div></div>'
            + '<div class="pageNav"><a href="#">Newer</a><a href="#">Older</a></div>'
            + '<h1 style="margin-top:28px;font-size:16px">Empty state (same page, no matches)</h1>'
            + '<div class="block"><div class="empty">Nothing matches these filters. Items appear here once they '
              'reach Watch or the "Log items from" score.</div>'
              '<div class="block-footer">0 events</div></div>')
    return page("TrustGuard review", "TrustGuard review", body)


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    (OUT / "options.html").write_text(options_page(), encoding="utf-8", newline="\n")
    (OUT / "review.html").write_text(review_page(), encoding="utf-8", newline="\n")
    print("wrote docs/preview/options.html and docs/preview/review.html")


if __name__ == "__main__":
    main()
