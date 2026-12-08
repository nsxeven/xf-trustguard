# TrustGuard for XenForo 2.2/2.3: threat model and risk-scoring spec

**Status:** design spec, no code. **Audience:** add-on developer, F95zone admins/mods, QA.
**Goal:** detect and contain link spam from *aged* accounts that have been taken over. XenForo's built-in spam checks mostly skip these accounts because they gate on message count and registration age.
**Non-goals:** auto-banning, content classification ML, replacing CAPTCHA/registration defences.

---

## 0. Design principles

1. **Score the behaviour, not just the account age.** An aged account is "trusted" only until its behaviour changes sharply.
2. **Cheap inline, heavy deferred.** Inline work on submit is O(links + text length), with at most around 6 indexed lookups and no network calls.
3. **Containment over punishment.** Escalate in this order: moderation queue, then link block, then session reset. Never ban automatically.
4. **Explainable.** Every score change stores the signal codes that fired and their points.
5. **Shadow first.** Ship in dry-run mode, then tune using logged data.
6. **Privacy by default.** Store no raw content. URLs and fingerprints are hashed. IPs are hashed or truncated. All data has a TTL.

---

## 1. Threat model

### 1.1 Assets and actors
- **Assets:** forum members (malware and phishing victims), F95's reputation and its search/ad standing, moderator time, the accounts themselves.
- **Attacker:** a commodity operator who works from combo lists and runs scripted or semi-manual posting. Usually financially motivated: info-stealers, crypto drainers, ad and affiliate fraud, credential phishing for F95 or Patreon/Discord/Steam. Low to moderate skill, high volume.

### 1.2 Account-takeover playbook
| Step | Technique | What we can observe |
|---|---|---|
| 1 | Credential stuffing with breach combo lists (email or username plus password) through residential proxies or VPN/DC ranges | Bursts of failed logins across many accounts from the same /24 or ASN, low failures per account, success on an account that has never failed before |
| 2 | Password reuse hits on aged accounts with no 2FA | Success from a new country/ASN/UA after long dormancy |
| 3 | Burner-email recovery: the original burner mailbox expired or was re-registered (e.g. a recycled temp-mail domain), so the attacker uses "lost password" | Password-reset request followed by reset, then login from new context, then content |
| 4 | Persistence: change email or password, add their own 2FA, change username | `xf_user_change_log` email/password change, then posting soon after |
| 5 | Monetise: post links (see 1.3) | Behaviour and content signals |
| 6 | Burn and rotate: dozens of accounts, each used briefly ("hit and run") or slowly ("low and slow") | Cross-account clustering by URL hash or fingerprint |

Info-stealer logs (session cookies) let attackers **skip login entirely**. So login-time signals alone are not enough. Session context signals (new IP/UA mid-session) and behaviour signals must stand on their own.

### 1.3 Payloads typical for an adult-game forum
- **Fake download mirrors:** "Mega/Pixeldrain/Gofile mirror", "updated version", "patch/mod/cheat/unlocker/save editor", "Android port". Links go to file hosts or to the attacker's own domain hosting `.exe/.scr/.msi/.zip/.rar/.7z/.apk`. Password-protected archives ("pass: f95") are used to evade AV.
- **Phishing:** fake F95 login, fake Patreon/SubscribeStar/Discord/Steam pages, lookalike domains (`f95zone.to` → `f95z0ne.to`, `f95zone-download.com`, IDN homoglyphs like Cyrillic `о`).
- **Redirect chains:** shorteners (bit.ly, t.ly, cutt.ly, is.gd, tinyurl), open redirects (`google.com/url?q=`), paste sites (pastebin, rentry, telegra.ph) that hold the real link, Discord/Telegram invites.
- **Monetised link lockers/ad-gates** (linkvertise-type and adfly clones). These are borderline: some legit uploaders use them, so make them configurable.

### 1.4 Channels, ranked by risk and visibility
| Channel | Visibility to mods | Risk | Notes |
|---|---|---|---|
| Conversations (DMs) | Low; private | **Highest** | Targeted, trusted-sender effect, mods rarely see them. Mass DM to many recipients is the key signal |
| Replies in hot game threads | High, but floods are fast | High | Hijackers reply "new version here" in popular threads |
| New threads | High | Medium | |
| Edits to old posts (add link) | **Very low** | High | Bypasses new-post review; old posts are indexed and trusted |
| Signature / profile "about" / website field / custom fields | Low | Medium | Shown on every post; durable |
| Profile posts (wall) | Medium | Medium | |
| Media/attachments, resource fields, reports | Varies | Low–Med | Cover them later through the same content-check hook |

### 1.5 Evasion techniques the design must handle
- **URL obfuscation:** `hxxp`, `[.]`, `(dot)`, spaced dots, missing scheme (`mega . nz/...`), BBCode `[URL=]` with harmless anchor text, uppercase, `@` userinfo tricks (`https://f95zone.to@evil.tld`), percent-encoding, trailing junk query params to make each URL unique, IP literals (decimal and hex forms).
- **Unicode:** zero-width chars (U+200B–U+200F, U+2060, U+FEFF), bidi overrides (U+202A–U+202E, U+2066–U+2069), homoglyphs (Cyrillic/Greek), full-width chars, punycode `xn--`.
- **Text variation:** synonym swaps, random suffixes or emoji, reordered sentences, a different greeting per post. Defend with fingerprints of *normalised* text and of the *structure skeleton*.
- **Spreading:** one post per thread across many forums; several hijacked accounts sharing the same URL. Defend with per-user and global URL counters.
- **Low and slow:** 1–3 posts per day. Defend with longer windows (24h/7d) and score half-life measured in days, not minutes.
- **Warm-up:** benign posts first, link added later by edit. Defend with an edit-adds-link signal.
- **Image-only links:** text in images and QR codes. Out of scope inline; flag image-only posts carrying an external URL with a small weight.

### 1.6 Attacks against the add-on
- **Score poisoning:** the attacker makes a victim look bad, e.g. by quoting or DMing them malicious links. A user's score must come only from content *they authored* and from *their own* session events. Never count received DMs or quoted text.
- **Global-counter poisoning:** the attacker posts a legit domain (e.g. `mega.nz`) many times to get it auto-flagged. Global counters therefore never auto-deny a domain. They only raise points for unknown, non-allow-listed domains, and staff must confirm any domain deny.
- **Probing thresholds:** the attacker posts to learn limits. Responses must not reveal score or signal names. Every outcome shows the same generic message ("Your content has been submitted for review").
- **Resource exhaustion:** huge posts, thousands of links, deep Unicode. Cap the number of links and characters processed. See §5.

---

## 2. Signals

Notation: **W** = default weight in points. **Cap** = maximum points that signal can add per event. **Hw** = value in the heightened preset. Every value is admin-configurable and can be toggled off.

### 2a. Account-takeover / session signals
These are evaluated at login and session start. The result is stored as a **session risk** that is added to every content event for the next `session_window` (default 72h).

| Code | Signal | Detection (cheap) | W | Hw |
|---|---|---|---|---|
| ATO_NEW_COUNTRY | Login country never seen for this user (last N=10 login contexts) | GeoIP country (XF has none built in; use optional MaxMind/CF header `CF-IPCountry` if behind Cloudflare) vs. a small per-user ring buffer | 10 | 15 |
| ATO_NEW_ASN | New ASN / new /24 (IPv4) or /48 (IPv6) prefix | Prefix hash vs. ring buffer; ASN only if the GeoIP DB is configured | 6 | 10 |
| ATO_DC_ASN | Hosting/VPN ASN (optional list) | ASN in admin list | 4 | 8 |
| ATO_NEW_UA | New UA family+OS (not full UA string) | Hash of the coarse UA vs. ring buffer | 4 | 6 |
| ATO_DORMANT | `last_activity` before this login older than D days (default 180) | Column already on `xf_user` | 12 (≥180d), 18 (≥365d) | 18 / 25 |
| ATO_FAIL_BURST | ≥3 failed logins for this account in the 24h before success | `xf_login_attempt` (already exists, indexed) | 8 | 12 |
| ATO_IP_STUFFING | Source prefix had failures on ≥5 *distinct* accounts in 1h | Per-prefix counter in cache (deferred update) | 10 | 15 |
| ATO_PW_RESET | Password reset completed in the last 72h | Hook on the reset service / `xf_user_change_log` | 10 | 15 |
| ATO_EMAIL_CHANGE | Email changed in the last 7d (extra +5 if the new domain is on the disposable list) | `xf_user_change_log` | 12 | 18 |
| ATO_TFA_CHANGE | 2FA disabled, or first enabled from a new context, in the last 7d | `xf_user_tfa` change hook | 8 | 12 |
| ATO_SESSION_SHIFT | Same session (cookie) suddenly seen from a new country/prefix (stolen cookie) | Compare against session start context on content submit | 12 | 18 |
| ATO_DISPOSABLE_EMAIL | Account email on a disposable/burner domain | Static list (shipped and updatable) | 3 | 5 |

The **session risk cap** defaults to 40 (heightened: 50). On a "clean" login (known country and prefix and UA, no recent changes) the session risk is 0.

### 2b. Behaviour signals
These are evaluated on content submit using small counters with a time-to-live.

| Code | Signal | Window | Detection | W | Cap | Hw |
|---|---|---|---|---|---|---|
| BEH_LINK_VELOCITY | External-link posts by this user | 1h / 24h | Per-user counter (cache, with DB fallback) | +4 per post over 3/h (Hw: over 2/h) | 20 | +6 |
| BEH_POST_VELOCITY | Posts+DMs over threshold | 10 min | Per-user counter | +3 per item over 5/10m | 15 | over 3/10m |
| BEH_NEW_DOMAIN | Domain never linked by this user before (user's domain history, 90d) | 90d | Hashed (user, domain) lookup | 3 per new domain | 9 | 5 |
| BEH_FIRST_LINKS_EVER | User's first external link in ≥ D days or ever | — | Same table | 8 | — | 12 |
| BEH_SAME_URL_USER | Same normalised URL by this user in ≥N items | 24h, N=3 | Hashed URL counter per user | 8, +4 per extra | 24 | N=2 |
| BEH_SAME_DOMAIN_SPREAD | Same non-allowlisted domain across ≥N distinct threads/conversations | 24h, N=3 | Counter of distinct container IDs (bounded set of ≤16) | 10 | 20 | N=2 |
| BEH_SAME_URL_GLOBAL | Same URL hash posted by ≥K distinct users | 24h, K=3 | Global URL hash counter | 12 | 12 | K=2 |
| BEH_NEAR_DUP_USER | SimHash of normalised text within Hamming ≤3 of one of the user's last 20 fingerprints | 24h | Ring buffer of 20 × 64-bit ints per user | 8, +4 per extra match | 20 | ≤4, 10 |
| BEH_NEAR_DUP_GLOBAL | Exact skeleton hash (see §2e) seen from ≥K distinct users | 24h, K=3 | Global skeleton counter | 12 | 12 | K=2 |
| BEH_FORUM_SPREAD | Posts in ≥N distinct nodes the user never posted in before | 24h, N=4 | Bounded set | 6 | 12 | N=3 |
| BEH_DM_FANOUT | New conversations to ≥N distinct recipients | 1h, N=5 (24h, N=15) | Counter of recipients | 10, +2 per extra | 30 | N=3 / 10 |
| BEH_DM_NO_HISTORY | DM with a link to a recipient the sender never interacted with before (no earlier conversation/reply) | — | One indexed lookup on conversation recipients | 6 | — | 10 |
| BEH_EDIT_ADDS_LINK | Edit adds an external link not present in the previous version | — | Diff the link sets (old message is already loaded by the editor) | 8; ×2 if post is >30d old | 16 | 12 |
| BEH_SIG_LINK_CHANGE | Signature/about/website field gains a new external domain | — | Diff the link sets | 10 | — | 15 |
| BEH_THREAD_HIJACK_REPLY | Reply with a link to a thread whose author ≠ user, in a node configured as "download/game" | — | Node flag | 3 | — | 5 |
| BEH_LINK_ONLY | ≥60% of visible text is URLs / anchor text, or the post is <N words + link | — | Inline | 5 | — | 8 |

### 2c. Content signals
These apply per link. Per-post caps apply.

| Code | Signal | Detection | W | Cap/post | Hw |
|---|---|---|---|---|---|
| CNT_DENY_DOMAIN | Admin deny list (exact host or registered domain) | Hash-set lookup | 100 (→ hard block) | — | 100 |
| CNT_ALLOW_DOMAIN | Admin allow list (f95zone, mega.nz, pixeldrain, gofile, mediafire, workupload, itch.io, patreon, subscribestar, steam, github, …) | Hash-set | **−5** per link, never below 0 for the post total | −10 | −3 |
| CNT_NOT_ALLOWLISTED | Domain not on the allow list | — | 4 | 12 | 6 |
| CNT_SHORTENER | Known shortener / link locker / open redirect pattern | Static list plus admin list | 10 | 20 | 15 |
| CNT_RAW_IP | Host is an IP literal, including decimal/hex/octal forms | Parse | 15 | 15 | 20 |
| CNT_PUNYCODE | `xn--` label, or mixed-script host after IDN decode | Parse | 12 | 12 | 18 |
| CNT_LOOKALIKE | Host skeleton (confusables-mapped, digits→letters, hyphens removed) is within edit distance ≤2 of a protected brand list (f95zone, patreon, discord, steam, mega, …) but is not that brand | Bounded Levenshtein on ≤64-char strings against ≤50 brands | 25 | 25 | 30 |
| CNT_BAD_TLD | Admin list of suspicious TLDs (e.g. .zip, .mov, .top, .xyz, .click, .cfd, .sbs, .rest, .lol, .icu) | Suffix match | 5 | 10 | 8 |
| CNT_EXEC_EXT | Path ends in .exe .scr .msi .bat .cmd .ps1 .vbs .js .jar .lnk .apk .dll .iso .img | Suffix match | 12 | 12 | 18 |
| CNT_ARCHIVE_EXT | .zip .rar .7z on a non-allowlisted host | Suffix match | 6 | 6 | 10 |
| CNT_PASSWORD_HINT | Text matches "password/pass/pw:" near a link, or "disable antivirus/defender" | Fixed keyword list (no regex from admins) | 6 / 12 | 12 | 10 / 18 |
| CNT_OBFUSCATED_URL | `hxxp`, `[.]`, `(dot)`, spaced-dot host pattern, `@` in authority, or invisible chars inside a URL | Normaliser flags | 12 | 12 | 18 |
| CNT_INVISIBLE_CHARS | Zero-width/bidi chars anywhere in the text (count > 2) | Normaliser count | 5 | 5 | 8 |
| CNT_ANCHOR_MISMATCH | Anchor text looks like a domain different from the href's domain | Parse BBCode `[URL=x]y[/URL]` | 10 | 10 | 15 |
| CNT_INVITE | discord.gg / t.me / telegram invite from a non-trusted user | List | 4 | 8 | 8 |
| CNT_PASTE | Paste/redirect hosts (pastebin, rentry, telegra.ph, …) | List | 4 | 8 | 8 |
| CNT_LINK_COUNT | More than N distinct external domains in one item (N=4) | Count | 3 per extra domain | 12 | N=3 |

**Domain normalisation.** Lowercase the host, strip the trailing dot, decode IDNA, map confusables to their skeleton form, and reduce to the registrable domain with a compact, shipped Public Suffix List subset. Store only `sha1(registrable_domain)` truncated to 8 bytes; keep the plaintext domain only for staff-confirmed lists.

**URL normalisation for repeat detection.** Scheme-less, lowercase host, path with trailing slash removed, query reduced to a whitelist of identifying keys (e.g. `id`, `file`, `v`) or dropped. Fragment kept for mega.nz, since there the key lives in the fragment. Strip known tracking params (utm_*, fbclid, ref).

### 2d. Account context (modifiers)
| Code | Factor | Default effect | Heightened |
|---|---|---|---|
| CTX_NEW_ACCOUNT | Account age <7d / <30d / <90d | +15 / +8 / +3 on any item with a link | +20 / +12 / +6 |
| CTX_LOW_MSG | message_count <5 / <20 | +10 / +4 on items with links | +15 / +8 |
| CTX_REACTION | reaction_score ≥ 50 | −3 (max). Ignored when ATO session risk ≥15, because hijacked accounts *have* reputation | −0 |
| CTX_TFA | 2FA enabled and *unchanged* for ≥30d | Session risk ×0.5, −5 flat | ×0.7, −3 |
| CTX_TRUSTED_GROUP | Admin-selected groups (uploaders, translators, devs) | Content/behaviour points ×0.3 (configurable). **Session ATO signals still apply in full** | ×0.5 |
| CTX_STAFF | Moderators/admins and permission "bypass TrustGuard" | Exempt from actions, still logged when "log staff" is on | Same |
| CTX_NODE_WEIGHT | Per-node multiplier (e.g. "Games"/"Mods" ×0.7 for links, "Off-topic" ×1.2) | ×1.0 default | — |
| CTX_DORMANT_REPUTATION | **Old account + no recent activity** is *not* a trust bonus. Age reduces points only if the user was active in at least 3 of the last 6 months | −2 | 0 |

### 2e. Cheap near-duplicate fingerprints
1. **Normalise:** strip BBCode tags but keep `[URL]` as a token `⟨U:domainhash⟩`. Remove zero-width/bidi chars, apply NFKC, map confusables, lowercase, collapse whitespace, digits→`0`, drop emoji and punctuation runs, take the first 2,000 chars.
2. **SimHash-64** over word 3-shingles (shingles hashed with a fast 64-bit hash, e.g. xxh64 or crc32 pairs). Cost is O(n) and the result is one BIGINT. Compare by Hamming distance against the user's ring buffer of 20 values. That is 20 XOR+popcount operations, which is trivial.
3. **Skeleton hash:** a compact structure signature: sequence of block types (`T` text-line by word-count bucket, `U` url, `Q` quote, `I` image, `S` spoiler, `C` code), plus the domain hashes of the links. Example: `T2 U(abc) T1 S(U(def))`. Take sha1 truncated to 8 bytes. Catches template spam with text swapped but layout unchanged. Use an exact-match lookup, so it's O(1) indexed.
4. Global near-dup by SimHash (LSH bands) is **deferred** to a cron job. Inline global matching uses only the exact skeleton hash and the exact URL hash.

---

## 3. Scoring model

### 3.1 Formula
```
item_score   = clamp( Σ_signal min(W_s × count_s, Cap_s) , 0, 150 )
             × node_multiplier × group_multiplier(content/behaviour part only)
             + session_risk            (ATO part, not reduced by trusted-group multiplier)
             + context_modifiers
user_score_t = user_score_(t-1) × 0.5^(Δt / half_life) + item_score × α     (α = 0.5)
decision_score = max(item_score, user_score_t)
```
- The **half-life** defaults to 24h (heightened: 72h), so low-and-slow activity accumulates. It is stored as `(score, updated_at)` and decayed lazily on read, with no cron needed.
- **Allow-list credits** can bring only the *content* subtotal down to 0. They never offset ATO or behaviour points.
- **Hard rules** bypass scoring. A deny-list domain or a confirmed malicious URL hash means the item is rejected or moderated regardless of score.

### 3.2 Action ladder (thresholds apply to `decision_score`)
| Tier | Default ≥ | Heightened ≥ | Action | Implementation hint |
|---|---|---|---|---|
| T0 | 0 | 0 | Log only (only items with ≥1 signal are logged) | Own log table |
| T1 | 25 | 18 | **Moderation queue** for this item (use XF's built-in `moderated` content state / spam checker "moderate" decision) | Content spam checker provider returns `moderated` |
| T2 | 45 | 35 | Moderate **all** of this user's content with external links for 24h. Strip clickable links from DMs (queue DMs that contain links) | Per-user flag with TTL |
| T3 | 65 | 50 | **Rate-limit**: max 1 post/10min, 0 new conversations for 6h. Raise a staff alert (one per user per 6h) | Per-user flag; XF alert / report / webhook |
| T4 | 85 | 70 | **Account containment**: invalidate all sessions and remember-me keys; require a password reset by email and, if configured, 2FA enrolment before posting again; move the user to a "TrustGuard-quarantine" secondary group (permission set: no links, no DMs, moderated posts). Staff alert at high priority | Reversible by one click from the review page |
| Ban | — | — | **Never automatic.** Staff decide from the review page (they can use the spam cleaner) | — |

At T4, if the **account email is a disposable domain** or the email changed in the last 7d, a password reset by email may *help the attacker*, because they may control the mailbox. In that case lock the account (quarantine group plus session kill) and require **staff verification**. Do not send a reset email.

### 3.3 False-positive controls for power users
- **Trusted groups** (uploaders, devs, translators): ×0.3 on content and behaviour points. ATO signals still apply in full. A hijacked uploader account is the *worst case*, because it has the most credibility.
- **Allow-listed file hosts**: repeated mega/pixeldrain/gofile links in one's *own* game thread are normal. Add a rule: a link-repeat in a thread *started by the user* (or in which they're the tagged dev) scores ×0.2.
- **Per-user baseline:** BEH_NEW_DOMAIN and BEH_LINK_VELOCITY compare against the user's own 90-day history. Users who regularly share links therefore get fewer new-domain hits.
- **"Seen-good" auto-learning (optional):** a domain posted by ≥M trusted users over ≥30 days, never actioned, becomes a *suggested* allow-list entry. A human confirms it; there is no automatic allow-listing.
- **Per-node weights:** lower in download/mod forums, higher in places links rarely belong.
- **Staff feedback:** "Approve as good" on a T1–T3 item writes a 7-day user *dampener* (×0.5) and records a false positive against the fired signals for tuning stats.

### 3.4 Explainability
Each logged event stores: `user_id, content_type, content_id, item_score, user_score, tier, action, signals = [{code, points}]` (compact JSON, ≤512 B), and `preset` + `config_version`. The staff review page shows a table of signal codes and points, the matched domain (plaintext only if it is in a staff list; otherwise "unknown domain #hash" plus a link to the content), and the session context (country, "new prefix: yes", "dormant 412d").

### 3.5 Modes and presets
- **Mode:** `off` / `shadow` (compute and log everything, take no action; default for the first 2 weeks) / `enforce` / `enforce-except-T4` (no session kill).
- **Presets:** `standard`, `heightened` (the Hw values above, and lower thresholds), `custom`. Heightened mode can be **time-boxed** ("heightened for 72h", reverting automatically). This suits outbreak waves.
- **Shadow reports:** a daily cron writes aggregates (per signal: fire count, share of moderated items later approved/deleted by staff). These help tuning.

### 3.6 Default weight and threshold summary (quick reference)
| Item | Standard | Heightened |
|---|---|---|
| T1 / T2 / T3 / T4 thresholds | 25 / 45 / 65 / 85 | 18 / 35 / 50 / 70 |
| User score half-life | 24h | 72h |
| Session risk window / cap | 72h / 40 | 7d / 50 |
| Dormancy trigger | 180d (12) / 365d (18) | 90d (18) / 365d (25) |
| New country / new prefix / new UA | 10 / 6 / 4 | 15 / 10 / 6 |
| Pw reset / email change / 2FA change | 10 / 12 / 8 | 15 / 18 / 12 |
| Same URL by user (N, window) | 3 in 24h → 8 (+4) | 2 in 24h → 12 (+6) |
| Same domain across threads | 3 threads/24h → 10 | 2 → 15 |
| Same URL global (K users) | 3 users → 12 | 2 → 18 |
| Near-dup user (Hamming, pts) | ≤3, 8 (+4) | ≤4, 10 (+5) |
| DM fanout | 5 recipients/h → 10 (+2) | 3/h → 15 (+3) |
| Edit adds link (old post) | 8 (×2 if >30d) | 12 (×2) |
| Shortener / raw IP / punycode / lookalike | 10 / 15 / 12 / 25 | 15 / 20 / 18 / 30 |
| Exec ext / archive ext (non-allowlisted) | 12 / 6 | 18 / 10 |
| Not allow-listed domain | 4 (cap 12) | 6 (cap 18) |
| Account age <7d / <30d / <90d | 15 / 8 / 3 | 20 / 12 / 6 |
| Trusted group multiplier | ×0.3 | ×0.5 |
| 2FA (stable ≥30d) | session ×0.5, −5 | session ×0.7, −3 |

**Worked examples, standard preset.**
- (a) Hijack: dormant 400d (18) + new country (10) + new prefix (6) gives session 34. Then a reply with a non-allowlisted `.zip` link: CNT_NOT_ALLOWLISTED 4 + ARCHIVE 6 + BEH_FIRST_LINKS_EVER 8 + PASSWORD_HINT 6 = 24 → **58**, so T2 on the first post. The second identical post in another thread adds SAME_URL/SPREAD/NEAR_DUP and lands in T3/T4.
- (b) Uploader posting mega links in own thread from a known context: 0 session; allow-listed (−5), ×0.3, own-thread ×0.2 → **0**.

---

## 4. Performance budget

### 4.1 Inline (on content submit), target < 3 ms p95 and ≤ 6 indexed queries
1. Bail out immediately (O(1)) if the user is staff/bypass, the mode is off, or the item has no external link *and* no ATO session risk. This skips more than 90% of posts. When session risk is present, link-less posts still update velocity counters, which is one cache increment.
2. The normaliser makes one pass over the text, capped at 20k chars. It extracts links (max 50 parsed; more than that adds CNT_LINK_COUNT at the cap and treats the item as T1), counts invisible chars, and builds the skeleton.
3. Hash-set checks against allow/deny/shortener/TLD/brand lists. These are compiled into one cached PHP array, rebuilt only when config changes. No DB access.
4. Lookups (batched, all hit primary keys):
   - user state row (score, session risk, ring buffers): 1 PK read
   - per-user URL/domain counters: 1 `WHERE user_id=? AND hash IN (...)`
   - global URL/skeleton counters: 1 `WHERE hash IN (...)`
   - DM recipient history (DMs only): 1 query
   - previous version link set (edits only): already loaded by the editor service
5. Writes: 1 upsert of the user state, 1 multi-row upsert of counters, 1 log insert (only if ≥1 signal fired).
6. **No** DNS, HTTP, URL expansion, Safe Browsing or GeoIP network calls inline. GeoIP must be a local mmdb file read once per *login*, not per post.

### 4.2 Deferred (cron / XF job queue)
- Shortener expansion and reputation lookups (optional, off by default; if on, rate-limited and with an outbound allow-list). The verdict is written back as a URL-hash reputation that affects *future* items and can retro-flag the item into the queue.
- Global SimHash LSH clustering (hourly) across the last 24h of fingerprints. It produces "campaign" clusters for the staff page.
- Pruning (hourly), shadow-report aggregation (daily), list updates (disposable domains, PSL subset, shorteners) only via a manual upload or a signed bundle, with no automatic fetching from third parties by default.

### 4.3 Storage schema sketch (all small, no raw content)
| Table | Columns (types) | Keys / indexes | TTL |
|---|---|---|---|
| `xf_tg_user_state` | user_id INT PK, score SMALLINT, score_at INT, session_risk TINYINT, session_risk_until INT, session_ctx_hash BINARY(8), flags TINYINT (T2/T3/quarantine), flags_until INT, fp_ring VARBINARY(160) (20×8B SimHash), ctx_ring VARBINARY(120) (10 × [country 2B, prefix hash 4B, ua hash 4B, ts 2B]), dampener_until INT | PK | Deleted after 90d of inactivity |
| `xf_tg_user_link` | user_id INT, link_hash BINARY(8), kind TINYINT (url/domain), first_seen INT, last_seen INT, hits SMALLINT, containers VARBINARY(64) (≤16 × 4B container hashes) | PK(user_id, kind, link_hash), idx(last_seen) | domains 90d, URLs 7d |
| `xf_tg_global_hash` | hash BINARY(8), kind TINYINT (url/skeleton/simhash-band), first_seen INT, last_seen INT, user_count SMALLINT, user_bloom BINARY(32), reputation TINYINT | PK(kind, hash), idx(last_seen) | 7d (unless reputation set: 90d) |
| `xf_tg_event_log` | event_id BIGINT AI, user_id, content_type VARCHAR(25), content_id INT, ts INT, item_score, user_score, tier, action, signals VARBINARY(512), config_version SMALLINT, reviewed_by INT, review_outcome TINYINT | PK, idx(user_id, ts), idx(ts), idx(tier, review_outcome) | 90d (configurable 30–365) |
| `xf_tg_login_ctx` (optional) | prefix_hash BINARY(8), window_start INT, distinct_fail_users SMALLINT, user_bloom BINARY(32) | PK(prefix_hash, window_start) | 24h |
| `xf_tg_list` | list_type, value (plaintext domain/brand/TLD), added_by, added_at, note | PK(list_type, value) | permanent; compiled to cache |
| `xf_tg_audit` | id, actor_user_id, action (config change, release, quarantine, list edit), target, ts, before/after summary | idx(ts) | 1 year |

- **Hashes:** use a keyed hash (HMAC-SHA256 with an install-specific secret, truncated to 64 bits) so that the tables cannot be reversed by dictionary attacks on domains or IP prefixes. The roughly 2^-32 collision risk at these volumes is acceptable.
- **Distinct-user counting:** use `user_count` with a 256-bit Bloom/bitmap of user-id hashes. This bounds memory and keeps counting approximately exact up to around 30 users, which is all we need.
- **Cache (XF cache adapter, Redis/Memcached if configured):** hot counters for velocity (10m/1h). If there is no cache, fall back to the DB tables with no in-process state. Compiled lists are kept in the registry (`xf_data_registry`) and loaded once per request only when the check runs.
- **Pruning:** an hourly cron runs `DELETE … WHERE last_seen < ? LIMIT 5000` in a loop, bounded to about 2 s per run. Expected sizes for F95-scale traffic (~50k link-bearing items/day): user_link ~2–5M rows × ~60B, about 300 MB at worst. Cut this by storing URL rows only for non-allow-listed links (the recommended default), which brings it to about 50–100 MB.

### 4.4 XenForo integration points (low-risk, no core edits)
- A **content spam checker provider** (XF's `spam_content_providers` code event / `XF\Spam\Checker`). This covers posts, threads, conversations, profile posts, and signatures/about via the services that invoke the spam checker. Note: XF only runs content spam checks for users under the "message count/age" option. The add-on must **add its own provider call for all users**, via a class extension on the relevant creator/editor services, or through its own guarded hook in `_validate()`. That is the core point of this add-on.
- **Edit path:** extend `XF\Service\Post\Editor`, `XF\Service\User\SignatureEdit` / account details save, and `XF\Service\Conversation\Creator` / `Replier` / `Inviter` (fan-out). Use XF 2.3 equivalents; verify the class names against the installed version.
- **Login path:** listen to successful login (`XF\ControllerPlugin\Login::completeLogin` extension, or the `visitor_setup`/session start), password reset completion, email change (`xf_user_change_log`), and TFA changes.
- **Actions:** the moderated content state, a secondary-group add/remove, session invalidation (`xf_session` and `xf_user_remember` purge for that user), XF alerts or reports to staff, and an optional Discord/Slack webhook (deferred job).

---

## 5. Security of the add-on itself

| Area | Requirement |
|---|---|
| Attack surface | No new public routes. Admin/mod pages only, in the ACP and the mod-CP review queue. No unauthenticated endpoints or webhooks *in*. Outbound webhooks are deferred, use HTTPS, and go to an admin-configured URL with SSRF protection (no private/link-local IPs) |
| AuthZ / CSRF | Every admin action needs a dedicated admin permission (`trustguard`), and mod review needs a mod permission (`tgReview`). XF's `_xfToken` CSRF check is applied to all POSTs. State changes never happen through GET |
| Config validation | Numeric fields have min/max bounds (e.g. thresholds 1–500, weights −50…150, windows 1 min–30 d). List entries are validated as hostnames/TLDs (max 253 chars, max 5,000 entries per list). **No admin-supplied regex.** Keyword lists use plain substring/token match. If a pattern feature is ever added, use simple globs compiled to anchored, non-backtracking matches with length caps, or PCRE with `pcre.backtrack_limit` lowered and a fail-safe |
| Input-driven DoS | Caps: 20k chars normalised, 50 links parsed, 253-char hosts, 2k-char URLs. Levenshtein only on hosts ≤64 chars against ≤50 brands, with early exit. Unicode normalisation is bounded; skip `intl` failures safely |
| Output safety | All log/review rendering goes through XF templates with escaping. Hosts and URLs are displayed defanged (`hxxps://evil[.]tld`) and never as clickable links on staff pages, so staff are not infected |
| Privacy / GDPR | IPs are never stored by the add-on. Use only keyed-hashed prefixes and a country code. UA is stored only as a coarse family hash. There is no raw content (XF already stores the content). Retention is configurable (default 90d log, 7–90d counters). Rows are purged on user deletion (`user_delete_clean` / user-delete hook). Document this in the privacy policy as "security processing / legitimate interest" |
| Never auto-ban | Max automatic action is the reversible quarantine plus session reset. All automatic actions are reversible from the review page ("release & dampen") |
| Audit log | Every config change, list edit, preset switch, automatic T3/T4 action and staff override is written to `xf_tg_audit` (actor, time, before/after) |
| Fail-open vs fail-closed | **Fail-open** for the checker itself: an exception or a DB/cache outage logs an error and lets the content through, so forum posting never breaks. **Fail-closed** only for (a) explicit deny-list hits, which are evaluated from the cached list even if other parts fail, and (b) users already flagged T2+/quarantined, whose flag is read from the user state row (or from the secondary group, which XF enforces even if the add-on is disabled). In heightened mode, an option sends link-bearing posts from users with active session risk to the queue if scoring throws |
| Score poisoning | Only *authored* content and *own* session events count. Quoted text (`[QUOTE]` blocks) is excluded from link and fingerprint analysis. Received DMs never score the recipient. Global counters only add points, never auto-deny, and are distinct-user-weighted. An attacker can't push a victim's score by replying to or mentioning them. Staff "approve" creates a dampener that cannot be forged by users |
| Oracle resistance | Users always see a generic moderation message. No score, signal or threshold appears in user-facing text or HTTP responses. Timing is roughly constant (no network calls inline) |
| Secrets | HMAC secret is generated at install and stored in `xf_option` (not exported with option exports). Rotating it resets the counters |
| Upgrades/uninstall | The uninstall drops all `xf_tg_*` tables, the quarantine group membership is reported (not silently removed), and class extensions are removed cleanly |

---

## 6. QA test cases

### 6.1 Must catch (standard preset unless noted)
| # | Scenario | Setup | Expected signals | Expected outcome |
|---|---|---|---|---|
| C1 | Dormant hijack, first post | Account 3y old, last active 400d ago, 300 msgs, no 2FA; login from new country/prefix/UA; reply with `https://unknown-host.top/f95_patch.zip` + "pass: 1234" | ATO_DORMANT, NEW_COUNTRY, NEW_ASN/prefix, NEW_UA, CNT_NOT_ALLOWLISTED, BAD_TLD, ARCHIVE_EXT, PASSWORD_HINT, FIRST_LINKS | ≥T2: post moderated, user links moderated 24h |
| C2 | Same URL across 4 threads in 30 min | After C1 is approved by mistake | SAME_URL_USER, SAME_DOMAIN_SPREAD, NEAR_DUP_USER, FORUM_SPREAD | T3 by the 3rd post; staff alert |
| C3 | Mass DM | Aged account sends 8 new conversations in 20 min to strangers, each with a shortener link | DM_FANOUT, DM_NO_HISTORY, SHORTENER | ≥T3: DMs queued, conversation start blocked 6h |
| C4 | Campaign across accounts | 3 different aged accounts post the identical URL hash and skeleton within 2h | SAME_URL_GLOBAL, NEAR_DUP_GLOBAL | The 3rd account reaches ≥T1 with no other signals; with ATO signals, ≥T2 |
| C5 | Edit adds link to old post | Edit a 2-year-old post to add `mega-download.xyz` link | EDIT_ADDS_LINK (×2), NOT_ALLOWLISTED, BAD_TLD | ≥T1: edit moderated |
| C6 | Signature swap | Signature changed to `bit.ly/xxxx` after password reset | SIG_LINK_CHANGE, SHORTENER, ATO_PW_RESET | ≥T2 |
| C7 | Zero-width + `[.]` obfuscation | `hxxps://evil[.]to/dl` with U+200B inside the host | OBFUSCATED_URL, INVISIBLE_CHARS; the host is still normalised to `evil.to` | ≥T1 |
| C8 | Homoglyph lookalike | `https://f95zоne.to/login` (Cyrillic о) and `f95z0ne-login.com` | PUNYCODE/mixed-script, LOOKALIKE | ≥T2 (lookalike 25 + not-allow 4 + …) |
| C9 | Raw / encoded IP | `http://3232235777/x.exe`, `http://0x7f000001/` | RAW_IP, EXEC_EXT | ≥T1 for any user without trusted group; ≥T2 with any ATO signal |
| C10 | Anchor mismatch | `[URL=https://evil.tld]https://mega.nz/file/abc[/URL]` | ANCHOR_MISMATCH (and evil.tld not allow-listed; mega allow credit **not** applied to the href) | ≥T1 |
| C11 | Text-varied template | 5 posts with the same layout (greeting, line, link, "enjoy") but synonyms swapped | Skeleton hash equal → NEAR_DUP; SimHash within ≤3 | ≥T2 by the 3rd |
| C12 | Low and slow | 1 post per 6h with the same domain across different threads over 2 days | SAME_DOMAIN_SPREAD via 24h window; user score accumulates with 24h half-life | ≥T1 by the 3rd post; heightened ≥T2 |
| C13 | Stolen session cookie | Session created in DE, post arrives from same session cookie in VN | ATO_SESSION_SHIFT | Session risk applied; link post ≥T1 |
| C14 | Credential-stuffing source | 1 prefix fails on 20 accounts in 1h, then succeeds on one | ATO_IP_STUFFING (+FAIL_BURST if applicable) | Session risk ≥10; next link post ≥T1 |
| C15 | Email changed to burner then posts | Email → `@temp-mail` domain, 1h later posts links | ATO_EMAIL_CHANGE(+disposable) | At T4: lock + staff verification, **no reset email** |
| C16 | Deny-list hit | Any user (non-staff) posts a domain on the deny list | CNT_DENY_DOMAIN | Rejected/moderated regardless of score or group |
| C17 | Huge post DoS | 200 KB post with 5,000 links and deep Unicode | Caps hit; CNT_LINK_COUNT capped | Checker finishes < 20 ms, item → T1; no PHP timeout |
| C18 | Heightened preset | Repeat C12 and C4 with heightened on | Lower N/K | Reaches higher tier earlier than in standard |

### 6.2 Must NOT catch (false-positive guards)
| # | Scenario | Expected outcome |
|---|---|---|
| F1 | Game developer (trusted group) posts a new version with 5 mirror links (mega, pixeldrain, gofile, mediafire, workupload) in their own thread from their usual country/UA | Score ~0, no action |
| F2 | Uploader (trusted) posts the same mega folder link in 6 of their own game threads in an hour | ≤ log only (own-thread ×0.2, allow-list, trusted ×0.3) |
| F3 | Regular active user (2 years, posts weekly) posts one itch.io or Steam link | No action |
| F4 | User travels: login from new country, but has had 2FA for a year, posts a normal reply without links | No action (session risk halved; no link → bail out) |
| F5 | User quotes a spam post to report or warn others ("don't click this: [QUOTE]…evil link…[/QUOTE]") | Quoted content ignored; no points for quoter |
| F6 | Victim receives 10 spam DMs | Recipient's score unchanged |
| F7 | Popular legit link (patch on github.com) posted by 40 different users in a day | Allow-listed: SAME_URL_GLOBAL is not applied to allow-listed hosts. No action |
| F8 | Long-dormant user returns from a known context (same country/prefix/UA) and posts text-only "I'm back" | Dormancy points only (≤18) without links → no action (link-less posts don't trigger tiers unless session risk + velocity combine) |
| F9 | Moderator posts deny-listed domain in a staff warning thread | Staff exempt; logged if "log staff" on |
| F10 | User with dynamic IP (mobile CGNAT) changes /24 daily | Prefix churn alone ≤6 pts; no action without content signals |
| F11 | Non-English text with legitimate Cyrillic/CJK in the body (not the host) | No homoglyph/punycode points (only applied to hosts) |
| F12 | User posts "password: f95zone" for a legit dev's own archive on an allow-listed host while in trusted group | ≤ log only |
| F13 | Translator posts same translation patch link in 3 threads (different games' translation threads) from a known context | Trusted group: ≤T0/T1 at most. If T1, staff approve → dampener prevents a repeat |
| F14 | Add-on DB/cache outage | Posting continues (fail-open); error logged; deny list still applied from cached list |
| F15 | Shadow mode active | All C-cases log the right tiers but **no** content is moderated and no user is restricted |

### 6.3 Non-functional tests
- p95 checker time < 3 ms on a typical post with 1–3 links, and < 20 ms for the C17 worst case. Measure with XF debug-mode query counts: ≤6 queries added per link-bearing submit and 0–1 per link-less submit.
- Table sizes are stable after 7 days of replayed production volume, and pruning keeps rows at or below the expected bounds.
- Config fuzzing: out-of-range numbers are rejected, oversized lists are rejected, and non-hostname entries are rejected.
- Permission tests: a non-admin cannot reach any ACP route; CSRF-less POSTs are rejected; mods without `tgReview` can't see logs.
- GDPR: deleting a user purges `xf_tg_*` rows; no plaintext IPs are found anywhere in `xf_tg_*` (grep test).

---

## 7. Rollout recommendation
1. Install in **shadow** mode with the standard preset for 7–14 days, and seed the allow list from F95's top 200 linked domains (a one-off staff export).
2. Review the shadow report, then adjust weights and the trusted groups.
3. Enable **enforce-except-T4**, and turn on **heightened (72h time-box)** during active waves.
4. Enable T4 containment once the false-positive rate at T3 is under 2%.
5. Alongside the add-on: prompt or force 2FA for staff and trusted uploaders, show a 2FA nag for dormant accounts on return, and consider "reset on dormant + new context" (an email-verified login challenge) as a native XF option or a follow-up feature.
