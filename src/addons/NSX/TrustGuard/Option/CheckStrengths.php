<?php
/**
 * Renders the Link, Repeat and Account check options: one row per check
 * with Off, Low, Medium or High.
 *
 * Set as the edit format callback of nsxTgLinkChecks, nsxTgRepeatChecks and
 * nsxTgAccountChecks in _data/options.xml. The stored value is an array of
 * check ID => strength; Core\Settings::strength() turns it into a points
 * multiplier and Option\Validator::checkStrengths() cleans it on save.
 */

namespace NSX\TrustGuard\Option;

use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\SignalInterface;
use NSX\TrustGuard\Signal\Registry;
use XF\Entity\Option;
use XF\Option\AbstractOption;

class CheckStrengths extends AbstractOption
{
    /** Option ID => signal group it lists. */
    const GROUPS = [
        'nsxTgLinkChecks' => SignalInterface::GROUP_CONTENT,
        'nsxTgRepeatChecks' => SignalInterface::GROUP_BEHAVIOUR,
        'nsxTgAccountChecks' => SignalInterface::GROUP_ACCOUNT,
    ];

    public static function renderOption(Option $option, array $htmlParams)
    {
        $saved = is_array($option->option_value) ? $option->option_value : [];
        $checks = [];
        foreach (self::labels($option->option_id) as $id => $label) {
            $checks[] = ['id' => $id, 'label' => $label, 'value' => isset($saved[$id]) ? $saved[$id] : 'medium'];
        }
        return self::getTemplate('admin:nsx_tg_option_checks', $option, $htmlParams, [
            'checks' => $checks,
            'strengths' => array_keys(Settings::STRENGTHS),
        ]);
    }

    /**
     * Check IDs listed by an option.
     *
     * @return string[]
     */
    public static function checkIds($optionId)
    {
        return array_keys(self::labels($optionId));
    }

    private static function labels($optionId)
    {
        return isset(self::GROUPS[$optionId]) ? Registry::checks(self::GROUPS[$optionId]) : [];
    }
}
