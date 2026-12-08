<?php
/**
 * Merges one item's changes into a user's stored state.
 *
 * Engine describes what an item changes as a "delta" (score added, new
 * fingerprint, hold end time ...) instead of a finished state row.
 * Data\UserStateStore applies the delta to the row it has just locked, so
 * two posts saved at the same moment both count: neither can overwrite the
 * other's score, hold, fingerprint or country.
 *
 * Pure logic; also used by the test harness.
 */

namespace NSX\TrustGuard\Core;

class StateMerge
{
    /**
     * @param array $current Stored state (Engine::STATE_DEFAULTS shape).
     * @param array $delta   From Engine: now, item_score, score_share,
     *                       half_life_hours, fingerprint, country, link_item,
     *                       hold_until, rate_limit_until.
     * @return array New state.
     */
    public static function apply(array $current, array $delta)
    {
        $state = array_merge(Engine::STATE_DEFAULTS, $current);
        $now = (int) $delta['now'];

        $decayed = UserScore::decay((float) $state['score'], $now - (int) $state['score_date'], (float) $delta['half_life_hours']);
        $state['score'] = round(min(Scorer::MAX_ITEM_SCORE, $decayed + $delta['item_score'] * $delta['score_share']), 1);
        $state['score_date'] = max($now, (int) $state['score_date']);
        $state['last_seen'] = max($now, (int) $state['last_seen']);

        if ($delta['fingerprint'] !== '') {
            $state['fingerprints'] = StateRing::addFingerprint($state['fingerprints'], $now, $delta['fingerprint']);
        }
        if ($delta['country'] !== '') {
            $state['countries'] = StateRing::addMember($state['countries'], $delta['country']);
        }
        if ($delta['link_item']) {
            $state['link_items'] = min(65535, (int) $state['link_items'] + 1);
            $state['last_link_at'] = max($now, (int) $state['last_link_at']);
        }
        $state['hold_links_until'] = max((int) $state['hold_links_until'], (int) $delta['hold_until']);
        $state['rate_limit_until'] = max((int) $state['rate_limit_until'], (int) $delta['rate_limit_until']);

        return $state;
    }
}
