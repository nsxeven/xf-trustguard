"""
Rough PHP 7.2 compatibility scan for syntax that php -l on 7.4 would accept.

Flags arrow functions, ??=, typed properties, array unpacking with spread,
trailing commas in calls, and PHP 8 functions/operators.

    python tools/check_php72.py
"""
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PATTERNS = {
    "arrow function (7.4)": re.compile(r"\bfn\s*\("),
    "??= (7.4)": re.compile(r"\?\?="),
    "typed property (7.4)": re.compile(r"^\s*(public|protected|private)\s+(static\s+)?(?!static\b|function\b|const\b)\??[A-Za-z_\\]+\s+\$\w+", re.M),
    "array spread (7.4)": re.compile(r"\[\s*\.\.\.\$"),
    "trailing comma in call (7.3)": re.compile(r",\s*\n\s*\)\s*[;,)]"),
    "nullsafe ?-> (8.0)": re.compile(r"\?->"),
    "match (8.0)": re.compile(r"\bmatch\s*\("),
    "str_contains/starts_with (8.0)": re.compile(r"\bstr_(contains|starts_with|ends_with)\s*\("),
    "union type (8.0)": re.compile(r"function\s+\w+\([^)]*\b\w+\|\w+\s+\$"),
}

problems = 0
files = [p for p in ROOT.rglob("*.php") if "dist" not in p.parts and "node_modules" not in p.parts]
for path in files:
    text = path.read_text(encoding="utf-8")
    for label, pattern in PATTERNS.items():
        for match in pattern.finditer(text):
            line = text.count("\n", 0, match.start()) + 1
            print(f"{path.relative_to(ROOT)}:{line}: {label}")
            problems += 1

print(f"Scanned {len(files)} PHP files, {problems} PHP 7.2 compatibility problem(s).")
sys.exit(1 if problems else 0)
