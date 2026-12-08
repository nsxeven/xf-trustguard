<?php
/**
 * Adds up the signals for one item.
 *
 * Called by Core\Engine after the context is built. Formula:
 *
 *   content   = max(0, sum of content hits)       allow credit stops at zero
 *   behaviour = sum of behaviour hits             x own-thread multiplier on replies in own threads
 *               (points that come only from other accounts' history are
 *               capped at "crossAccountCap" unless account hits fired)
 *   item      = (content + behaviour) x forum multiplier x trusted multiplier
 *             + account hits                      never reduced for trusted groups
 *   item      = item x dampener (after a staff clear), clamped to 0..150
 *
 * Each hit is first multiplied by its check's strength (Off skips the
 * signal, Low 0.5, Medium 1, High 1.5; see Settings::strength()).
 *
 * A signal that throws is skipped and reported in ScoreResult::$errors (the
 * checker logs them), so one broken signal never blocks posting.
 */

namespace NSX\TrustGuard\Core;

class Scorer
{
    const MAX_ITEM_SCORE = 150;

    /** @var SignalInterface[] */
    private $signals;

    /**
     * @param SignalInterface[] $signals Usually Signal\Registry::all().
     */
    public function __construct(array $signals)
    {
        $this->signals = $signals;
    }

    public function score(Context $context)
    {
        $result = new ScoreResult();
        $sums = [
            SignalInterface::GROUP_CONTENT => 0.0,
            SignalInterface::GROUP_BEHAVIOUR => 0.0,
            SignalInterface::GROUP_ACCOUNT => 0.0,
        ];
        $crossAccount = 0.0;

        foreach ($this->signals as $signal) {
            $strength = $context->settings->strength($signal->group(), $signal->id());
            if ($strength <= 0) {
                continue;
            }
            try {
                $hit = $signal->evaluate($context);
            } catch (\Throwable $e) {
                $result->errors[$signal->id()] = $e->getMessage();
                continue;
            }
            if (!$hit) {
                continue;
            }
            if ($strength != 1.0) {
                $hit->points = round($hit->points * $strength, 1);
                $hit->crossAccountPoints = round($hit->crossAccountPoints * $strength, 1);
            }
            $result->hits[$signal->id()] = $hit;
            $sums[$signal->group()] += $hit->points;
            $crossAccount += $hit->crossAccountPoints;
            $result->forcesReview = $result->forcesReview || $hit->forcesReview;
        }

        $result->accountPoints = $sums[SignalInterface::GROUP_ACCOUNT];
        $cap = $context->settings->float('crossAccountCap');
        if ($result->accountPoints <= 0 && $crossAccount > $cap) {
            $sums[SignalInterface::GROUP_BEHAVIOUR] -= $crossAccount - $cap;
            $result->crossAccountCapped = true;
        }

        $result->contentPoints = max(0.0, $sums[SignalInterface::GROUP_CONTENT]);
        $result->behaviourPoints = $sums[SignalInterface::GROUP_BEHAVIOUR];
        $result->itemScore = $this->combine($context, $result);

        return $result;
    }

    private function combine(Context $context, ScoreResult $result)
    {
        $settings = $context->settings;

        $behaviour = $result->behaviourPoints;
        if ($context->isOwnThread) {
            $behaviour *= $settings->float('ownThreadMultiplier');
        }

        $linkPart = ($result->contentPoints + $behaviour) * $settings->nodeMultiplier($context->nodeId);
        if ($context->isTrusted) {
            $linkPart *= $settings->trustedMultiplier();
        }

        $score = $linkPart + $result->accountPoints;
        if ($context->isDampened) {
            $score *= $settings->float('dampenerMultiplier');
        }

        return round(max(0.0, min(self::MAX_ITEM_SCORE, $score)), 1);
    }
}
