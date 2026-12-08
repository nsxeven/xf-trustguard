"""Line counts for the add-on's PHP: code, comment and blank lines.

    uv run python bench/loc.py

A plain line classifier (block and line comments, blank lines), used next to
pygount because pygount's PHP lexer reports most docblock lines as "empty".
Prints JSON.
"""
import json
import pathlib
import re
import subprocess

ROOT = pathlib.Path(__file__).resolve().parent.parent


def classify(path):
    code = comment = blank = 0
    in_block = False
    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if in_block:
            comment += 1
            if "*/" in line:
                in_block = False
                rest = line.split("*/", 1)[1].strip()
                if rest:
                    code += 1
                    comment -= 1
            continue
        if not line:
            blank += 1
        elif line.startswith("/*"):
            comment += 1
            in_block = "*/" not in line
        elif line.startswith("//") or line.startswith("#"):
            comment += 1
        else:
            code += 1
    return code, comment, blank


def count(prefix):
    files = subprocess.run(["git", "ls-files", prefix], cwd=ROOT, capture_output=True, text=True).stdout.split()
    files = [f for f in files if f.endswith(".php")]
    totals = {"files": len(files), "code": 0, "comment": 0, "blank": 0}
    by_dir = {}
    for f in files:
        c, m, b = classify(ROOT / f)
        totals["code"] += c
        totals["comment"] += m
        totals["blank"] += b
        parts = pathlib.PurePosixPath(f).parts
        key = parts[4] if len(parts) > 5 and parts[0] == "src" else (parts[4].removesuffix(".php") if parts[0] == "src" else parts[0])
        d = by_dir.setdefault(key, {"files": 0, "code": 0})
        d["files"] += 1
        d["code"] += c
    totals["by_dir"] = dict(sorted(by_dir.items()))
    return totals


if __name__ == "__main__":
    print(json.dumps({"src": count("src"), "tests": count("tests")}, indent=2))
