"""
Builds the upload zip in dist/ with the layout XenForo expects:

    upload/src/addons/NSX/TrustGuard/...
    README.md, LICENSE, CHANGELOG.md (zip root, ignored by the installer)

Run tools/build_data.py first so _data/ is current.

    python tools/build_release.py
"""
import json
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
ADDON = ROOT / "src" / "addons" / "NSX" / "TrustGuard"


def main():
    version = json.loads((ADDON / "addon.json").read_text(encoding="utf-8"))["version_string"]
    dist = ROOT / "dist"
    dist.mkdir(exist_ok=True)
    target = dist / f"NSX-TrustGuard-{version}.zip"

    files = sorted(p for p in ADDON.rglob("*") if p.is_file())
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in files:
            archive.write(path, "upload/" + path.relative_to(ROOT).as_posix())
        for name in ("README.md", "LICENSE", "CHANGELOG.md"):
            archive.write(ROOT / name, name)

    print(f"{target.relative_to(ROOT)}: {len(files)} add-on files")


if __name__ == "__main__":
    main()
