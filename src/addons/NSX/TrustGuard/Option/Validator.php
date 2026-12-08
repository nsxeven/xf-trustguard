<?php
/**
 * Validation callbacks for TrustGuard options (set in _data/options.xml).
 *
 * XenForo calls these when an option is saved. The checks themselves are in
 * Core\OptionRules; this class only adapts them to XenForo's callback shape.
 */

namespace NSX\TrustGuard\Option;

use NSX\TrustGuard\Core\OptionRules;
use XF\Entity\Option;

class Validator
{
    public static function domainList(&$value, Option $option)
    {
        return self::report(OptionRules::domainList($value), $option);
    }

    public static function wordList(&$value, Option $option)
    {
        return self::report(OptionRules::wordList($value), $option);
    }

    public static function nodeMultipliers(&$value, Option $option)
    {
        return self::report(OptionRules::nodeMultipliers($value), $option);
    }

    /**
     * Tier thresholds, checked against the other tiers submitted in the same
     * form (or their saved values) so tier 1 < 2 < 3 < 4.
     */
    public static function tier(&$value, Option $option)
    {
        $prefix = strpos($option->option_id, 'nsxTgHeightenedTier') === 0 ? 'nsxTgHeightenedTier' : 'nsxTgTier';
        $tiers = [];
        for ($i = 1; $i <= 4; $i++) {
            $tiers[$i] = (int) self::submittedOrSaved($prefix . $i);
        }
        $tiers[(int) substr($option->option_id, -1)] = (int) $value;
        return self::report(OptionRules::tierOrder($tiers), $option);
    }

    public static function containment(&$value, Option $option)
    {
        $groupId = (int) self::submittedOrSaved('nsxTgQuarantineGroupId');
        return self::report(OptionRules::containment($value, $groupId), $option);
    }

    /**
     * Report tier: needs the reporter account when reports are on.
     */
    public static function reportTier(&$value, Option $option)
    {
        $error = OptionRules::fromTier($value)
            ?: OptionRules::reporter($value, self::submittedOrSaved('nsxTgReporterUsername'));
        return self::report($error, $option);
    }

    /**
     * Reporter account: must be an existing member.
     */
    public static function reporter(&$value, Option $option)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return true;
        }
        $user = \XF::em()->findOne('XF:User', ['username' => $value]);
        return self::report($user ? null : sprintf('No member is called "%s".', $value), $option);
    }

    public static function fromTier(&$value, Option $option)
    {
        return self::report(OptionRules::fromTier($value), $option);
    }

    /**
     * A value from the form being saved, or the saved option value.
     */
    private static function submittedOrSaved($optionId)
    {
        $submitted = \XF::app()->request()->filter('options', 'array');
        if (isset($submitted[$optionId]) && !is_array($submitted[$optionId])) {
            return $submitted[$optionId];
        }
        return \XF::options()->{$optionId};
    }

    private static function report($error, Option $option)
    {
        if ($error === null) {
            return true;
        }
        $option->error($error, $option->option_id);
        return false;
    }
}
