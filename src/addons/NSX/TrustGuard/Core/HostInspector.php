<?php
/**
 * Host helpers: cleaning, IDNA conversion, raw-IP and punycode detection,
 * registrable domain.
 *
 * Used by LinkExtractor while it builds Link objects, by Settings for the
 * domain lists, and by the look-alike signal. Every host and list entry is
 * brought to the same ASCII ("xn--") form, with ext-intl's idn_to_ascii()
 * when it is installed and with Core\Punycode otherwise.
 */

namespace NSX\TrustGuard\Core;

class HostInspector
{
    /**
     * Second-level suffixes and shared hosting platforms where the
     * registrable domain has three labels. A compact subset of the Public
     * Suffix List; extend it here if a region you care about is missing.
     */
    const MULTI_LABEL_SUFFIXES = [
        'co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'me.uk',
        'com.au', 'net.au', 'org.au', 'co.nz', 'co.jp', 'ne.jp', 'or.jp',
        'com.br', 'com.cn', 'com.tw', 'com.hk', 'co.in', 'co.za', 'com.mx',
        'com.tr', 'com.ar', 'co.kr', 'com.sg', 'com.my', 'com.ph', 'com.ua',
        'github.io', 'gitlab.io', 'pages.dev', 'workers.dev', 'netlify.app',
        'vercel.app', 'web.app', 'firebaseapp.com', 'herokuapp.com',
        'blogspot.com', 'glitch.me', 'ngrok.io', 'ngrok-free.app', 'r2.dev',
    ];

    const INVISIBLE_PATTERN = '/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u';

    const MAX_HOST = 253;

    /**
     * Lowercase ASCII form of a host: invisible characters, port, brackets
     * and trailing dots removed, full-width characters folded, Unicode
     * labels converted to "xn--" form.
     */
    public static function clean($host)
    {
        $host = (string) preg_replace(self::INVISIBLE_PATTERN, '', (string) $host);
        $host = (string) preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', function ($m) {
            return chr(self::codePoint($m[0]) - 0xFEE0);
        }, $host);
        $host = str_replace(["\u{3002}", "\u{FF0E}", "\u{FF61}"], '.', $host);
        $host = Text::lower($host);
        $host = trim($host, '[]');
        if (substr_count($host, ':') === 1) {
            $host = explode(':', $host)[0];
        }
        return self::toAscii(trim($host, '.'));
    }

    /**
     * Convert a lowercase host to ASCII. Returns the input unchanged when it
     * is already ASCII, and '' when a label cannot be converted.
     */
    public static function toAscii($host)
    {
        if (!preg_match('/[^\x00-\x7F]/', $host)) {
            return $host;
        }
        if (function_exists('idn_to_ascii') && defined('INTL_IDNA_VARIANT_UTS46')) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($ascii) && $ascii !== '') {
                return strtolower($ascii);
            }
        }
        $labels = [];
        foreach (explode('.', $host) as $label) {
            if (preg_match('/[^\x00-\x7F]/', $label)) {
                $encoded = Punycode::encode($label);
                if ($encoded === null) {
                    return '';
                }
                $label = 'xn--' . $encoded;
            }
            $labels[] = $label;
        }
        return implode('.', $labels);
    }

    /**
     * Unicode form of one label, for the look-alike check. Labels that are
     * not valid punycode come back unchanged.
     */
    public static function labelToUnicode($label)
    {
        if (strpos($label, 'xn--') !== 0) {
            return $label;
        }
        $decoded = Punycode::decode(substr($label, 4));
        return $decoded === null ? $label : $decoded;
    }

    /**
     * True for IPv4 in dotted, decimal, octal or hex form, and for IPv6 literals.
     */
    public static function isIpLiteral($host)
    {
        if (strpos($host, ':') !== false) {
            return true;
        }
        if (preg_match('/^\d{1,10}$/', $host) || preg_match('/^0x[0-9a-f]{1,8}$/', $host)) {
            return true;
        }
        $parts = explode('.', $host);
        if (count($parts) < 2 || count($parts) > 4) {
            return false;
        }
        foreach ($parts as $part) {
            if (!preg_match('/^(0x[0-9a-f]+|\d+)$/', $part)) {
                return false;
            }
        }
        return true;
    }

    /**
     * True when any label is punycode (the host had non-ASCII characters).
     * Expects the ASCII form from clean().
     */
    public static function isPunycode($host)
    {
        foreach (explode('.', $host) as $label) {
            if (strpos($label, 'xn--') === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether an ASCII list entry looks like a host name.
     */
    public static function isValidHostName($host)
    {
        return strlen($host) <= self::MAX_HOST
            && (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $host);
    }

    /**
     * Registrable domain: "files.evil.co.uk" gives "evil.co.uk".
     */
    public static function registrableDomain($host)
    {
        if (self::isIpLiteral($host)) {
            return $host;
        }
        $labels = explode('.', $host);
        $count = count($labels);
        if ($count <= 2) {
            return $host;
        }
        $lastTwo = $labels[$count - 2] . '.' . $labels[$count - 1];
        $take = in_array($lastTwo, self::MULTI_LABEL_SUFFIXES, true) ? 3 : 2;
        return implode('.', array_slice($labels, -$take));
    }

    public static function tld($host)
    {
        $pos = strrpos($host, '.');
        return $pos === false ? '' : substr($host, $pos + 1);
    }

    private static function codePoint($char)
    {
        $bytes = unpack('C*', $char);
        // Full-width forms are all three-byte UTF-8 sequences.
        return (($bytes[1] & 0x0F) << 12) | (($bytes[2] & 0x3F) << 6) | ($bytes[3] & 0x3F);
    }
}
