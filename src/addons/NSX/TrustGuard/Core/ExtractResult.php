<?php
/**
 * What LinkExtractor found in one message.
 *
 * Plain data read by Engine, the signals and Fingerprint. Counts only; no text
 * except the authored text kept in memory for fingerprints.
 */

namespace NSX\TrustGuard\Core;

class ExtractResult
{
    /** @var Link[] Unique external links written by the author, keyed by normalised URL. */
    public $links = [];

    /**
     * @var array Links inside quotes attributed to another post:
     *            post ID => Link[] keyed by normalised URL. Engine decides
     *            whether each quote is genuine (see Engine::prepare()).
     */
    public $quotedLinks = [];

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

    /** @var bool The message was longer than the scanned part. */
    public $truncated = false;

    /** @var bool The unscanned remainder contains something that looks like a link. */
    public $linksBeyondScan = false;

    /** @var bool More links than the parse cap. */
    public $tooManyLinks = false;

    /** @var string Authored text with quotes removed and defanging undone (for Fingerprint). */
    public $authoredText = '';

    public function hasLinks()
    {
        return $this->linkCount > 0;
    }

    /**
     * Too large to check fully: links were cut off by a cap.
     */
    public function isOversized()
    {
        return $this->linksBeyondScan || $this->tooManyLinks;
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

    /**
     * Move the links of one verified quote into the authored set or drop
     * them. Used by Engine once quote attribution has been checked.
     *
     * @param Link[] $links
     */
    public function adoptQuotedLinks(array $links)
    {
        foreach ($links as $key => $link) {
            if (!isset($this->links[$key])) {
                $this->links[$key] = $link;
                $this->linkCount++;
            }
        }
    }
}
