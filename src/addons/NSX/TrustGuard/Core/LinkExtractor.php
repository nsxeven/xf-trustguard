<?php
/**
 * Finds the external links a user wrote in a BBCode message.
 *
 * Called once per submit by Service\Checker (and by tests). One pass over at
 * most MAX_CHARS bytes: quoted blocks are removed first so users are never
 * scored for links they quote, defanged links ("hxxp", "[.]") are restored,
 * [URL=x]anchor[/URL] keeps only the real target, and each URL is normalised
 * for repeat detection. Links to the forum's own domains are skipped.
 */

namespace NSX\TrustGuard\Core;

class LinkExtractor
{
    const MAX_CHARS = 20000;
    const MAX_LINKS = 50;
    const MAX_URL_LENGTH = 2000;

    const URL_PATTERN = '~(?:\bhttps?://|\bwww\.)[^\s\[\]<>"\'`]+|\b(?:[a-z0-9][a-z0-9-]{0,62}\.)+[a-z]{2,24}/[^\s\[\]<>"\'`]*~iu';

    /** Query keys that identify a resource; all other query parameters are dropped. */
    const KEEP_QUERY_KEYS = ['id', 'file', 'f', 'v', 'd'];

    /** Hosts that keep the decryption key in the fragment, so it identifies the file. */
    const FRAGMENT_DOMAINS = ['mega.nz', 'mega.io', 'mega.co.nz'];

    private $ownDomains = [];

    /**
     * @param string[] $ownDomains Registrable domains of the forum itself.
     */
    public function __construct(array $ownDomains = [])
    {
        foreach ($ownDomains as $domain) {
            $this->ownDomains[strtolower($domain)] = true;
        }
    }

    /**
     * @param string $message Raw BBCode as submitted.
     */
    public function extract($message)
    {
        $result = new ExtractResult();

        $text = Text::validUtf8((string) $message);
        if (strlen($text) > self::MAX_CHARS) {
            $text = Text::cut($text, self::MAX_CHARS);
            $result->truncated = true;
        }
        $text = self::stripQuotes($text);
        $result->invisibleCount = (int) preg_match_all(HostInspector::INVISIBLE_PATTERN, $text);

        $text = $this->undoDefanging($text, $result);
        $mismatched = [];
        $text = $this->unwrapAnchors($text, $mismatched);
        $text = (string) preg_replace('~\[img[^\]]*\].*?\[/img\]~is', ' ', $text);
        $result->authoredText = $text;

        $this->collectLinks($text, $mismatched, $result);
        $this->measureText($text, $result);

        return $result;
    }

    /**
     * Remove [QUOTE] blocks, innermost first, up to ten levels deep.
     */
    public static function stripQuotes($text)
    {
        $pattern = '~\[quote(?:=[^\]]*)?\](?:(?!\[quote[=\]]).)*?\[/quote\]~is';
        for ($depth = 0; $depth < 10; $depth++) {
            $next = preg_replace($pattern, ' ', $text);
            if ($next === null || $next === $text) {
                break;
            }
            $text = $next;
        }
        return $text;
    }

    // Steps

    private function undoDefanging($text, ExtractResult $result)
    {
        $text = (string) preg_replace('~\bhxxp(s?)://~i', 'http$1://', $text, -1, $schemes);
        $text = (string) preg_replace('~\s?(?:\[\.\]|\(\.\)|\{\.\}|\[dot\]|\(dot\))\s?~i', '.', $text, -1, $dots);
        $result->obfuscationMarkers = $schemes + $dots;
        return $text;
    }

    /**
     * Replace [URL=target]anchor[/URL] with the target only, noting targets
     * whose anchor text shows a different domain.
     */
    private function unwrapAnchors($text, array &$mismatched)
    {
        $callback = function ($m) use (&$mismatched) {
            $href = trim($m[2]);
            $anchor = trim(strip_tags($m[3]));
            if (preg_match('~^(?:https?://|www\.)([^\s/\[\]]+)~i', $anchor, $shown)) {
                $target = $this->parse($href);
                $shownDomain = HostInspector::registrableDomain(HostInspector::clean($shown[1]));
                if ($target && $shownDomain !== $target->domain) {
                    $mismatched[$target->url] = true;
                }
            }
            return ' ' . $href . ' ';
        };
        $result = preg_replace_callback('~\[url=(["\']?)([^\]]*?)\1\](.*?)\[/url\]~is', $callback, $text);
        return $result === null ? $text : $result;
    }

    private function collectLinks($text, array $mismatched, ExtractResult $result)
    {
        preg_match_all(self::URL_PATTERN, $text, $matches);
        $seenRaw = [];

        foreach ($matches[0] as $raw) {
            $raw = rtrim($raw, '.,;:!?)\'"');
            $result->urlLength += Text::length($raw);
            if (isset($seenRaw[$raw])) {
                continue;
            }
            $seenRaw[$raw] = true;

            if (count($result->links) >= self::MAX_LINKS) {
                $result->linkCount++;
                continue;
            }
            $link = $this->parse($raw);
            if (!$link || isset($this->ownDomains[$link->domain]) || isset($result->links[$link->url])) {
                continue;
            }
            $link->anchorMismatch = isset($mismatched[$link->url]);
            $result->links[$link->url] = $link;
            $result->linkCount++;
        }
    }

    private function measureText($text, ExtractResult $result)
    {
        $visible = (string) preg_replace(self::URL_PATTERN, ' ', $text);
        $visible = (string) preg_replace('~\[/?[a-z*]+(?:=[^\]]*)?\]~i', ' ', $visible);
        $visible = trim((string) preg_replace('/\s+/u', ' ', $visible));
        $result->wordCount = (int) preg_match_all('/[\p{L}\p{N}]+/u', $visible);
        $result->textLength = Text::length($visible);
    }

    // URL parsing

    /**
     * Parse one candidate URL into a Link, or null if it is not a usable
     * http(s) URL with a real host.
     */
    private function parse($raw)
    {
        $hasInvisible = preg_match(HostInspector::INVISIBLE_PATTERN, $raw) === 1;
        $raw = substr((string) preg_replace(HostInspector::INVISIBLE_PATTERN, '', $raw), 0, self::MAX_URL_LENGTH);
        if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $raw)) {
            $raw = 'http://' . $raw;
        }

        $parts = parse_url($raw);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        $host = HostInspector::clean(rawurldecode($parts['host']));
        $isIp = HostInspector::isIpLiteral($host);
        if ($host === '' || strlen($host) > 253 || (!$isIp && strpos($host, '.') === false)) {
            return null;
        }

        $domain = HostInspector::registrableDomain($host);
        $path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
        $query = $this->filterQuery(isset($parts['query']) ? $parts['query'] : '');
        $fragment = (isset($parts['fragment']) && in_array($domain, self::FRAGMENT_DOMAINS, true))
            ? '#' . $parts['fragment']
            : '';

        $urlHost = (string) preg_replace('/^www\./', '', $host);
        $link = new Link($urlHost . $path . ($query !== '' ? '?' . $query : '') . $fragment, $host, $domain);
        $link->isRawIp = $isIp;
        $link->isPunycode = !$isIp && HostInspector::isPunycodeOrUnicode($host);
        $link->isObfuscated = $hasInvisible || isset($parts['user']);
        $link->hasInvisible = $hasInvisible;
        if (preg_match('~\.([a-z0-9]{1,5})$~i', rawurldecode($path), $ext)) {
            $link->extension = strtolower($ext[1]);
        }
        return $link;
    }

    private function filterQuery($query)
    {
        $kept = [];
        foreach (explode('&', $query) as $pair) {
            $key = strtolower((string) strstr($pair . '=', '=', true));
            if (in_array($key, self::KEEP_QUERY_KEYS, true)) {
                $kept[] = $pair;
            }
        }
        sort($kept);
        return implode('&', $kept);
    }
}
