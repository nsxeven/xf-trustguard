<?php
/**
 * Signal: a host made to look like a protected brand.
 *
 * Each host label (and each hyphen-separated part) is folded to a "skeleton":
 * common Cyrillic/Greek homoglyphs and look-alike digits become Latin
 * letters. It fires when the skeleton equals a protected brand, or is within
 * a small edit distance of a long brand (see allowedDistance), and the host
 * is not on the allow list. "f95z0ne-login.com" and "f95zоne.to" (Cyrillic о)
 * both match "f95zone".
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\HostInspector;
use NSX\TrustGuard\Core\SignalInterface;

class LookalikeDomain implements SignalInterface
{
    const MAX_LABEL = 64;

    const CONFUSABLES = [
        "\u{0430}" => 'a', "\u{0435}" => 'e', "\u{043E}" => 'o', "\u{0440}" => 'p',
        "\u{0441}" => 'c', "\u{0443}" => 'y', "\u{0445}" => 'x', "\u{0456}" => 'i',
        "\u{0458}" => 'j', "\u{0455}" => 's', "\u{0501}" => 'd', "\u{043A}" => 'k',
        "\u{043C}" => 'm', "\u{043D}" => 'h', "\u{0442}" => 't', "\u{0432}" => 'b',
        "\u{03BF}" => 'o', "\u{03B1}" => 'a', "\u{03B5}" => 'e', "\u{03B9}" => 'i',
        "\u{03BA}" => 'k', "\u{03BD}" => 'v', "\u{03C1}" => 'p', "\u{03C4}" => 't',
        "\u{03C5}" => 'u', "\u{03C7}" => 'x',
        '0' => 'o', '1' => 'l', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a',
    ];

    public function id()
    {
        return 'lookalike_domain';
    }

    public function label()
    {
        return 'Look-alike of a known brand';
    }

    public function group()
    {
        return self::GROUP_CONTENT;
    }

    public function evaluate(Context $context)
    {
        $points = $context->settings->float('lookalikePoints');
        if ($points <= 0) {
            return null;
        }
        $brands = [];
        foreach ($context->lists->brands() as $brand) {
            $brands[$brand] = self::skeleton($brand);
        }

        foreach ($context->links as $link) {
            if ($link->isRawIp || $context->lists->isAllowed($link)) {
                continue;
            }
            $brand = $this->matchBrand($link->host, $brands);
            if ($brand !== null) {
                return new Hit($points, sprintf('Host imitates "%s"', $brand));
            }
        }
        return null;
    }

    /**
     * Fold homoglyphs and look-alike digits to plain Latin letters.
     */
    public static function skeleton($label)
    {
        return strtr($label, self::CONFUSABLES);
    }

    /**
     * Edit distance tolerated for a brand. Short brands must match exactly
     * after folding, because short words sit close to ordinary words.
     */
    public static function allowedDistance($brand)
    {
        $length = strlen($brand);
        if ($length >= 9) {
            return 2;
        }
        return $length >= 7 ? 1 : 0;
    }

    private function matchBrand($host, array $brands)
    {
        $labels = explode('.', $host);
        array_pop($labels);

        foreach ($labels as $label) {
            if ($label === '' || strlen($label) > self::MAX_LABEL || strpos($label, 'xn--') === 0) {
                continue;
            }
            $parts = array_unique(array_merge([str_replace('-', '', $label)], explode('-', $label)));
            foreach ($parts as $part) {
                $folded = self::skeleton($part);
                if (preg_match('/[^\x00-\x7F]/', $folded)) {
                    continue;
                }
                foreach ($brands as $brand => $brandSkeleton) {
                    $allowed = self::allowedDistance($brand);
                    if ($folded === $brandSkeleton || ($allowed > 0 && levenshtein($folded, $brandSkeleton) <= $allowed)) {
                        return $brand;
                    }
                }
            }
        }
        return null;
    }
}
