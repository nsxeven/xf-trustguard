<?php
/**
 * Finds the external links in a BBCode message.
 *
 * Called once per submit by Core\Engine. Steps:
 *   1. Scan at most MAX_SCAN_BYTES; if the rest of a longer message looks
 *      like it holds a link, flag it so the item goes to review.
 *   2. Split out quotes. A quote attributed to a post ("post: 123") keeps its
 *      links apart so Engine can check that the quote is genuine; the
 *      content of any other quote counts as written by the author.
 *   3. Restore defanged links ("hxxp", "[.]"), keep only the real target of
 *      [URL=x]anchor[/URL], and find full URLs, "www." hosts, hosts with a
 *      path, and bare host names on common or listed TLDs.
 *   4. Normalise each URL for repeat detection. Links to the forum's own
 *      domains are skipped.
 * Regex work is bounded: MAX_MATCHES matches and MAX_LINKS links per message.
 */

namespace NSX\TrustGuard\Core;

class LinkExtractor
{
    const MAX_SCAN_BYTES = 131072;
    const MAX_LINKS = 50;
    const MAX_MATCHES = 400;
    const MAX_URL_LENGTH = 2000;
    const MAX_QUOTE_PASSES = 10;
    const MAX_ANCHOR_CHARS = 500;

    /** Full URLs, "www." hosts and hosts followed by a path. Also used by Fingerprint. */
    const URL_PATTERN = '~(?:\bhttps?://|\bwww\.)[^\s\[\]<>"\'`]+|\b(?:[a-z0-9][a-z0-9-]{0,62}\.)+[a-z]{2,24}/[^\s\[\]<>"\'`]*~iu';

    /** TLDs recognised on a bare host name such as "evil.top". */
    const BARE_TLDS = [
        'com', 'net', 'org', 'info', 'biz', 'io', 'co', 'me', 'to', 'cc', 'tv', 'gg', 'ly', 'gd',
        'ru', 'su', 'ua', 'by', 'kz', 'de', 'uk', 'fr', 'nl', 'pl', 'it', 'es', 'eu', 'us', 'ca',
        'au', 'in', 'br', 'cn', 'jp', 'kr', 'tk', 'ml', 'ga', 'cf', 'gq', 'pw', 'ws',
        'xyz', 'top', 'online', 'site', 'club', 'live', 'link', 'click', 'shop', 'store', 'app',
        'dev', 'icu', 'cfd', 'sbs', 'rest', 'lol', 'buzz', 'fun', 'space', 'website', 'tech',
        'pro', 'vip', 'win', 'bid', 'loan', 'work', 'cyou', 'monster',
    ];

    /** TLDs that are also common file extensions; never matched bare ("patch.zip"). */
    const FILE_LIKE_TLDS = ['zip', 'mov', 'rar', 'exe', 'apk', 'js', 'py', 'sh', 'md', 'rs', 'pdf', 'txt', 'png', 'jpg', 'gif', 'mp4', 'mp3'];

    /** Strings that suggest a link in text past the scanned part. */
    const TAIL_MARKERS = ['://', 'www.', '[url', 'hxxp', '[.]', '(.)', '[dot]', '(dot)'];

    /** Query keys that identify a resource; all other query parameters are dropped. */
    const KEEP_QUERY_KEYS = ['id', 'file', 'f', 'v', 'd'];

    /** Hosts that keep the decryption key in the fragment, so it identifies the file. */
    const FRAGMENT_DOMAINS = ['mega.nz', 'mega.io', 'mega.co.nz'];

    private $ownDomains = [];
    private $pattern;
    private $barePattern;

    /**
     * @param string[] $ownDomains Registrable domains of the forum itself.
     * @param string[] $extraTlds  More TLDs to recognise on bare host names
     *                             (the suspicious-TLD list).
     */
    public function __construct(array $ownDomains = [], array $extraTlds = [])
    {
        foreach ($ownDomains as $domain) {
            $this->ownDomains[strtolower($domain)] = true;
        }

        $tlds = [];
        foreach (array_merge(self::BARE_TLDS, $extraTlds) as $tld) {
            $tld = strtolower(trim($tld, ". \t"));
            if (preg_match('/^[a-z]{2,24}$/', $tld) && !in_array($tld, self::FILE_LIKE_TLDS, true)) {
                $tlds[$tld] = strlen($tld);
            }
        }
        arsort($tlds);
        $bare = '(?<![@\w.\-/])(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:'
            . implode('|', array_keys($tlds)) . ')(?![a-z0-9\-]|\.[a-z0-9])';

        $this->barePattern = '~' . $bare . '~i';
        $this->pattern = '~' . substr(self::URL_PATTERN, 1, -3) . '|' . $bare . '~iu';
    }

    /**
     * @param string $message Raw BBCode as submitted.
     */
    public function extract($message)
    {
        $result = new ExtractResult();
        $text = (string) $message;

        if (strlen($text) > self::MAX_SCAN_BYTES) {
            $result->truncated = true;
            $result->linksBeyondScan = $this->tailHasLink(substr($text, self::MAX_SCAN_BYTES));
            $text = substr($text, 0, self::MAX_SCAN_BYTES + 3);
        }
        $text = Text::cut(Text::validUtf8($text), self::MAX_SCAN_BYTES);

        $quotes = [];
        $text = self::splitQuotes($text, $quotes);
        $result->invisibleCount = (int) preg_match_all(HostInspector::INVISIBLE_PATTERN, $text);

        $mismatched = [];
        $text = $this->prepareText($text, $mismatched, $result);
        $result->authoredText = $text;
        $result->links = $this->collectLinks($text, $mismatched, $result);
        $result->linkCount += count($result->links);

        foreach ($quotes as $postId => $quoteText) {
            $quoteMismatched = [];
            $quoteText = $this->prepareText($quoteText, $quoteMismatched, null);
            $links = $this->collectLinks($quoteText, $quoteMismatched, null);
            if ($links) {
                $result->quotedLinks[$postId] = $links;
            }
        }

        $this->measureText($text, $result);
        return $result;
    }

    /**
     * Remove quotes, innermost first. Text of quotes attributed to a post is
     * returned in $quotes (post ID => text); other quotes are unwrapped and
     * stay in the authored text.
     */
    public static function splitQuotes($text, array &$quotes)
    {
        $pattern = '~\[quote(=[^\]]*)?\]((?:(?!\[quote[=\]]).)*?)\[/quote\]~is';
        $callback = function ($m) use (&$quotes) {
            if ($m[1] !== '' && preg_match('/\bpost:\s*(\d{1,10})\b/i', $m[1], $attr)) {
                $postId = (int) $attr[1];
                $quotes[$postId] = (isset($quotes[$postId]) ? $quotes[$postId] . "\n" : '') . $m[2];
                return ' ';
            }
            return "\n" . $m[2] . "\n";
        };
        for ($pass = 0; $pass < self::MAX_QUOTE_PASSES; $pass++) {
            $next = preg_replace_callback($pattern, $callback, $text);
            if ($next === null || $next === $text) {
                break;
            }
            $text = $next;
        }
        return $text;
    }

    // Steps

    private function tailHasLink($tail)
    {
        foreach (self::TAIL_MARKERS as $marker) {
            if (stripos($tail, $marker) !== false) {
                return true;
            }
        }
        return (bool) preg_match($this->barePattern, $tail);
    }

    private function prepareText($text, array &$mismatched, ?ExtractResult $result = null)
    {
        $text = (string) preg_replace('~\bh(?:xx|\*\*)p(s?)(?:\[:\]|\(:\)|:)//~i', 'http$1://', $text, -1, $schemes);
        $text = (string) preg_replace('~\bhttp(s?)(?:\[:\]|\(:\))//~i', 'http$1://', $text, -1, $colons);
        $text = (string) preg_replace('~\[://\]~', '://', $text, -1, $slashes);
        $text = (string) preg_replace('~\s?(?:\[\s*\.\s*\]|\(\s*\.\s*\)|\{\s*\.\s*\}|\[dot\]|\(dot\)|\{dot\})\s?~i', '.', $text, -1, $dots);
        if ($result) {
            $result->obfuscationMarkers += $schemes + $colons + $slashes + $dots;
        }
        $text = $this->unwrapAnchors($text, $mismatched);
        return (string) preg_replace('~\[img[^\]\[]{0,200}\][^\[]{0,' . self::MAX_URL_LENGTH . '}\[/img\]~i', ' ', $text);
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
            if (preg_match('~^(?:https?://)?((?:[a-z0-9-]+\.)+[a-z]{2,24})(?:[/\s?#]|$)~i', $anchor, $shown)) {
                $target = $this->parse($href);
                $shownDomain = HostInspector::registrableDomain(HostInspector::clean($shown[1]));
                if ($target && $shownDomain !== $target->domain) {
                    $mismatched[$target->url] = true;
                }
            }
            return ' ' . $href . ' ';
        };
        $result = preg_replace_callback(
            '~\[url=(["\']?)([^\]\[]{1,' . self::MAX_URL_LENGTH . '}?)\1\]((?:(?!\[url[=\]]).){0,' . self::MAX_ANCHOR_CHARS . '}?)\[/url\]~is',
            $callback,
            $text
        );
        return $result === null ? $text : $result;
    }

    /**
     * @return Link[] Keyed by normalised URL.
     */
    private function collectLinks($text, array $mismatched, ?ExtractResult $result = null)
    {
        $links = [];
        $seen = [];
        $offset = 0;
        $matches = 0;

        while ($matches < self::MAX_MATCHES && preg_match($this->pattern, $text, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $matches++;
            $offset = $m[0][1] + max(1, strlen($m[0][0]));
            $raw = rtrim($m[0][0], '.,;:!?)\'"');
            if ($result) {
                $result->urlLength += Text::length($raw);
            }
            if (isset($seen[$raw])) {
                continue;
            }
            $seen[$raw] = true;

            if (count($links) >= self::MAX_LINKS) {
                if ($result) {
                    $result->tooManyLinks = true;
                }
                break;
            }
            $link = $this->parse($raw);
            if (!$link || isset($this->ownDomains[$link->domain]) || isset($links[$link->url])) {
                continue;
            }
            $link->anchorMismatch = isset($mismatched[$link->url]);
            $links[$link->url] = $link;
        }

        if ($result && $matches >= self::MAX_MATCHES) {
            $result->tooManyLinks = true;
        }
        return $links;
    }

    private function measureText($text, ExtractResult $result)
    {
        $visible = (string) preg_replace($this->pattern, ' ', $text);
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
        $isBare = !preg_match('~^[a-z][a-z0-9+.-]*://~i', $raw);
        if ($isBare) {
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
        if ($host === '' || strlen($host) > HostInspector::MAX_HOST || (!$isIp && strpos($host, '.') === false)) {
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
        $link->isPunycode = !$isIp && HostInspector::isPunycode($host);
        $link->isBare = $isBare && $path === '' && stripos($raw, 'http://www.') !== 0;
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
