# TrustGuard 0.1.0: size, cost per post and projected load

Sandbox measurements of the add-on's own code and SQL, run on 2026-12-08 against commit `4095952`, and a projection to F95zone's public post rate. Nothing here was run on XenForo or on F95zone. Raw data: `bench/results.json` and `bench/raw/`. Scripts: `bench/`.

## Headline numbers

- **Posts without external links (about 70% of posts): no database queries and about 0.15 ms of PHP.** At F95's public rate that is about 2 CPU-seconds a day in total.
- **A post with links: about 0.5 ms of PHP, 4 indexed reads (plus 1 registry read) and 2 or 3 writes.** On a test MariaDB with 1M-row tables those queries took about 6.5 ms in total (median), most of it waiting for commits to be flushed to disk.
- **At F95 scale** (about 12,700 posts a day, private conversations modelled at 1x to 3x that): **10 to 20 CPU-seconds a day (0.01 to 0.02% of one core), 1.4 to 3.5 queries a second on average (14 to 35 at a 10x peak), and roughly 0.2 to 0.6 GB of tables at steady state.**

Short form for a DM: *"In a sandbox, posts without links cost about 0.15 ms and no queries; a link post costs about 0.5 ms of PHP plus 6 to 8 small indexed queries. At F95's post rate that works out to well under 0.1% of one CPU core and a few queries a second."*

One problem was found on the way (details under [Hourly prune](#hourly-prune)): the hourly cleanup of short-lived counters scans the whole counter index every hour and blocks counter writes while it runs. A one-line change to its `WHERE` clause removes it. `src/` was not changed by this work.

## Environment

| | |
|---|---|
| CPU | Intel Core i5-14400 (10 cores, 16 threads), from `/proc/cpuinfo` in git-bash |
| RAM | 32 GB |
| OS | Windows 11 (10.0.26300), git-bash |
| PHP | Official windows.php.net builds, no installer: **PHP 8.3.37 NTS x64 (VS16)** and **PHP 7.4.33 NTS x64 (VC15)**. OPcache on for CLI (JIT off), intl, mbstring, pdo_mysql. Native, not php-wasm. |
| Database | **MariaDB 11.4.14** Windows zip (sha256 checked against mariadb.org), started from a scratch directory on 127.0.0.1:33961. `innodb_buffer_pool_size=1G`, `innodb_flush_log_at_trx_commit=1` (default), doublewrite on, binary log off. Local disk, type not recorded. Stopped and its data directory deleted after each run. |
| Tests | `php tests/run.php` on the native builds: 102 tests, 647 assertions, all passed on 7.4.33 and 8.3.37 (the earlier runs in `review/FIXES.md` were php-wasm). |

## Size

| | |
|---|---|
| Files in the repository | 124 tracked; 82 in `src/` (71 PHP, `addon.json`, 10 `_data/*.xml`) |
| PHP in `src/` (line classifier, `bench/loc.py`) | 6,293 lines: **4,281 code**, 1,262 comment, 750 blank |
| PHP in `src/` (pygount 3.2) | 3,058 code, 1,253 "string", 40 documentation, 1,942 empty. pygount's PHP lexer files most docblock lines under "empty" or "string", so the classifier above is the better split. |
| Code by folder | Core 2,023 (29 files), Signal 858 (19), Data 465 (7), Service 345 (4), XF extensions 207 (6), Admin 169 (2), Setup 92, Cron 59, Option 50, Listener 13 |
| Tests | 11 files, 1,476 lines of code |
| Release zip | `dist/NSX-TrustGuard-0.1.0.zip`: **107 KB** (109,751 bytes), 85 entries, 305 KB unpacked |
| Database | **3 tables, 34 columns, 9 indexes** (3 primary keys + 6 secondary): `xf_nsx_tg_user_state` 11 columns / 2 indexes, `xf_nsx_tg_counter` 7 / 2, `xf_nsx_tg_event` 16 / 5 |
| Options | **110** in 10 option groups; 18 signals in `Signal/Registry.php` |

## Method

### Engine benchmark (`bench/bench.php`)

- Uses the test harness (`tests/Support/Forum.php`) through a subclass, `bench/BenchForum.php`, for members, IP log, state rows and counter rows. Each check runs the same steps as `Service\Checker`: new `Settings` from the option values, exemption check, `Hasher`, new `Engine`, `prepare()`, `AccountFacts::build()`, `run()`, and the commit-side work (`EventLog::encodeSignals()` when the item is logged). Default settings, Shadow mode.
- 5,000 members: 80% veterans with link history, 10% veterans without, 6% newcomers, 4% hijacked (dormant, new network). Members 1 to 800 post the release threads; half of them are in a trusted group.
- Corpus (`bench/Corpus.php`, fixed seed): plain replies (quotes, BBCode, links to the forum itself), release posts with 1 to 3 mirrors on mega / pixeldrain / gofile / mediafire / workupload, suspicious links (unknown `.top` / `.click` hosts, shorteners, raw IP `.exe`, look-alike `f95z0ne-login.com`, defanged `hxxps://...[.]xyz`, `.apk`), 25 to 100 KB posts with and without mirrors, 50 to 80 link compilations, edits that add 1 or 2 links to old posts, replies quoting another member's link post, new conversations to 1 and to 20 recipients (30% with a link).
- 3,000 warm-up items (not recorded), then 120,000 recorded checks (20,000 plain, 10,000 of every other kind) in one shuffled stream, 7 simulated seconds apart (about 220 simulated hours, so the 24-hour windows fill up).
- Wall time per check from `hrtime()`. The in-memory stand-ins for the database (IP log filter, counter lookup, quoted-post lookup, storing rows) are timed separately and subtracted; the database is measured on MariaDB instead.
- Memory: `memory_reset_peak_usage()` before each check, then peak minus the starting usage (PHP 8.2+, so PHP 8.3 only).
- `bench/breakdown.php` times the three steps of a link-free post separately, 20,000 times.

### Query mapping

The harness counts every point where `Service\Checker` or a `Data` class would send a query. Read from `Service/Checker.php`, `Data/*.php` and `Core/Hasher.php`:

| Counter | Code on a live board | SQL |
|---|---|---|
| `q_secret` | `Hasher` calls `Data\Secret::get()` on first hash | `\XF::registry()->get('nsxTgSecret')`: one `xf_data_registry` primary-key read, unless XenForo already has it in memory or in a cache backend |
| `q_quote` | `Checker::quotedPosts()`, only when a quote attributed to a post contains links | `SELECT post_id, user_id, message FROM xf_post WHERE post_id IN (...)` (primary key, at most 20 IDs) |
| `q_state` | `UserStateStore::get()` | `SELECT * FROM xf_nsx_tg_user_state WHERE user_id = ?` |
| `q_change_log` | `AccountHistory::changeLog()` | `SELECT field, MAX(edit_date) FROM xf_change_log WHERE content_type='user' AND content_id=? AND field IN ('email','password') AND edit_date >= ? GROUP BY field` |
| `q_ip` | `AccountHistory::ipHistory()` | `SELECT ip FROM xf_ip WHERE user_id=? AND log_date BETWEEN ? AND ? ORDER BY log_date DESC LIMIT 200` |
| `q_counters` | `CounterStore::fetch()` | one `SELECT` on `xf_nsx_tg_counter` with `(user_id=? AND counter_hash IN (...)) OR (user_id=0 AND counter_hash IN (...))` |
| `w_counters` | `CounterStore::save()` | one multi-row `INSERT ... ON DUPLICATE KEY UPDATE` |
| `w_state` | `UserStateStore::save()` | `INSERT ... ON DUPLICATE KEY UPDATE` on `xf_nsx_tg_user_state` |
| `w_event` | `EventLog::insert()`, when `Verdict::isWorthLogging()` | `INSERT INTO xf_nsx_tg_event` |

Not counted: the options (`\XF::options()` is already in memory), the user row (already loaded as an entity), `$user->Profile` for `password_date` (one primary-key read if XenForo has not loaded the profile yet in that request), Enforce-mode actions in `ActionRunner` (alerts, containment; Shadow is the default), the review page and the cron.

The three writes run after XenForo's own save (`parent::_save()`), so each is its own autocommit transaction.

### Database benchmark (`bench/db_bench.php`, `bench/run_mariadb.sh`)

- Tables created from `Setup.php`, written out as the DDL XenForo's schema manager produces (unsigned integers, `NOT NULL`, InnoDB, the same keys). XenForo's `xf_ip` and `xf_change_log` recreated with XenForo 2.2's columns and keys.
- Filled with **1,000,000 rows in each add-on table**, 3,000,000 `xf_ip` rows (150,000 members with 20 each) and 200,000 change-log rows. Counter kinds in the mix seen by the engine run (31% each URL, shared URL, spread; 4% domain; the rest layouts and DMs).
- 10,000 simulated link posts (2 links, one on an unlisted host: 7 counter keys, 2 of them already stored), each running the 7 queries above with PDO prepared statements (native prepares), plus a 150-key fetch and upsert for 50-link posts. Rows touched are `Handler_*` status deltas averaged over 200 calls; EXPLAIN for each `SELECT`.
- The four `Cron\Prune` jobs run as shipped (`DELETE ... LIMIT 5000` until fewer than 5,000 rows go), plus one variant of the short-counter job for comparison. `bench/lock_probe.php` checks whether the prune blocks counter writes.

## Results: engine (PHP, no database)

![Engine time per check](latency.png)

| Kind of item | Checks | Avg size | Scored | Median µs | p95 | p99 | Max | PHP 7.4 median | Mem KB (median) | Reads | Writes |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Plain post, no links | 20,000 | 264 B | 0% | **145** | 215 | 286 | 5,260 | 141 | 25 | 0 | 0 |
| Release post, 1-3 mirrors | 10,000 | 387 B | 100% | **544** | 773 | 914 | 2,853 | 520 | 41 | 5 | 2.44 |
| Suspicious link | 10,000 | 131 B | 100% | 415 | 588 | 724 | 6,798 | 406 | 39 | 5 | 2.98 |
| Long post, no links | 10,000 | 63 KB | 0% | 5,978 | 9,600 | 10,387 | 13,780 | 6,263 | 103 | 0 | 0 |
| Long post with mirrors | 10,000 | 63 KB | 100% | 10,643 | 16,399 | 17,802 | 41,528 | 11,406 | 419 | 5 | 2.44 |
| 50-80 links | 10,000 | 4 KB | 100% | 2,919 | 3,499 | 3,891 | 60,070 | 2,715 | 292 | 5 | 2.99 |
| Edit adds a link | 10,000 | 221 B | 100% | 468 | 714 | 847 | 2,583 | 451 | 39 | 5 | 2.44 |
| Quotes a link post | 10,000 | 168 B | 0% | 164 | 241 | 323 | 3,115 | 161 | 25 | 1 | 0 |
| New conversation, 1 recipient | 10,000 | 166 B | 100% | 365 | 578 | 704 | 6,624 | 352 | 31 | 5 | 2.23 |
| New conversation, 20 recipients | 10,000 | 167 B | 100% | 447 | 666 | 798 | 3,295 | 424 | 33 | 5 | 2.94 |

"Reads" includes the registry read; without it a scored check makes 4 reads. "Writes" is 2 plus the share of items that were logged (see the corpus caveat below). Counter keys per scored check: about 6 for a release post, 5 for an edit or a suspicious post, 2 for a conversation, 157 for a 50-link post.

Link-free post, step by step (median of 20,000, in isolation): building `Settings` 1.5 µs, building the `Engine` (link extractor and 18 signal objects) 29 µs, `prepare()` (link extraction) 44 µs; **75 µs in total** on both PHP 8.3 and 7.4. The 145 µs in the table is the same work inside the mixed stream, with colder CPU caches.

Notes:

- New conversations are scored even without links (`Engine::prepare()` only returns early for posts), so every new conversation takes the full path. Replies inside an existing conversation without links return early.
- Long posts are the most expensive item for the CPU: link extraction and the SimHash fingerprint run over up to 128 KB. XenForo's default message limit is 25,000 characters, so 25 to 100 KB posts only happen where that limit was raised.
- Max values include PHP garbage collection pauses. The 50-link row's 82 MB peak memory (not shown) came from the harness's own in-memory counter store (a 1.8M-entry PHP array) growing during that check; it is not the add-on.
- PHP 7.4 and 8.3 are within about 7% of each other.

## Results: database (MariaDB 11.4, 1M-row tables)

| Query | Median µs | p95 | p99 | Mean | Rows touched (Handler_*) | EXPLAIN |
|---|---:|---:|---:|---:|---|---|
| `state_get` | 184 | 384 | 586 | 213 | read_key 1 | const, PRIMARY, 1 row |
| `change_log` | 233 | 508 | 761 | 278 | read_key 1, few rows | range, `content_type_content_id_date`, 1 row; temporary + filesort for the `GROUP BY` on those rows |
| `ip_history` | 157 | 366 | 553 | 191 | read_key 1, read_prev 2.5 | range, `user_id_log_date`, 1 row |
| `counters_fetch` (7 keys) | 148 | 396 | 593 | 190 | read_key 7 | range, PRIMARY, 7 rows |
| `counters_upsert` (7 rows) | 1,948 | 4,767 | 10,250 | 2,384 | read_key 2, update 2, write 7 | |
| `state_upsert` | 1,843 | 5,200 | 10,177 | 2,305 | read_key 1, update 1, write 1 | |
| `event_insert` | 1,841 | 4,675 | 9,881 | 2,242 | write 1 | |
| `counters_fetch`, 150 keys | 536 | 877 | 1,207 | 584 | | |
| `counters_upsert`, 150 rows | 2,776 | 3,725 | 15,122 | 3,156 | | |
| **All reads of one check** | **757** | 1,527 | 2,100 | 871 | | |
| **All writes of one check** | **5,622** | 17,859 | 28,963 | 6,932 | | |
| **Whole check** | **6,557** | 18,852 | 29,794 | 7,803 | | |

- Every `SELECT` uses an index and touches only the rows it returns. No full scans.
- The writes take about 1.8 ms each because each one is its own transaction and waits for the redo log flush (`innodb_flush_log_at_trx_commit=1`). That is disk latency on this machine, not database CPU. An earlier full run gave the same medians (6.4 ms per check) with a p95 of 7.8 ms; the tail depends on the disk.
- On-disk size (InnoDB data + indexes, random-order primary keys): **106 bytes per counter row, 216 per user-state row, 300 per event row.**

### Hourly prune

| Job (as shipped) | Rows deleted | Time | Per 5,000 batch | Per row | Run with nothing to delete |
|---|---:|---:|---:|---:|---:|
| Events older than 90 days | 100,248 | 1.9 s | 77 ms | 19 µs | 2 ms |
| Domain counters unused for 90 days | 3,907 | 0.8 s | | 201 µs | 0.6 ms |
| **Short counters older than 7 days (`kind <> 2`)** | 58,537 | 10.7 s | **710 ms** | 182 µs | **1,942 ms** |
| User state idle for 90 days | 99,284 | 2.9 s | 48 ms | 29 µs | 4.5 ms |
| *Not shipped: the same job with `kind IN (1,3,4,5,6,7)`* | 58,334 | 0.43 s | 36 ms | 7 µs | **0.09 ms** |

**Finding.** `Cron/Prune.php` deletes short-lived counters with `kind <> 2 AND last_seen < ?`. MariaDB cannot use `last_seen` from the `(kind, last_seen)` key with a `<>` on `kind`, so EXPLAIN shows a range over 1,171,792 index entries: the whole table except domain rows. Each hourly run ends with a batch of fewer than 5,000 rows, and that batch reads the whole range before it gives up. `bench/lock_probe.php` (1M rows, default `REPEATABLE READ`): with nothing left to delete, the shipped statement took 1.5 s and locked 1,622,134 index records, and a concurrent per-post counter upsert (on an existing row and on a new one) waited until the 1-second lock timeout. With `kind IN (1,3,4,5,6,7)` the same statement took 0.3 ms, locked 8 records and blocked nothing. When there are plenty of expired rows, both forms take about 30 ms per batch.

What this means on a live board: once an hour, for roughly 0.9 to 2 s at 0.5M to 1.2M counter rows (growing with the table), link posts and new conversations that write counter rows wait for the prune statement to finish (the cron runs it in autocommit, so the locks last as long as the statement). Also, the short-counter job runs before the user-state job inside a 2-second budget, so on a large counter table the user-state cleanup can be skipped every hour. Suggested fix for the code owners: list the kinds (`kind IN (...)`, or one `kind = ?` delete per kind). Not changed here because `src/` is under audit.

## Projection at F95zone scale

### Inputs

| Input | Value | Source |
|---|---|---|
| Posts per day `P` | 12,700 | Public post IDs: 22492575 at 2026-12-05 21:05 SGT and 22529208 at 2026-12-08 18:11 SGT, so about 36,600 IDs in about 69 h. Upper bound: IDs include deleted posts. (Forum statistics: 304,334 threads, 20,809,730 messages, 11,851,123 members.) |
| Private conversations per day `D` | `P` or `3P` | Unknown. All counted as **new** conversations, which is an upper bound (replies without links cost no queries). |
| Post mix | 70% no links (69% plain + 1% long); 23% release posts with mirrors; 2% edits adding links; 2% quotes of link posts; 1% each suspicious, long with mirrors, 50+ links | 70% given; the rest assumed |
| Conversation mix | 95% to 1 recipient, 5% to 20 recipients, 30% with a link | Assumed |
| Peak | 10x the daily average rate | Assumed |
| Retention | Short counters 7 days after last use, domain history and user state 90 days, review log 90 days | Defaults (`Cron\Prune`, `Core\Settings`) |

### Formulas

For each kind of item `c`, `N_c` = `P` or `D` times its share.

- CPU-seconds per day = Σ `N_c` × mean engine time of `c` (table above, PHP 8.3)
- Share of one core = CPU-seconds per day / 86,400; peak = 10 × that
- Queries per day = Σ `N_c` × (reads + writes of `c`); per second = / 86,400
- Database time per day = Σ `N_c` × sum of the mean MariaDB latencies of the queries `c` issues (150-key forms for 50-link posts)
- Counter rows at steady state = new short-lived rows per day × 7 + new domain rows per day × 90. New rows per item come from the engine run, where every URL was unique, so this is an upper bound.
- Review-log rows at steady state = Σ `N_c` × logged share of `c` × 90
- Size = rows × measured bytes per row
- Prune per hour = (new counter rows + new log rows) / 24 × measured delete cost per row, plus the scan described above

### Results (`bench/project.py`)

| | DMs = 1x posts | DMs = 3x posts |
|---|---:|---:|
| Items checked per day | 25,400 | 50,800 |
| ...of which scored (reach the database) | 16,256 | 41,656 |
| **CPU-seconds per day** | **10.4** | **20.1** |
| **Share of one core, average / 10x peak** | **0.012% / 0.12%** | **0.023% / 0.23%** |
| **Queries per day** (without the registry read) | **119,135** (102,879) | **303,732** (262,076) |
| ...reads / writes | 81,534 / 37,601 | 208,534 / 95,198 |
| **Queries per second, average / 10x peak** | **1.4 / 14** | **3.5 / 35** |
| Database time per day (sum of query latencies, mostly commit flushes) | 102 s | 259 s |
| New counter rows per day | 54,546 | 83,591 |
| Counter rows at steady state | 543,000 (55 MB) | 832,000 (84 MB) |
| Review-log rows per day / at steady state | 5,089 / 458,000 (131 MB) | 11,886 / 1,070,000 (306 MB) |
| Rows pruned per hour | 2,485 | 3,978 |
| Prune delete cost per hour | 21 ms | 35 ms |
| Prune scan per hourly run, as shipped / with `kind IN (...)` | about 0.9 s / under 1 ms | about 1.3 s / under 1 ms |
| **Posts without links: count / CPU per day / queries** | **8,890 / 2.1 s / 0** | **8,890 / 2.1 s / 0** |

User-state rows: one per member who posted a link or started a conversation in the last 90 days. That number is not public; at 216 bytes per row, 100,000 members take 21 MB, 500,000 take 103 MB, 1,000,000 take 206 MB.

Where the queries come from: at 1x, new conversations account for about 92,000 of the 119,000 daily queries, because every new conversation is scored, with or without a link. Link posts account for the rest; posts without links add none.

## Limits

- **This is not XenForo.** XenForo's bootstrap, entity loading, its own post-save queries and templates are not included. TrustGuard's cost comes on top of XenForo's normal cost of saving a post. The XenForo-facing code (`XF/Service/*`, `Service/Checker.php`, `Data/*`) was not executed; its queries were reproduced by hand from the source.
- **Synthetic traffic.** The scored and logged shares in the tables are not false-positive rates. In the corpus, uploaders also receive suspicious and 50-link items at random and the running score carries over, so many clean release posts reached tier 1 or more. A separate check in a fresh forum (8 release posts from one veteran, 3 hours apart) scored 0 every time. Review-log volume is therefore an upper bound; the real figure will come from shadow mode.
- **Every URL in the corpus is unique**, so no counter row was ever reused. Real traffic repeats URLs and domains, which means fewer new rows.
- **The post rate is an upper bound** and the DM volume is a guess, modelled at 1x and 3x and all counted as new conversations.
- **The database ran on a desktop**: one client, loopback TCP, no concurrent load, a 1 GB buffer pool holding most of the data. Write latency depends on the disk and on `innodb_flush_log_at_trx_commit`; a server with a faster log device or a setting of 2 will show lower write times. F95's real `xf_ip` is far larger than 3M rows; the lookup is an index range, so it grows slowly with table size as long as the index stays in memory.
- PHP 7.4 has no `memory_reset_peak_usage()`, so memory is reported for PHP 8.3 only.
- **Code version.** Measured at `4095952`. While this ran, uncommitted changes appeared in `src/` (for example `UserStateStore::applyDelta()`, which turns the state write into `INSERT IGNORE` + `SELECT ... FOR UPDATE` + `UPDATE` in one transaction, adding 2 statements per scored check but still one commit, and 3 new user-state columns). A short re-run of the engine benchmark on that working tree (300 items per kind) gave the same per-check times within a few percent. The database figures were not re-run.

## Reproduce

```
# PHP and MariaDB unpacked from the official zips into a scratch folder; no installers, no PATH changes
php -c php.ini tests/run.php
php -c php.ini bench/bench.php 10000 bench/raw/engine-php83.json
php -c php.ini bench/breakdown.php > bench/raw/breakdown-php83.json
bash bench/run_mariadb.sh <mariadb-11.4.14-winx64> <php.exe> <php.ini> 10000 bench/raw/db-mariadb.json
bash bench/run_mariadb.sh <mariadb-11.4.14-winx64> <php.exe> <php.ini> 0 bench/raw/lock-probe.json lock_probe.php
uv run python bench/loc.py > bench/raw/loc.json
uv run python bench/project.py                    # writes bench/results.json, prints the tables
uv run --with matplotlib python bench/chart.py    # writes docs/benchmark/latency.png
```

The engine benchmark takes about 5 minutes per PHP version; the database run takes about 6 minutes, most of it loading 6M rows.
