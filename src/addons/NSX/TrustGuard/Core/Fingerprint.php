<?php
/**
 * Cheap near-duplicate fingerprints for one message.
 *
 * simhash(): 64-bit SimHash over word 3-shingles of normalised text, compared
 * by Hamming distance. Catches the same spam with a few words swapped.
 * layout(): a short structure string (text-line sizes, link lines, images,
 * spoilers plus the linked domains) that stays the same when spammers swap
 * synonyms but keep the template. It is hashed by Hasher before storage.
 *
 * Called by Service\ContextBuilder with ExtractResult::$authoredText, which
 * already has quotes removed.
 */

namespace NSX\TrustGuard\Core;

class Fingerprint
{
    const MAX_NORMALISED = 2000;

    /**
     * Lowercase, links replaced by a token, BBCode and punctuation removed,
     * digits folded to 0, whitespace collapsed, capped at 2000 bytes.
     */
    public static function normalise($text)
    {
        $text = (string) preg_replace(LinkExtractor::URL_PATTERN, ' zlink ', $text);
        $text = (string) preg_replace('~\[/?[a-z*]+(?:=[^\]]*)?\]~i', ' ', $text);
        $text = (string) preg_replace(HostInspector::INVISIBLE_PATTERN, '', $text);
        if (class_exists('Normalizer')) {
            $normalised = \Normalizer::normalize($text, \Normalizer::FORM_KC);
            $text = is_string($normalised) ? $normalised : $text;
        }
        $text = Text::lower($text);
        $text = (string) preg_replace('/\p{N}+/u', '0', $text);
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
        return trim(Text::cut(trim($text), self::MAX_NORMALISED));
    }

    public static function wordCount($normalised)
    {
        return $normalised === '' ? 0 : substr_count($normalised, ' ') + 1;
    }

    /**
     * 8-byte SimHash of normalised text. Short texts fall back to single words.
     */
    public static function simhash($normalised)
    {
        $words = $normalised === '' ? [] : explode(' ', $normalised);
        $size = count($words) >= 3 ? 3 : 1;
        $weights = array_fill(0, 64, 0);

        for ($i = 0, $last = count($words) - $size; $i <= $last; $i++) {
            $hash = substr(md5(implode(' ', array_slice($words, $i, $size)), true), 0, 8);
            for ($byte = 0; $byte < 8; $byte++) {
                $value = ord($hash[$byte]);
                for ($bit = 0; $bit < 8; $bit++) {
                    $weights[$byte * 8 + $bit] += (($value >> $bit) & 1) ? 1 : -1;
                }
            }
        }

        $out = '';
        for ($byte = 0; $byte < 8; $byte++) {
            $value = 0;
            for ($bit = 0; $bit < 8; $bit++) {
                if ($weights[$byte * 8 + $bit] > 0) {
                    $value |= 1 << $bit;
                }
            }
            $out .= chr($value);
        }
        return $out;
    }

    /**
     * Number of differing bits between two 8-byte fingerprints.
     */
    public static function distance($a, $b)
    {
        if (strlen($a) !== 8 || strlen($b) !== 8) {
            return 64;
        }
        $diff = $a ^ $b;
        $bits = 0;
        for ($i = 0; $i < 8; $i++) {
            $bits += substr_count(decbin(ord($diff[$i])), '1');
        }
        return $bits;
    }

    /**
     * Layout string such as "T2 U T1 S|mega.nz,evil.top".
     *
     * @param string   $text    Authored text (quotes removed).
     * @param string[] $domains Registrable domains linked in the message.
     */
    public static function layout($text, array $domains)
    {
        $blocks = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (preg_match(LinkExtractor::URL_PATTERN, $line)) {
                $blocks[] = 'U';
            } elseif (stripos($line, '[img') !== false || stripos($line, '[attach') !== false) {
                $blocks[] = 'I';
            } elseif (stripos($line, '[spoiler') !== false) {
                $blocks[] = 'S';
            } else {
                $blocks[] = 'T' . self::sizeBucket(preg_match_all('/[\p{L}\p{N}]+/u', $line));
            }
            if (count($blocks) >= 40) {
                break;
            }
        }
        sort($domains);
        return implode(' ', $blocks) . '|' . implode(',', $domains);
    }

    private static function sizeBucket($words)
    {
        if ($words <= 3) {
            return 1;
        }
        if ($words <= 10) {
            return 2;
        }
        return $words <= 30 ? 3 : 4;
    }
}
