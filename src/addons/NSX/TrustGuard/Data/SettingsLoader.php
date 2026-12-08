<?php
/**
 * Reads TrustGuard's ACP options into a Core\Settings object.
 *
 * Option IDs are 'nsxTg' + ucfirst(setting key). Called once per check by
 * Service\Checker and by the cron and review page.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Settings;

class SettingsLoader
{
    const OPTION_PREFIX = 'nsxTg';

    public static function load()
    {
        $options = \XF::options();
        $values = [];
        foreach (array_keys(Settings::DEFAULTS) as $key) {
            $optionId = self::optionId($key);
            if (isset($options->{$optionId})) {
                $values[$key] = $options->{$optionId};
            }
        }
        return new Settings($values);
    }

    /**
     * Only the mode and the deny list, read one by one. Used when load()
     * failed, so deny-list hits are still held for review.
     *
     * @return Settings|null
     */
    public static function loadMinimal()
    {
        try {
            $options = \XF::options();
            return new Settings([
                'mode' => (string) $options->nsxTgMode,
                'denyDomains' => (string) $options->nsxTgDenyDomains,
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function optionId($key)
    {
        return self::OPTION_PREFIX . ucfirst($key);
    }
}
