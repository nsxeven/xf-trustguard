<?php
/**
 * Entry point for the service extensions in XF/Service/.
 *
 * check() runs before the content is saved and returns a Core\Verdict (or
 * null when there is nothing to do). commit() runs after the save and writes
 * history, the log row and any enforced actions.
 *
 * Both are fail-open: any exception is logged to XenForo's server error log
 * and posting carries on. The one exception is the deny list, which is still
 * applied from the cached options if the full check fails in enforce mode.
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\DomainLists;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\HostInspector;
use NSX\TrustGuard\Core\LinkExtractor;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Data\AccountHistory;
use NSX\TrustGuard\Data\CounterStore;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\Secret;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\UserStateStore;

class Checker
{
    /** @var Settings|null */
    private $settings;

    /**
     * Score an item about to be saved by the current visitor.
     *
     * @return Verdict|null
     */
    public function check(Draft $draft)
    {
        try {
            $this->settings = SettingsLoader::load();
            if ($this->settings->mode() === Settings::MODE_OFF) {
                return null;
            }
            $user = \XF::visitor();
            if (!$user->user_id) {
                return null;
            }

            $history = new AccountHistory();
            if ($history->isExempt($user, $this->settings) && !$this->settings->int('logStaff')) {
                return null;
            }

            $hasher = new Hasher(function () {
                return Secret::get();
            });
            $engine = new Engine($this->settings, $hasher, $this->ownDomains());
            $prepared = $engine->prepare($draft);
            if (!$prepared) {
                return null;
            }

            $counters = new CounterStore();
            return $engine->run(
                $prepared,
                $history->describe($user, $this->settings, \XF::$time),
                (new UserStateStore())->get($user->user_id),
                function (array $keys) use ($counters) {
                    return $counters->fetch($keys);
                },
                \XF::$time
            );
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard check skipped: ');
            return $this->denyListFallback($draft);
        }
    }

    /**
     * Write history, log and actions once the content has been saved.
     */
    public function commit(?Verdict $verdict, $contentType = '', $contentId = 0)
    {
        if (!$verdict || !$verdict->pending || !$this->settings) {
            return;
        }
        try {
            $userId = (int) \XF::visitor()->user_id;
            (new CounterStore())->save($verdict->pending['counters']);
            (new UserStateStore())->save($userId, $verdict->pending['state']);

            if (!$verdict->result->hits) {
                return;
            }
            $preset = $this->settings->isHeightened() ? Settings::PRESET_HEIGHTENED : Settings::PRESET_NORMAL;
            $eventId = (new EventLog())->insert($verdict, $userId, $contentType, $contentId, $preset);

            if ($verdict->enforced) {
                (new ActionRunner($this->settings))->run($verdict, \XF::visitor(), $eventId);
            }
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard commit failed: ');
        }
    }

    /**
     * Registrable domains of the board itself, never treated as external.
     *
     * @return string[]
     */
    private function ownDomains()
    {
        $host = parse_url((string) \XF::options()->boardUrl, PHP_URL_HOST);
        return $host ? [HostInspector::registrableDomain(HostInspector::clean($host))] : [];
    }

    /**
     * Deny-list check that needs no database, used when the full check failed.
     */
    private function denyListFallback(Draft $draft)
    {
        try {
            if (!$this->settings || $this->settings->mode() !== Settings::MODE_ENFORCE || \XF::visitor()->is_staff) {
                return null;
            }
            $lists = new DomainLists($this->settings);
            foreach ((new LinkExtractor($this->ownDomains()))->extract($draft->message)->links as $link) {
                if ($lists->isDenied($link)) {
                    $verdict = new Verdict();
                    $verdict->tier = 1;
                    $verdict->actions = [ActionLadder::MODERATE];
                    $verdict->enforced = true;
                    return $verdict;
                }
            }
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard deny-list fallback failed: ');
        }
        return null;
    }
}
