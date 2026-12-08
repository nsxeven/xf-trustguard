"""
Takes PNG screenshots of docs/preview/*.html with a headless browser, plus one
image per option group in docs/img/.

    uv run --with playwright python tools/screenshot_preview.py [path-to-chrome]

Uses Playwright's own Chromium, or the browser executable given as the
first argument when Playwright's browsers are not installed.
"""
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

PREVIEW = Path(__file__).resolve().parent.parent / "docs" / "preview"
IMAGES = PREVIEW.parent / "img"

# Option group ID and file name part, in display order (tools/options_spec.py).
GROUP_IMAGES = [
    ("nsxTgStatus", "status"), ("nsxTgThresholds", "thresholds"), ("nsxTgLinks", "links"),
    ("nsxTgRepeats", "repeats"), ("nsxTgAccount", "account"), ("nsxTgDm", "dm"),
    ("nsxTgTrust", "trust"), ("nsxTgLists", "lists"), ("nsxTgPrivacy", "privacy"),
    ("nsxTgAdvanced", "advanced"),
]


def main():
    executable = sys.argv[1] if len(sys.argv) > 1 else None
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=executable) if executable else p.chromium.launch()
        page = browser.new_page(viewport={"width": 1360, "height": 900})
        for name in ("options", "review"):
            page.goto((PREVIEW / f"{name}.html").as_uri())
            page.screenshot(path=str(PREVIEW / f"{name}.png"), full_page=True)
            print(f"docs/preview/{name}.png")

        # One image per option group for docs/CONFIGURATION.md and the README.
        page.goto((PREVIEW / "options.html").as_uri())
        for number, (group_id, slug) in enumerate(GROUP_IMAGES, start=1):
            target = IMAGES / f"options-{number:02d}-{slug}.png"
            page.locator(f"#{group_id}").screenshot(path=str(target))
            print(f"docs/img/{target.name}")
        browser.close()


if __name__ == "__main__":
    main()
