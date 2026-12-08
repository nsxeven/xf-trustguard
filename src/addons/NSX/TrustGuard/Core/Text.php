<?php
/**
 * Small UTF-8 string helpers that work with or without ext-mbstring.
 *
 * Used by LinkExtractor, HostInspector and Fingerprint.
 */

namespace NSX\TrustGuard\Core;

class Text
{
    public static function lower($text)
    {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    }

    public static function length($text)
    {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : (int) preg_match_all('/./us', $text);
    }

    /**
     * Cut to at most $bytes bytes without splitting a multi-byte character.
     */
    public static function cut($text, $bytes)
    {
        if (strlen($text) <= $bytes) {
            return $text;
        }
        if (function_exists('mb_strcut')) {
            return mb_strcut($text, 0, $bytes, 'UTF-8');
        }
        return self::validUtf8(substr($text, 0, $bytes));
    }

    /**
     * Drop invalid byte sequences so later /u regexes never fail on bad input.
     */
    public static function validUtf8($text)
    {
        if (preg_match('//u', $text)) {
            return $text;
        }
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        return (string) preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $text);
    }
}
