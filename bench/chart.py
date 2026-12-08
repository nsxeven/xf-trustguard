"""Bar chart of per-check engine time by category (PHP 8.3 native).

    uv run --with matplotlib python bench/chart.py

Reads bench/results.json, writes docs/benchmark/latency.png.
"""
import json
import pathlib

import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt  # noqa: E402

HERE = pathlib.Path(__file__).resolve().parent
OUT = HERE.parent / "docs" / "benchmark" / "latency.png"

LABELS = {
    "plain": "Plain post\n(no links)",
    "long_nolink": "Long post\n25-100 KB, no links",
    "allow_links": "Release post\n1-3 mirrors",
    "suspicious": "Suspicious\nlink",
    "long_links": "Long post\nwith mirrors",
    "link_heavy": "50-80 links",
    "edit_adds_link": "Edit adds\nlink",
    "quote_link": "Quotes a\nlink post",
    "dm_1": "DM to 1",
    "dm_20": "DM to 20",
}


def main():
    data = json.loads((HERE / "results.json").read_text(encoding="utf-8"))
    cats = data["engine"]["php83"]["categories"]
    old = data["engine"]["php74"]["categories"]
    order = sorted(cats, key=lambda c: cats[c]["us"]["median"])
    x = range(len(order))
    med = [cats[c]["us"]["median"] / 1000 for c in order]
    p95 = [cats[c]["us"]["p95"] / 1000 for c in order]
    med74 = [old[c]["us"]["median"] / 1000 for c in order]

    fig, ax = plt.subplots(figsize=(12, 5.5), dpi=120)
    w = 0.28
    ax.bar([i - w for i in x], med, w, label="Median, PHP 8.3", color="#2b6cb0")
    ax.bar(list(x), p95, w, label="p95, PHP 8.3", color="#90cdf4")
    ax.bar([i + w for i in x], med74, w, label="Median, PHP 7.4", color="#a0aec0")
    for i, v in enumerate(med):
        ax.text(i - w, v * 1.08, f"{v:.2f}" if v < 1 else f"{v:.1f}", ha="center", fontsize=7)
    ax.set_yscale("log")
    ax.set_ylabel("Milliseconds per check (log scale)")
    ax.set_xticks(list(x))
    ax.set_xticklabels([LABELS[c] for c in order], fontsize=8)
    ax.set_title("TrustGuard 0.1.0: engine time per check, by kind of post (native PHP, i5-14400, database excluded)")
    ax.legend(fontsize=8, loc="upper left")
    ax.grid(axis="y", which="both", alpha=0.25)
    fig.tight_layout()
    OUT.parent.mkdir(parents=True, exist_ok=True)
    fig.savefig(OUT)
    print(f"Wrote {OUT}")


if __name__ == "__main__":
    main()
