"""Renumber the numbered items in VERIFY.md so they run 1..N without gaps."""
import re
from pathlib import Path

path = Path(__file__).resolve().parent.parent / "VERIFY.md"
counter = 0


def renumber(match):
    global counter
    counter += 1
    return f"{counter}. "


text = re.sub(r"^\d+\. ", renumber, path.read_text(encoding="utf-8"), flags=re.M)
path.write_text(text, encoding="utf-8", newline="\n")
print(f"VERIFY.md: {counter} items")
