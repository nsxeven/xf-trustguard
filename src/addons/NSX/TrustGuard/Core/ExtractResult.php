<?php
/**
 * What LinkExtractor found in one message.
 *
 * Plain data read by the signals and by Fingerprint. Counts only; no text.
 */

namespace NSX\TrustGuard\Core;

class ExtractResult
{
    /** @var Link[] Unique external links, keyed by normalised URL, at most LinkExtractor::MAX_LINKS. */
    public $links = [];

    /** @var int Distinct external URLs seen, including any past the parse cap. */
    public $linkCount = 0;

    /** @var int Zero-width and bidi control characters in the authored text. */
    public $invisibleCount = 0;

    /** @var int Defanging markers such as "hxxp" or "[.]" that were undone. */
    public $obfuscationMarkers = 0;

    /** @var int Words left after URLs and BBCode are removed. */
    public $wordCount = 0;

    /** @var int Characters of visible text, excluding URLs. */
    public $textLength = 0;

    /** @var int Characters taken up by URLs. */
    public $urlLength = 0;

    /** @var bool The message was longer than the processing cap. */
    public $truncated = false;

    /** @var string Authored text with quotes removed and defanging undone (for Fingerprint). */
    public $authoredText = '';

    public function hasLinks()
    {
        return $this->linkCount > 0;
    }

    /**
     * Distinct registrable domains across the parsed links.
     */
    public function domains()
    {
        $domains = [];
        foreach ($this->links as $link) {
            $domains[$link->domain] = true;
        }
        return array_keys($domains);
    }
}
