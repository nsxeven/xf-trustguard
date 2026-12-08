<?php
/**
 * Text of the report TrustGuard files into XenForo's report queue.
 *
 * Plain words for moderators: the 0-100 score and level, the strongest reasons,
 * and what else TrustGuard did. Pure logic; called by Service\ReportFiler
 * and the tests. Reports are only visible to staff.
 */

namespace NSX\TrustGuard\Core;

class ReportMessage
{
    const MAX_REASONS = 5;

    /**
     * @param Verdict  $verdict
     * @param string[] $labels    Signal id => label (Signal\Registry::labels()).
     * @param string[] $otherDone Plain names of other actions applied, e.g. "sent to approval queue".
     * @param string   $reviewUrl Link to the TrustGuard review page.
     */
    public static function build(Verdict $verdict, array $labels, array $otherDone, $reviewUrl)
    {
        $lines = [];
        $lines[] = $verdict->highConfidence
            ? 'TrustGuard automatic flag: HIGH CONFIDENCE'
            : 'TrustGuard automatic flag';
        $lines[] = sprintf(
            'Score %d of 100 (%s). This post %d, member over recent posts %d.',
            Scale::of(max($verdict->itemScore, $verdict->userScore)),
            Scale::name($verdict->tier),
            Scale::of($verdict->itemScore),
            Scale::of($verdict->userScore)
        );
        $lines[] = '';
        $lines[] = 'Why:';
        foreach (self::reasons($verdict, $labels) as $reason) {
            $lines[] = '- ' . $reason;
        }
        $lines[] = '';
        $lines[] = $otherDone
            ? 'TrustGuard also: ' . implode(', ', $otherDone) . '.'
            : 'TrustGuard took no other action. Please review as you would a member report.';
        if ($reviewUrl !== '') {
            $lines[] = 'Details: ' . $reviewUrl;
        }
        return implode("\n", $lines);
    }

    /**
     * The strongest positive hits as "Label: reason (+points)".
     *
     * @return string[]
     */
    public static function reasons(Verdict $verdict, array $labels)
    {
        $hits = [];
        if ($verdict->result) {
            foreach ($verdict->result->hits as $id => $hit) {
                if ($hit->points > 0) {
                    $hits[$id] = $hit;
                }
            }
            if ($verdict->result->denied) {
                $hits['deny_list_domain'] = isset($hits['deny_list_domain'])
                    ? $hits['deny_list_domain']
                    : new Hit(0, 'Link to a domain on the deny list');
            }
        }
        uasort($hits, function (Hit $a, Hit $b) {
            return $b->points <=> $a->points;
        });

        $out = [];
        foreach (array_slice($hits, 0, self::MAX_REASONS, true) as $id => $hit) {
            $label = isset($labels[$id]) ? $labels[$id] : ucfirst(str_replace('_', ' ', $id));
            $text = $hit->reason !== '' && $hit->reason !== $label ? $label . ': ' . $hit->reason : $label;
            $out[] = $hit->points > 0 ? sprintf('%s (+%s)', $text, self::number($hit->points)) : $text;
        }
        return $out ?: ['No single strong reason; the member\'s running score reached the tier.'];
    }

    private static function number($value)
    {
        $rounded = round((float) $value, 1);
        return $rounded == (int) $rounded ? (string) (int) $rounded : (string) $rounded;
    }
}
