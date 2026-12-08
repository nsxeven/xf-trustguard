# TrustGuard 0.1.0: size, cost per post and projected load

Sandbox measurements of the add-on's own code and SQL, run on 2026-12-09 against the code at commit `9dc9e22` (`src/` and `tests/` unchanged since), and a projection to F95zone's public post rate. Nothing here was run on XenForo or on F95zone. Raw data: `bench/results.json` and `bench/raw/`. Scripts: `bench/` (`bash bench/run_all.sh <dir>` runs everything).

"Before" figures are from the first benchmark (`cdcecb6`, code at `4095952`), before the performance fixes listed in `review/FIXES.md`.

## Headline numbers

- **Posts without external links (about 70% of posts): no database queries and about 0.17 ms of PHP.** With the default *Links only* scope the same goes for edits and conversations without a link.
- **A post with links: about 0.5 to 0.7 ms of PHP, 5 indexed reads (one is the registry secret) and one write transaction** (counter upsert, locked state merge, hourly stat, and the log row when logged). On a test MariaDB with 1M-row tables the whole check took **3.3 ms median, down from 6.6 ms**: the writes now commit once instead of three times.
- **Hourly prune: under 1 ms when there is nothing to delete, down from about 1.4 to 2.1 s** that scanned and locked about 1.66M index records and blocked counter writes.
- **At F95 scale** (at most 12,700 posts a day; DMs modelled at 1x and 3x that): **14 to 23 CPU-seconds a day (0.016 to 0.027% of one core), 0.9 to 1.8 SQL statements a second on average (9 to 18 at a 10x peak), about 7,200 to 14,600 write transactions a day, and roughly 0.15 to 0.26 GB of counter and log tables at steady state** plus user state.

Short form for a DM: *"In a sandbox, posts without links cost about 0.2 ms and no queries; a link post costs about 0.6 ms of PHP plus 5 indexed reads and one short write transaction, about 3 ms on a desktop MariaDB. At F95's post rate that is well under 0.1% of one CPU core and one or two queries a second."*

## Environment

| | |
|---|---|
| CPU | Intel Core i5-14400 (10 cores, 16 threads) |
| RAM | 32 GB |
| OS | Windows 11 (10.0.26300), git-bash. The desktop was in normal use during the run (about 35% CPU load from other programs), which shows in the p95 to max columns. |
| PHP | Official windows.php.net builds, no installer: **PHP 8.3.37 NTS x64 (VS16)** and **PHP 7.4.33 NTS x64 (VC15)**. OPcache on for CLI (JIT off), intl, mbstring, pdo_mysql. Native, not php-wasm. |
| Database | **MariaDB 11.4.14** Windows zip, started from a scratch directory on 127.0.0.1:33961. `innodb_buffer_pool_size=1G`, `innodb_flush_log_at_trx_commit=1` (default), doublewrite on, binary log off. Local disk, type not recorded. Stopped and its data directory deleted after each run. |
| Tests | `php tests/run.php`: `Tests: 142, passed: 142, failed: 0, assertions: 918` on native PHP 7.4.33 and 8.3.37, and under php-wasm 8.4.28. |

## Size

| | |
|---|---|
| Files in `src/` | 94: 82 PHP, `addon.json`, 11 `_data/*.xml` |
| PHP in `src/` (line classifier, `bench/loc.py`) | 7,738 lines: **5,158 code**, 1,720 comment, 860 blank |
| Code by folder | Core 2,305 (32 files), Signal 869 (19), Data 687 (11), Service 426 (5), Admin 375 (4), XF extensions 207 (6), Setup 106, Option 102 (2), Cron 63, Listener 18 |
| Tests | 18 files, 2,324 lines of code |
| Release zip | `dist/NSX-TrustGuard-0.1.0.zip`: **134 KB** (136,946 bytes), 97 entries, 382 KB unpacked |
| Database | **5 tables, 42 columns, 12 indexes** (5 primary keys + 7 secondary): `xf_nsx_tg_user_state` 14 columns / 2 indexes, `xf_nsx_tg_counter` 7 / 2, `xf_nsx_tg_event` 16 / 5, `xf_nsx_tg_stat` 3 / 1, `xf_nsx_tg_erase` 2 / 2 |
| Options | **118** in 8 groups (11 in the basic view); 18 signals in `Signal/Registry.php` |

## Method

### Engine benchmark (`bench/bench.php`)

- Uses the test harness (`tests/Support/Forum.php`) through a subclass, `bench/BenchForum.php`, for members, IP log, state rows and counter rows. Each check runs the same steps as `Service\Checker`: new `Settings` from the option values, exemption check, `Hasher`, new `Engine`, `prepare()`, the fan-out gate for link-free conversations, `AccountFacts::build()`, `run()`, the state merge (`StateMerge::apply`) and `EventLog::encodeSignals()` when the item is logged. **Default settings: Shadow mode, *Links only* scope.**
- 5,000 members: 80% veterans with link history, 10% veterans without, 6% newcomers, 4% hijacked (dormant, new network). Members 1 to 800 post the release threads; half of them are in a trusted group.
- Corpus (`bench/Corpus.php`, fixed seed): plain replies (quotes, BBCode, links to the forum itself), release posts with 1 to 3 mirrors on mega / pixeldrain / gofile / mediafire / workupload, suspicious links (unknown `.top` / `.click` hosts, shorteners, raw IP `.exe`, look-alike `f95z0ne-login.com`, defanged `hxxps://...[.]xyz`, `.apk`), 25 to 100 KB posts with and without mirrors, 50 to 80 link compilations, edits that add 1 or 2 links, replies quoting another member's link post, new conversations to 1 and to 20 recipients (30% with a link).
- 3,000 warm-up items (not recorded), then 120,000 recorded checks (20,000 plain, 10,000 of every other kind) in one shuffled stream, 7 simulated seconds apart (about 220 simulated hours, so the 24-hour windows fill up).
- Wall time per check from `hrtime()`. The in-memory stand-ins for the database are timed separately and subtracted; the database is measured on MariaDB instead.
- Memory: `memory_reset_peak_usage()` before each check, then peak minus the starting usage (PHP 8.2+, so PHP 8.3 only).
- `bench/breakdown.php` times the three steps of a link-free post separately, 20,000 times.

### Query mapping

The harness counts every point where `Service\Checker` or a `Data` class sends a statement. Read from `Service/Checker.php`, `Data/*.php` and `Core/Hasher.php`:

| Counter | Code on a live board | SQL |
|---|---|---|
| `q_secret` | `Hasher` calls `Data\Secret::get()` on first hash | `\XF::registry()->get('nsxTgSecret')`: one `xf_data_registry` primary-key read, unless XenForo already has it in memory or in a cache backend |
| `q_quote` | `Checker::quotedPosts()`, only when a quote attributed to a post contains links | `SELECT post_id, user_id, message FROM xf_post WHERE post_id IN (...)` (primary key, at most 20 IDs) |
| `q_state` | `UserStateStore::get()` | `SELECT * FROM xf_nsx_tg_user_state WHERE user_id = ?` |
| `q_change_log` | `AccountHistory::changeLog()` | `SELECT field, MAX(edit_date) FROM xf_change_log WHERE content_type='user' AND content_id=? AND field IN ('email','password') AND edit_date >= ? GROUP BY field` |
| `q_ip` | `AccountHistory::ipHistory()` | `SELECT ip FROM xf_ip WHERE user_id=? AND log_date BETWEEN ? AND ? ORDER BY log_date DESC LIMIT 200` |
| `q_counters` | `CounterStore::fetch()` | one `SELECT` on `xf_nsx_tg_counter` with `(user_id=? AND counter_hash IN (...)) OR (user_id=0 AND counter_hash IN (...))` |
| `q_fanout`, `w_fanout` | `Engine::fanOutGate()`, only with *All posts and DMs*, for a link-free new conversation | one counter `SELECT` and one upsert, autocommit |
| `w_counters` | `CounterStore::save()` | one multi-row `INSERT ... ON DUPLICATE KEY UPDATE` |
| `w_state` (3) | `UserStateStore::applyDelta()` | `INSERT IGNORE` + `SELECT ... FOR UPDATE` + `UPDATE` on `xf_nsx_tg_user_state` |
| `w_stat` | `Stats::bump()` | `INSERT ... ON DUPLICATE KEY UPDATE hits = hits + 1` on `xf_nsx_tg_stat` |
| `w_event` | `EventLog::insert()`, when `Verdict::isWorthLogging()` | `INSERT INTO xf_nsx_tg_event` |

All `w_*` statements of a check except the fan-out pair run inside one transaction owned by `Checker::commit()` (`Data\WriteTransaction::run()`), after XenForo's own save. Not counted: the options (already in memory), the user row (already loaded), `$user->Profile` for `password_date` (one primary-key read if XenForo has not loaded it yet), the report filed for Report-level items in Live mode (Shadow is the default), the review page and the cron.

### Database benchmark (`bench/db_bench.php`, `bench/run_mariadb.sh`)

- Tables created from `Setup.php`, written out as the DDL XenForo's schema manager produces (unsigned integers, `NOT NULL`, InnoDB, the same keys). XenForo's `xf_ip` and `xf_change_log` recreated with XenForo 2.2's columns and keys.
- Filled with **1,000,000 rows in each of the counter, user-state and event tables**, 3,000,000 `xf_ip` rows (150,000 members with 20 each) and 200,000 change-log rows. Counter kinds in the mix seen by the engine run.
- 10,000 simulated link posts (2 links, one on an unlisted host: 7 counter keys, 2 of them already stored): the 4 reads in autocommit, then `BEGIN`, counter upsert, the 3 state statements, stat upsert, event insert on every other check, `COMMIT`, with PDO prepared statements (native prepares). Plus 5,000 runs of the link-free DM fan-out pair, and a 150-key fetch and upsert for 50-link posts. Rows touched are `Handler_*` status deltas averaged over 200 calls; EXPLAIN for each `SELECT`.
- The `Cron\Prune` deletes as shipped (`DELETE ... LIMIT 5000` until fewer than 5,000 rows go), in `Prune::jobs()` order, plus the previous `kind <> 2` form for comparison. `bench/lock_probe.php` checks whether the prune blocks counter writes.

## Results: engine (PHP, no database)

![Engine time per check](latency.png)

| Kind of item | Checks | Avg size | Full check | Median µs | p95 | p99 | Mean | PHP 7.4 median | Mem KB (median) | Reads | Write statements | Commits |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Plain post, no links | 20,000 | 264 B | 0% | **172** | 286 | 1,105 | 235 | 162 | 25 | 0 | 0 | 0 |
| Release post, 1-3 mirrors | 10,000 | 387 B | 100% | **684** | 1,536 | 6,971 | 896 | 639 | 40 | 5 | 5.46 | 1 |
| Suspicious link | 10,000 | 131 B | 100% | 515 | 1,141 | 4,859 | 684 | 487 | 38 | 5 | 5.98 | 1 |
| Long post, no links | 10,000 | 63 KB | 0% | 8,085 | 18,694 | 27,079 | 9,062 | 7,701 | 103 | 0 | 0 | 0 |
| Long post with mirrors | 10,000 | 63 KB | 100% | 15,176 | 29,662 | 44,898 | 16,523 | 14,675 | 418 | 5 | 5.46 | 1 |
| 50-80 links | 10,000 | 4 KB | 100% | 3,933 | 11,244 | 18,208 | 5,058 | 3,480 | 291 | 5 | 6.00 | 1 |
| Edit adds a link | 10,000 | 221 B | 100% | 596 | 1,384 | 7,385 | 839 | 555 | 38 | 5 | 5.43 | 1 |
| Quotes a link post | 10,000 | 168 B | 0% | 192 | 348 | 1,388 | 262 | 185 | 25 | 1 | 0 | 0 |
| New conversation, 1 recipient | 10,000 | 166 B | 29% | 176 | 741 | 2,324 | 368 | 166 | 25 | 1.45 | 1.57 | 0.29 |
| New conversation, 20 recipients | 10,000 | 167 B | 30% | 177 | 843 | 2,885 | 400 | 168 | 25 | 1.51 | 1.80 | 0.30 |

"Reads" includes the registry read. "Write statements" counts the 3 state statements separately (counter upsert + 3 state + stat = 5, plus the share of items that were logged). Counter keys per full check: about 6 for a release post, 5 for an edit or a suspicious post, 4 to 5 for a conversation with a link, 157 for a 50-link post.

Link-free post, step by step (median of 20,000, in isolation): building `Settings` 1 µs, building the `Engine` (link extractor and 18 signal objects) 28 µs, `prepare()` (link extraction) 48 µs; **77 µs in total** on PHP 8.3 (76 µs on 7.4). The 172 µs in the table is the same work inside the mixed stream, with colder CPU caches.

Before and after for conversations (1 recipient, 30% with a link):

| | Before (`4095952`) | After |
|---|---:|---:|
| Conversations that run the full check | 100% | 29% (only those with a link) |
| Reads per conversation | 5 | 1.45 |
| Writes per conversation | 2.23 statements, 2.23 commits | 1.57 statements, 0.29 commits |
| Engine median | 365 µs | 176 µs |

Notes:

- With *Links only*, a conversation without a link returns from `Engine::prepare()` before any database work. With *All posts and DMs* it reads and writes only the sender's fan-out counter until the recipient count is reached (see the database results).
- Engine medians are 15 to 30% higher than in the first run (release post 544 to 684 µs). Part of that is the added work per check (state delta, 0-100 scale, check strengths) and part is the busier desktop during this run; PHP 7.4 in the same run is 5 to 12% faster than 8.3. Read the numbers as "well under 1 ms per ordinary link post", not as exact values.
- Long posts are the most expensive item for the CPU: link extraction and the SimHash fingerprint run over up to 128 KB. XenForo's default message limit is 25,000 characters, so 25 to 100 KB posts only happen where that limit was raised.
- p99 and max values include PHP garbage collection pauses and other programs on the desktop. The 50-link row's peak memory outliers come from the harness's own in-memory counter store (a 1.8M-entry PHP array) growing; that is not the add-on.

## Results: database (MariaDB 11.4, 1M-row tables)

| Statement | Median µs | p95 | p99 | Mean | Rows touched (Handler_*) | EXPLAIN |
|---|---:|---:|---:|---:|---|---|
| `state_get` | 168 | 325 | 459 | 183 | read_key 1 | const, PRIMARY, 1 row |
| `change_log` | 215 | 404 | 571 | 237 | read_key 1, few rows | range, `content_type_content_id_date`, 1 row; temporary + filesort for the `GROUP BY` on those rows |
| `ip_history` | 145 | 278 | 409 | 165 | read_key 1, read_prev 2.5 | range, `user_id_log_date`, 2 rows |
| `counters_fetch` (7 keys) | 137 | 326 | 521 | 175 | read_key 7 | range, PRIMARY, 7 rows |
| `counters_upsert` (7 rows), in the transaction | 203 | 455 | 699 | 293 | read_key 2, update 2, write 7 | |
| `state_insert_ignore` | 72 | 152 | 228 | 86 | write 1 | |
| `state_lock` (`FOR UPDATE`) | 95 | 196 | 285 | 110 | read_key 1 | const, PRIMARY, 1 row |
| `state_update` | 106 | 234 | 346 | 126 | read_key 1, update 1 | |
| `stat_bump` | 70 | 149 | 223 | 83 | read_key 1, update 1 | |
| `event_insert` | 84 | 179 | 258 | 100 | write 1 | |
| `COMMIT` | 1,822 | 7,858 | 16,591 | 2,798 | | |
| `counters_fetch`, 150 keys | 636 | 1,169 | 1,576 | 722 | | |
| `counters_upsert`, 150 rows | 2,858 | 4,933 | 18,117 | 3,431 | | |
| **All reads of one check** | **690** | 1,241 | 1,775 | 760 | | |
| **Write transaction** (with event row / without) | **2,609** / 2,503 | 8,717 | 17,889 | 3,669 / 3,542 | | |
| **Whole check** (with event row) | **3,329** | 9,730 | 19,858 | 4,431 | | |
| DM fan-out read (*All posts and DMs* only) | 167 | 426 | 671 | 228 | | |
| DM fan-out upsert (autocommit) | 1,734 | 2,103 | 3,323 | 1,835 | | |

Before and after for one link post:

| | Before (`4095952`) | After |
|---|---:|---:|
| Statements | 4 reads + 3 writes (+ registry) | 4 reads + 6 writes (+ registry) |
| Commits (log flushes) | 3 | 1 |
| Reads, median | 757 µs | 690 µs |
| Writes, median | 5,622 µs | 2,609 µs |
| **Whole check, median** | **6,557 µs** | **3,329 µs** |
| Whole check, p95 | 18,852 µs | 9,730 µs |

- Every `SELECT` uses an index and touches only the rows it returns. No full scans.
- The extra state statements cost about 0.3 ms together; the time saved is two fewer waits for the redo log flush (`innodb_flush_log_at_trx_commit=1`). That flush is disk latency on this machine, not database CPU; a server with a faster log device or a setting of 2 shows lower write times.
- On-disk size (InnoDB data + indexes, random-order primary keys): **113 bytes per counter row, 230 per user-state row, 301 per event row.**

### Hourly prune

| Job (as shipped, in run order) | Rows deleted | Time | Per 5,000 batch | Per row | Run with nothing to delete |
|---|---:|---:|---:|---:|---:|
| User state idle for 90 days | 99,282 | 3.0 s | 52 ms | 30 µs | 4.3 ms |
| **Short counters older than 7 days (`kind IN (1,3,4,5,6,7)`)** | 58,390 | 0.49 s | 37 ms | 8 µs | **0.08 to 3 ms** |
| Domain counters unused for 90 days | 3,911 | 40 ms | | 10 µs | 0.5 ms |
| Events older than 90 days | 100,248 | 3.7 s | 87 ms | 37 µs | 1.2 ms |
| *Previous form: short counters with `kind <> 2`* | 58,580 | 12.1 s | 726 ms | 206 µs | **1,671 to 2,071 ms** |

The previous `kind <> 2` condition could not use `last_seen` from the `(kind, last_seen)` key, so every hourly run read the whole counter index except domain rows (EXPLAIN: 1,196,643 entries) before it gave up. `bench/lock_probe.php` (1M rows, default `REPEATABLE READ`, nothing to delete):

| | Time | Index records locked | Concurrent counter upsert (existing row / new row) |
|---|---:|---:|---|
| Before: `kind <> 2` | 1,441 ms | 1,656,537 | both waited until the 1 s lock timeout (error 1205) |
| After: `kind IN (1,3,4,5,6,7)` | 1.2 ms | 8 | not blocked (1.7 / 1.6 ms) |

With plenty of expired rows both forms take about 31 ms per 5,000-row batch and block nothing. Each prune job also has its own half-second budget now, with user state first, so a counter backlog cannot starve the other jobs.

## Projection at F95zone scale

### Inputs

| Input | Value | Source |
|---|---|---|
| Posts per day `P` | 12,700 | Public post IDs: 22492575 at 2026-12-05 21:05 SGT and 22529208 at 2026-12-08 18:11 SGT, so about 36,600 IDs in about 69 h. **Upper bound**: IDs include deleted posts. (Forum statistics: 304,334 threads, 20,809,730 messages, 11,851,123 members.) |
| Private conversations per day `D` | `P` or `3P` | Unknown. All counted as **new** conversations, an upper bound. |
| Scope | *Links only* (default) | Link-free posts, edits and conversations cost no queries. |
| Post mix | 70% no links (69% plain + 1% long); 23% release posts with mirrors; 2% edits adding links; 2% quotes of link posts; 1% each suspicious, long with mirrors, 50+ links | 70% given; the rest assumed |
| Conversation mix | 95% to 1 recipient, 5% to 20 recipients, 30% with a link | Assumed |
| Peak | 10x the daily average rate | Assumed |
| Retention | Short counters 7 days after last use, domain history and user state 90 days, review log 90 days | Defaults (`Cron\Prune`, `Core\Settings`) |

### Formulas

For each kind of item `c`, `N_c` = `P` or `D` times its share.

- CPU-seconds per day = Σ `N_c` × mean engine time of `c` (PHP 8.3); share of one core = / 86,400; peak = 10 × that
- Statements per day = Σ `N_c` × (reads + write statements of `c`); per second = / 86,400
- Database time per day = Σ `N_c` × (mean MariaDB read latencies + mean write transaction) for the share that runs the full check (150-key forms for 50-link posts)
- Counter rows at steady state = new short-lived rows per day × 7 + new domain rows per day × 90. Every URL in the corpus was unique, so this is an upper bound.
- Review-log rows at steady state = Σ `N_c` × logged share of `c` × 90
- Size = rows × measured bytes per row; prune per hour = rows expiring per hour × measured delete cost per row

### Results (`bench/project.py`)

| | DMs = 1x posts | DMs = 3x posts |
|---|---:|---:|
| Items seen per day | 25,400 | 50,800 |
| ...of which run the full check (one write transaction each) | 7,247 | 14,628 |
| **CPU-seconds per day** | **13.6** | **23.0** |
| **Share of one core, average / 10x peak** | **0.016% / 0.16%** | **0.027% / 0.27%** |
| **SQL statements per day** (without the registry read) | **76,153** (68,906) | **153,331** (138,703) |
| ...reads / write statements | 36,487 / 39,666 | 73,393 / 79,937 |
| **Statements per second, average / 10x peak** | **0.88 / 8.8** | **1.8 / 18** |
| Database time per day (sum of statement latencies, mostly commit flushes) | 32 s | 64 s |
| New counter rows per day | 53,772 | 81,267 |
| Counter rows at steady state | 535,000 (58 MB) | 809,000 (87 MB) |
| Review-log rows per day / at steady state | 3,420 / 308,000 (88 MB) | 6,760 / 608,000 (175 MB) |
| Rows pruned per hour / delete cost per hour | 2,383 / 24 ms | 3,668 / 39 ms |
| Empty short-counter prune per hourly run, previous form / shipped | about 0.75 s / 0.08 ms | about 1.1 s / 0.08 ms |
| **Posts without links: count / CPU per day / queries** | **8,890 / 3.2 s / 0** | **8,890 / 3.2 s / 0** |

Before the fixes, the same projection at 1x gave 119,135 statements a day (1.4 a second) and 102 s of database time, mostly because every new conversation ran the full check.

User-state rows: one per member who posted a link (or, with *All posts and DMs*, started a conversation) in the last 90 days. That number is not public; at 230 bytes per row, 100,000 members take 22 MB, 500,000 take 110 MB, 1,000,000 take 219 MB.

With *All posts and DMs* every text-only post also runs the full check (about 3 to 3.5 ms of database time and one transaction each), and link-free conversations add the fan-out pair (about 2 ms, mostly its commit). At 1x that is roughly 8,900 more full checks and 8,900 fan-out pairs a day.

## Limits

- **This is not XenForo.** XenForo's bootstrap, entity loading, its own post-save queries and templates are not included. TrustGuard's cost comes on top of XenForo's normal cost of saving a post. The XenForo-facing code (`XF/Service/*`, `Service/Checker.php`, `Data/*`) was not executed; its statements were reproduced by hand from the source. `VERIFY.md` item 52 asks for the statement count on a live board.
- **Synthetic traffic.** The logged shares are not false-positive rates. In the corpus, uploaders also receive suspicious and 50-link items at random and the running score carries over, so many clean release posts reached Watch or more. Review-log volume is therefore an upper bound; the real figure will come from shadow mode.
- **Every URL in the corpus is unique**, so no counter row was ever reused. Real traffic repeats URLs and domains, which means fewer new rows.
- **The post rate is an upper bound** and the DM volume is a guess, modelled at 1x and 3x and all counted as new conversations.
- **One client, one desktop.** Loopback TCP, no concurrent load on the database, a 1 GB buffer pool holding most of the data, other programs using the CPU. Row-lock waits between concurrent posts by the same member were not measured. F95's real `xf_ip` is far larger than 3M rows; the lookup is an index range, so it grows slowly with table size as long as the index stays in memory.
- Reports filed in Live mode (Report level and up, at most 20 an hour by default) go through XenForo's report service and were not measured.
- PHP 7.4 has no `memory_reset_peak_usage()`, so memory is reported for PHP 8.3 only.

## Reproduce

```
# PHP and MariaDB unpacked from the official zips into one folder; no installers, no PATH changes
bash bench/run_all.sh <folder>      # tests, engine 8.3 + 7.4, breakdown, MariaDB, lock probe, size, projection, chart
```

Or step by step:

```
php -c php.ini tests/run.php
php -c php.ini bench/bench.php 10000 bench/raw/engine-php83.json
php -c php.ini bench/breakdown.php > bench/raw/breakdown-php83.json
bash bench/run_mariadb.sh <mariadb-11.4.14-winx64> <php.exe> <php.ini> 10000 bench/raw/db-mariadb.json
bash bench/run_mariadb.sh <mariadb-11.4.14-winx64> <php.exe> <php.ini> 0 bench/raw/lock-probe.json lock_probe.php
uv run python bench/loc.py > bench/raw/loc.json
uv run python bench/project.py                    # writes bench/results.json, prints the tables
uv run --with matplotlib python bench/chart.py    # writes docs/benchmark/latency.png
```

The engine benchmark takes about 7 minutes per PHP version; the database run about 6 minutes, most of it loading 6M rows.
