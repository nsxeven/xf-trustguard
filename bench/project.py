"""Merge the raw benchmark outputs and project the load at F95zone scale.

    uv run python bench/project.py

Reads bench/raw/{engine-php83,engine-php74,breakdown-php83,breakdown-php74,db-mariadb,lock-probe,loc}.json,
writes bench/results.json and prints the Markdown tables used in
docs/benchmark/BENCHMARK.md. Every assumption is a named constant below.
"""
import json
import math
import pathlib

HERE = pathlib.Path(__file__).resolve().parent
RAW = HERE / "raw"

# --- Public datapoints (read 2026-12-08) -------------------------------------
POSTS_PER_DAY = 12_700          # ~36,600 post ids in ~69 h; upper bound (ids include deleted posts)
DM_FACTORS = [1, 3]             # DM volume unknown: modelled as 1x and 3x post volume
PEAK_FACTOR = 10                # short peak = 10x the daily average rate

# --- Assumed traffic mix (shares of checks) -----------------------------------
# Posts: 70% without external links (given); the link share is split by assumption.
POST_MIX = {
    "plain": 0.69,
    "long_nolink": 0.01,
    "allow_links": 0.23,
    "suspicious": 0.01,
    "long_links": 0.01,
    "link_heavy": 0.01,
    "edit_adds_link": 0.02,
    "quote_link": 0.02,
}
# DMs: every DM counted as a new conversation (upper bound: replies inside an
# existing conversation without links leave before any database work).
DM_MIX = {"dm_1": 0.95, "dm_20": 0.05}

# --- Retention (defaults in Core\Settings and Cron\Prune) ---------------------
SHORT_COUNTER_DAYS = 7          # Cron\Prune::SHORT_COUNTER_DAYS (all kinds except domain)
HISTORY_DAYS = 90               # historyRetentionDays (domain rows, user state)
LOG_DAYS = 90                   # logRetentionDays
KIND_DOMAIN = 2

READ_OPS = ["q_quote", "q_secret", "q_state", "q_change_log", "q_ip", "q_counters", "q_fanout"]
# w_state counts the three statements of UserStateStore::applyDelta().
WRITE_OPS = ["w_counters", "w_state", "w_stat", "w_event", "w_fanout"]


def load(name):
    return json.loads((RAW / name).read_text(encoding="utf-8"))


def fmt(n, digits=0):
    if isinstance(n, float) and digits:
        return f"{n:,.{digits}f}"
    return f"{round(n):,}"


def main():
    e83 = load("engine-php83.json")
    e74 = load("engine-php74.json")
    b83 = load("breakdown-php83.json")
    b74 = load("breakdown-php74.json")
    db = load("db-mariadb.json")
    loc = load("loc.json")
    cats = e83["categories"]

    # Per-check database time, from the MariaDB medians (mean is used for totals).
    q = db["queries"]
    db_read_us = sum(q[k]["mean_us"] for k in ["state_get", "change_log", "ip_history", "counters_fetch"])
    # Writes: one transaction (BEGIN .. COMMIT) per scored check; the event row adds to it when logged.
    txn_us = db["commit_writes_no_event"]["mean_us"]
    txn_event_extra_us = max(0.0, db["commit_writes"]["mean_us"] - txn_us)
    dm_fetch_us = db["dm_fast_path"]["fetch"]["mean_us"]
    dm_upsert_us = db["dm_fast_path"]["upsert"]["mean_us"]

    def db_us(cat):
        c = cats[cat]["ops_avg"]
        full = c["q_state"]  # share of checks that took the full path
        if cat == "link_heavy":
            reads = db_read_us - q["counters_fetch"]["mean_us"] + q["counters_fetch_150_keys"]["mean_us"]
            writes = txn_us - q["counters_upsert"]["mean_us"] + q["counters_upsert_150_rows"]["mean_us"]
        else:
            reads, writes = db_read_us, txn_us
        return (c["q_quote"] * q["state_get"]["mean_us"] + full * (reads + writes)
                + c["w_event"] * txn_event_extra_us
                + c["q_fanout"] * dm_fetch_us + c["w_fanout"] * dm_upsert_us)

    def per_check(cat):
        c = cats[cat]["ops_avg"]
        return {
            "cpu_us": cats[cat]["us"]["mean"],
            "reads": sum(c[k] for k in READ_OPS),
            "reads_no_registry": sum(c[k] for k in READ_OPS if k != "q_secret"),
            "writes": sum(c[k] for k in WRITE_OPS),
            "db_us": db_us(cat),
            "events": c["w_event"],
            "new_short_rows": None,
        }

    # Counter rows created per check, split by kind, from the engine run's store.
    total_new = sum(e83["store"]["new_rows_by_kind"].values())
    domain_share = e83["store"]["new_rows_by_kind"].get(str(KIND_DOMAIN), 0) / total_new

    scenarios = {}
    for factor in DM_FACTORS:
        dms = POSTS_PER_DAY * factor
        counts = {cat: POSTS_PER_DAY * share for cat, share in POST_MIX.items()}
        counts.update({cat: dms * share for cat, share in DM_MIX.items()})
        cpu_s = reads = reads_nr = writes = db_s = events = new_rows = 0.0
        for cat, n in counts.items():
            p = per_check(cat)
            cpu_s += n * p["cpu_us"] / 1e6
            reads += n * p["reads"]
            reads_nr += n * p["reads_no_registry"]
            writes += n * p["writes"]
            db_s += n * p["db_us"] / 1e6
            events += n * p["events"]
            new_rows += n * cats[cat]["ops_avg"]["counter_rows_new"]
        checks = sum(counts.values())
        scored = sum(n * cats[cat]["scored_share"] for cat, n in counts.items())
        queries = reads + writes
        new_domain = new_rows * domain_share
        new_short = new_rows - new_domain
        counter_rows = new_short * SHORT_COUNTER_DAYS + new_domain * HISTORY_DAYS
        event_rows = events * LOG_DAYS
        sizes = db["sizes"]
        mb = lambda rows, table: rows * sizes[table]["bytes_per_row"] / 1048576
        prune_rows_per_hour = (new_rows + events) / 24
        pr = db["prune"]
        delete_ms = (new_rows / 24 * pr["short_counters_kind_in_list"]["us_per_row"]
                     + events / 24 * pr["event_older_than_90d"]["us_per_row"]) / 1000
        bench_counter_rows = int(pr["previous_short_counters_kind_not_2"]["explain"][0]["rows"])
        previous_scan_ms = pr["empty_short_counter_run_ms"]["previous_kind_not_2"] * counter_rows / bench_counter_rows
        no_link = {cat: counts[cat] for cat in ["plain", "long_nolink"]}
        no_link_cpu = sum(n * cats[c]["us"]["mean"] / 1e6 for c, n in no_link.items())
        scenarios[f"dm_{factor}x"] = {
            "checks_per_day": round(checks),
            "scored_checks_per_day": round(scored),
            "cpu_seconds_per_day": round(cpu_s, 1),
            "cpu_core_percent_avg": round(cpu_s / 86400 * 100, 4),
            "cpu_core_percent_peak10x": round(cpu_s / 86400 * 100 * PEAK_FACTOR, 3),
            "queries_per_day": round(queries),
            "queries_per_day_without_registry": round(reads_nr + writes),
            "queries_per_second_avg": round(queries / 86400, 2),
            "queries_per_second_peak10x": round(queries / 86400 * PEAK_FACTOR, 1),
            "reads_per_day": round(reads),
            "writes_per_day": round(writes),
            "db_seconds_per_day": round(db_s, 1),
            "counter_rows_new_per_day": round(new_rows),
            "event_rows_per_day": round(events),
            "steady_counter_rows": round(counter_rows),
            "steady_counter_mb": round(mb(counter_rows, "xf_nsx_tg_counter"), 1),
            "steady_event_rows": round(event_rows),
            "steady_event_mb": round(mb(event_rows, "xf_nsx_tg_event"), 1),
            "prune_rows_per_hour": round(prune_rows_per_hour),
            "prune_delete_ms_per_hour": round(delete_ms, 1),
            "prune_previous_short_counter_scan_ms_per_run": round(previous_scan_ms),
            "prune_shipped_short_counter_scan_ms_per_run": pr["empty_short_counter_run_ms"]["shipped_kind_in_list"],
            "no_link_posts_per_day": round(sum(no_link.values())),
            "no_link_cpu_seconds_per_day": round(no_link_cpu, 1),
        }

    # User state: one row per member who posted a link or started a conversation in 90 days.
    state_bpr = db["sizes"]["xf_nsx_tg_user_state"]["bytes_per_row"]
    state_rows = {n: round(n * state_bpr / 1048576, 1) for n in [100_000, 500_000, 1_000_000]}

    results = {
        "generated_by": "bench/project.py",
        "engine": {"php83": e83, "php74": e74},
        "no_link_breakdown": {"php83": b83, "php74": b74},
        "db": db,
        "prune_lock_probe": load("lock-probe.json"),
        "size": loc,
        "assumptions": {
            "posts_per_day": POSTS_PER_DAY,
            "dm_factors": DM_FACTORS,
            "peak_factor": PEAK_FACTOR,
            "post_mix": POST_MIX,
            "dm_mix": DM_MIX,
            "short_counter_days": SHORT_COUNTER_DAYS,
            "history_days": HISTORY_DAYS,
            "log_days": LOG_DAYS,
        },
        "projection": scenarios,
        "user_state_mb_by_rows": state_rows,
    }
    (HERE / "results.json").write_text(json.dumps(results, indent=2), encoding="utf-8")

    # Markdown
    print("### Engine (PHP 8.3 / 7.4), per check\n")
    print("| Category | n | Avg size | Scored | Median µs | p95 | p99 | Max | 7.4 median | Mem KB (median) | Reads | Writes |")
    print("|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|")
    for cat, c in cats.items():
        o = c["ops_avg"]
        r = sum(o[k] for k in READ_OPS)
        w = sum(o[k] for k in WRITE_OPS)
        size = c["avg_bytes"]
        size_s = f"{size/1024:.0f} KB" if size > 4096 else f"{size} B"
        print(f"| {cat} | {c['n']:,} | {size_s} | {c['scored_share']*100:.0f}% | {c['us']['median']:,} | {c['us']['p95']:,} | {c['us']['p99']:,} | {c['us']['max']:,} | {e74['categories'][cat]['us']['median']:,} | {c['mem_kb']['median']} | {r:.2f} | {w:.2f} |")
    print("\n### Projection\n")
    keys = list(next(iter(scenarios.values())).keys())
    print("| Metric | " + " | ".join(scenarios) + " |")
    print("|---|" + "---:|" * len(scenarios))
    for k in keys:
        print(f"| {k} | " + " | ".join(f"{scenarios[s][k]:,}" for s in scenarios) + " |")
    print("\nuser_state MB by rows:", state_rows)


if __name__ == "__main__":
    main()
