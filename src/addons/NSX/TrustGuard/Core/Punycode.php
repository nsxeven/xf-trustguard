<?php
/**
 * Punycode (RFC 3492) for single host labels.
 *
 * Used by HostInspector when ext-intl is not installed, so internationalised
 * hosts get the same "xn--" form whether or not the server has intl, and so
 * the look-alike check can read "xn--" labels as Unicode. Labels only; the
 * "xn--" prefix is handled by the caller.
 */

namespace NSX\TrustGuard\Core;

class Punycode
{
    const BASE = 36;
    const TMIN = 1;
    const TMAX = 26;
    const SKEW = 38;
    const DAMP = 700;
    const INITIAL_BIAS = 72;
    const INITIAL_N = 128;
    const MAX_LABEL = 63;

    /**
     * Encode one Unicode label (already lowercased). Returns null on failure.
     */
    public static function encode($label)
    {
        $codePoints = self::codePoints($label);
        if ($codePoints === null) {
            return null;
        }

        $output = '';
        foreach ($codePoints as $cp) {
            if ($cp < 0x80) {
                $output .= chr($cp);
            }
        }
        $basicCount = strlen($output);
        $handled = $basicCount;
        if ($basicCount > 0) {
            $output .= '-';
        }

        $n = self::INITIAL_N;
        $delta = 0;
        $bias = self::INITIAL_BIAS;
        $total = count($codePoints);

        while ($handled < $total) {
            $next = PHP_INT_MAX;
            foreach ($codePoints as $cp) {
                if ($cp >= $n && $cp < $next) {
                    $next = $cp;
                }
            }
            $delta += ($next - $n) * ($handled + 1);
            $n = $next;

            foreach ($codePoints as $cp) {
                if ($cp < $n) {
                    $delta++;
                } elseif ($cp === $n) {
                    $q = $delta;
                    for ($k = self::BASE;; $k += self::BASE) {
                        $t = self::threshold($k, $bias);
                        if ($q < $t) {
                            break;
                        }
                        $output .= self::digit($t + ($q - $t) % (self::BASE - $t));
                        $q = intdiv($q - $t, self::BASE - $t);
                    }
                    $output .= self::digit($q);
                    $bias = self::adapt($delta, $handled + 1, $handled === $basicCount);
                    $delta = 0;
                    $handled++;
                }
            }
            $delta++;
            $n++;
        }

        return strlen($output) <= self::MAX_LABEL ? $output : null;
    }

    /**
     * Decode the part after "xn--". Returns null for invalid input.
     */
    public static function decode($input)
    {
        if ($input === '' || strlen($input) > self::MAX_LABEL || preg_match('/[^a-z0-9-]/i', $input)) {
            return null;
        }
        $input = strtolower($input);
        $dash = strrpos($input, '-');
        $output = [];
        if ($dash !== false) {
            foreach (str_split(substr($input, 0, $dash)) as $char) {
                $output[] = ord($char);
            }
            $input = substr($input, $dash + 1);
        }

        $n = self::INITIAL_N;
        $i = 0;
        $bias = self::INITIAL_BIAS;
        $position = 0;
        $length = strlen($input);

        while ($position < $length) {
            $oldI = $i;
            $w = 1;
            for ($k = self::BASE;; $k += self::BASE) {
                if ($position >= $length) {
                    return null;
                }
                $digit = self::value($input[$position++]);
                if ($digit === null) {
                    return null;
                }
                $i += $digit * $w;
                $t = self::threshold($k, $bias);
                if ($digit < $t) {
                    break;
                }
                $w *= self::BASE - $t;
                if ($w > 0x10FFFF * 64) {
                    return null;
                }
            }
            $count = count($output) + 1;
            $bias = self::adapt($i - $oldI, $count, $oldI === 0);
            $n += intdiv($i, $count);
            $i %= $count;
            if ($n > 0x10FFFF) {
                return null;
            }
            array_splice($output, $i, 0, [$n]);
            $i++;
        }

        $label = '';
        foreach ($output as $cp) {
            $label .= self::utf8($cp);
        }
        return $label;
    }

    // Helpers

    private static function threshold($k, $bias)
    {
        if ($k <= $bias) {
            return self::TMIN;
        }
        return $k >= $bias + self::TMAX ? self::TMAX : $k - $bias;
    }

    private static function adapt($delta, $points, $first)
    {
        $delta = $first ? intdiv($delta, self::DAMP) : intdiv($delta, 2);
        $delta += intdiv($delta, $points);
        $k = 0;
        while ($delta > intdiv((self::BASE - self::TMIN) * self::TMAX, 2)) {
            $delta = intdiv($delta, self::BASE - self::TMIN);
            $k += self::BASE;
        }
        return $k + intdiv((self::BASE - self::TMIN + 1) * $delta, $delta + self::SKEW);
    }

    private static function digit($d)
    {
        return chr($d < 26 ? $d + 97 : $d + 22);
    }

    private static function value($char)
    {
        $ord = ord($char);
        if ($ord >= 48 && $ord <= 57) {
            return $ord - 22;
        }
        if ($ord >= 97 && $ord <= 122) {
            return $ord - 97;
        }
        return null;
    }

    /**
     * @return int[]|null
     */
    private static function codePoints($text)
    {
        if (!preg_match('//u', $text) || !preg_match_all('/./us', $text, $chars)) {
            return null;
        }
        $points = [];
        foreach ($chars[0] as $char) {
            $bytes = array_values(unpack('C*', $char));
            switch (count($bytes)) {
                case 1:
                    $points[] = $bytes[0];
                    break;
                case 2:
                    $points[] = (($bytes[0] & 0x1F) << 6) | ($bytes[1] & 0x3F);
                    break;
                case 3:
                    $points[] = (($bytes[0] & 0x0F) << 12) | (($bytes[1] & 0x3F) << 6) | ($bytes[2] & 0x3F);
                    break;
                default:
                    $points[] = (($bytes[0] & 0x07) << 18) | (($bytes[1] & 0x3F) << 12)
                        | (($bytes[2] & 0x3F) << 6) | ($bytes[3] & 0x3F);
            }
        }
        return $points;
    }

    private static function utf8($cp)
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }
        return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F))
            . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }
}
