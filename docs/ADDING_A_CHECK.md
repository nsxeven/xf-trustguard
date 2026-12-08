# Adding a check

A check (a "signal") is one PHP class. Adding one takes three steps: write the class, add one line to the registry, add its settings. Removing one is the reverse.

The example below adds "link reply in a watched forum": a few points when a member replies with an unlisted link in someone else's thread, in forums staff name (download or release forums, say). It is close to `BEH_THREAD_HIJACK_REPLY` in [ROADMAP.md](../ROADMAP.md). It was built and run against the test suite when this guide was written (102 tests then; the suite has grown since): all existing tests still passed, and a reply with one unlisted link in a watched forum got the extra 6 points.

## How a signal fits in

```mermaid
flowchart LR
    R[Signal\Registry::all] --> S[Core\Scorer]
    C[Core\Context<br/>everything about the item,<br/>the account and its history] --> X[YourSignal::evaluate]
    S --> X
    X -- Hit or null --> S
    S --> L[Core\ActionLadder]
```

Every signal implements `Core\SignalInterface`:

| Method | Returns |
|---|---|
| `id()` | A short stable code stored in the log, for example `watched_forum_reply` |
| `label()` | The plain label shown on the review page |
| `group()` | `self::GROUP_CONTENT` (link), `self::GROUP_BEHAVIOUR` or `self::GROUP_ACCOUNT` |
| `evaluate(Context $context)` | A `Core\Hit` when it fires, `null` when it doesn't |

The group decides the multipliers. Link (`GROUP_CONTENT`) and behaviour points are reduced for trusted groups, by forum multipliers, and (behaviour only) on replies in the member's own thread. Account points are never reduced. Link points can be cancelled by allow-list credit.

`new Hit($points, $reason)` takes the points and a short reason for staff. The reason is shown on the review page only, never to the member. Keep it to numbers and plain words, no URLs: the log must not hold message content. Two optional arguments exist: `$forcesReview` (true raises the item to Report) and `$crossAccountPoints` (the part of the points that comes only from other accounts, which the scorer caps).

`Context` holds what a signal may read: account facts (`registerDate`, `messageCount`, `previousActivity`, `isNewNetwork`, ...), the item (`contentType`, `isEdit`, `isOwnThread`, `nodeId`, `links`, `extract`), history counts (`urlRepeats`, `spreadThreads`, `knownDomains`, ...) and the settings (`$context->settings`). Helpers: `unlistedLinks()`, `hasRiskyReach()`, `accountAgeDays()`. Signals only read from it.

## Step 1: write the class

Create `src/addons/NSX/TrustGuard/Signal/WatchedForumReply.php`:

```php
<?php
/**
 * Signal: a link reply in someone else's thread, in a forum staff watch.
 *
 * Download and release forums are where a hijacked account gets the most
 * clicks, so a reply there with an unlisted link scores a few points.
 * Replies in the member's own threads, new threads and edits are ignored.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class WatchedForumReply implements SignalInterface
{
    public function id()
    {
        return 'watched_forum_reply';
    }

    public function label()
    {
        return 'Link reply in a watched forum';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        if ($context->contentType !== 'post' || $context->isEdit || $context->isOwnThread) {
            return null;
        }
        $s = $context->settings;
        if (!in_array($context->nodeId, $s->idList('watchedForumIds'), true) || !$context->unlistedLinks()) {
            return null;
        }
        $points = $s->float('watchedForumReplyPoints');
        return $points > 0 ? new Hit($points, sprintf('Link reply in watched forum %d', $context->nodeId)) : null;
    }
}
```

Code style, as in the rest of the add-on: a file header that says what the signal catches and why, PHP 7.2 syntax (no typed properties, no arrow functions, no `match`), and return `null` early when the signal does not apply. `python tools/check_php72.py` checks the syntax.

## Step 2: add it to the registry

In `src/addons/NSX/TrustGuard/Signal/Registry.php`, add one line in the right section of `all()`:

```php
            // Posting behaviour
            new RepeatedUrl(),
            new DomainSpread(),
            new NearDuplicate(),
            new StructureRepeat(),
            new NewDomain(),
            new EditAddsLink(),
            new DmFanout(),
            new WatchedForumReply(),
```

## Step 3: add its settings

Settings have one source of truth, `Core\Settings::DEFAULTS`. Add the defaults there:

```php
        // Signal: link reply in a watched forum
        'watchedForumReplyPoints' => 6,
        'watchedForumIds' => '',
```

Then give them labels in `tools/options_spec.py`. The points go in the group where admins will look for them (here *Repeat & duplicate checks*), the forum list in *Advanced*:

```python
         ("watchedForumReplyPoints", "Link reply in a watched forum (points)",
          "A reply with an unlisted link in someone else's thread, in a forum listed under Advanced.", points()),
```

```python
         ("watchedForumIds", "Watched forum IDs",
          "Forum (node) IDs, separated by commas.", TEXT),
```

Rebuild the XenForo data files and run the tests:

```
python tools/build_data.py
php tests/run.php
```

`build_data.py` writes the options and phrases into `_data/` (the explanation gets "Default: ..." added for you). A test checks that `options.xml` matches `Settings::DEFAULTS`, so it fails if you skip this step. In XenForo the option ID is `nsxTg` plus the key with its first letter in capitals, here `nsxTgWatchedForumReplyPoints`. On an installed board, upgrade or re-import the add-on's data to see the new options.

The check also appears in the Link, Repeat or Account checks list (by its `group()`), with Off, Low, Medium and High, without any extra work: `Registry::checks()` builds those lists. Its points options belong under Advanced.

## Test it

Add a test next to the others in `tests/`. The `tests/Support/Forum.php` harness runs the real engine with in-memory history:

```php
$forum = new Forum(['watchedForumIds' => '2']);
$userId = $forum->veteranWithLinks(30);
$verdict = $forum->reply($userId, 'Found the guide here, worth reading: https://someblog.net/guide', null, 2);
$this->assertArrayHasKey('watched_forum_reply', $verdict->result->hits);
```

With the defaults that reply scores 13: unlisted domain 4, new domain 3, watched forum reply 6.

## When the data is not in Context yet

If a signal needs something `Context` does not carry, add a public field to `Core\Context` and fill it:

- from the item or TrustGuard's own history: `Core\Engine::buildContext()` or `Core\HistoryPlanner` (pure PHP, testable);
- from XenForo records: `Data\AccountHistory` reads them, `Core\AccountFacts` turns them into facts.

Keep work done while a member posts small: indexed lookups only, no network calls. Anything slow belongs in a cron job or a deferred job. [ROADMAP.md](../ROADMAP.md) says where each planned signal would get its data.

## Removing a check

Delete its line from `Registry::all()`. You can also delete the class and its settings, then run `python tools/build_data.py`. To switch a check off without touching code, set it to Off in its checks list.

## Before you open a pull request

- `php tests/run.php` passes (or `npm test` in `tools/phpwasm/`).
- `python tools/check_php72.py` reports no problems.
- `_data/` was rebuilt with `tools/build_data.py`, not edited by hand.
- The signal has a test for when it fires and one for when it must not.
- [CONTRIBUTING.md](../CONTRIBUTING.md) has the rest.
