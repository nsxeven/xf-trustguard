<?php
/**
 * Signal: a host made to look like a protected brand.
 *
 * Each host label is read as Unicode ("xn--" labels decoded), then the whole
 * label (hyphens removed) and each hyphen-separated part are folded to a
 * "skeleton": common Cyrillic/Greek homoglyphs and look-alike digits become
 * Latin letters. It fires when:
 *   - a whole label is a brand ("f95zone.cc"), unless the host is on the
 *     allow list (the brand's real domains),
 *   - a hyphen part is a brand of 7+ letters ("discord-nitro.gift"); short
 *     brands such as "mega" are common words inside names ("mega-games"),
 *   - a part folds to a brand but is spelled differently ("f95z0ne",
 *     "f95zоne" with a Cyrillic о),
 *   - a part is one edit or one swap of neighbouring letters away from a
 *     brand of 9+ letters ("pixeldrian").
 * The allow list only excuses a correctly spelled brand; homoglyph and
 * misspelled hosts fire even when allow-listed.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\HostInspector;
use NSX\TrustGuard\Core\SignalInterface;

class LookalikeDomain implements SignalInterface
{
    const MAX_LABEL = 64;
    const PLAIN_PART_MIN_BRAND = 7;
    const FUZZY_MIN_BRAND = 9;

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
            if ($link->isRawIp) {
                continue;
            }
            $brand = $this->matchBrand($link->host, $brands, $context->lists->isAllowed($link));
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
     * @param string $host       ASCII host.
     * @param array  $brands     brand => skeleton
     * @param bool   $allowPlain True for allow-listed hosts: correct spelling is fine.
     * @return string|null The imitated brand.
     */
    public function matchBrand($host, array $brands, $allowPlain = false)
    {
        $labels = explode('.', $host);
        array_pop($labels);

        foreach ($labels as $label) {
            if ($label === '' || strlen($label) > self::MAX_LABEL) {
                continue;
            }
            $label = HostInspector::labelToUnicode($label);
            $candidates = [[str_replace('-', '', $label), true]];
            if (strpos($label, '-') !== false) {
                foreach (explode('-', $label) as $part) {
                    $candidates[] = [$part, false];
                }
            }

            foreach ($candidates as $candidate) {
                $brand = $this->matchPart($candidate[0], $candidate[1], $brands, $allowPlain);
                if ($brand !== null) {
                    return $brand;
                }
            }
        }
        return null;
    }

    /**
     * One inserted, removed or changed letter, or two neighbouring letters
     * swapped ("pixeldrian").
     */
    public static function isOneEditAway($a, $b)
    {
        if (levenshtein($a, $b) <= 1) {
            return true;
        }
        if (strlen($a) !== strlen($b)) {
            return false;
        }
        $diff = [];
        for ($i = 0, $len = strlen($a); $i < $len; $i++) {
            if ($a[$i] !== $b[$i]) {
                $diff[] = $i;
            }
        }
        return count($diff) === 2 && $diff[1] === $diff[0] + 1
            && $a[$diff[0]] === $b[$diff[1]] && $a[$diff[1]] === $b[$diff[0]];
    }

    private function matchPart($part, $isWholeLabel, array $brands, $allowPlain)
    {
        if ($part === '') {
            return null;
        }
        $folded = self::skeleton($part);
        if (preg_match('/[^\x00-\x7F]/', $folded)) {
            return null;
        }
        foreach ($brands as $brand => $brandSkeleton) {
            $length = strlen($brand);
            if ($part === $brand) {
                if (!$allowPlain && ($isWholeLabel || $length >= self::PLAIN_PART_MIN_BRAND)) {
                    return $brand;
                }
                continue;
            }
            if ($folded === $brandSkeleton) {
                return $brand;
            }
            if ($length >= self::FUZZY_MIN_BRAND && self::isOneEditAway($folded, $brandSkeleton)) {
                return $brand;
            }
        }
        return null;
    }
}
