<?php
/**
 * Signal: many link domains in one item, or an item that is mostly links.
 *
 * Adds points per distinct domain above "linkCountMaxDomains", and a flat
 * amount when the item is little more than a non-allow-listed link (fewer
 * than four words, or URLs make up 60% or more of the text).
 *
 * Posts too large to check fully (links past the scanned part, or more links
 * than the parse cap) go to review when that hidden part may contain links
 * TrustGuard could not see, or when they already carry unlisted links. A long
 * post whose links are all allow-listed is not forced to review.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class LinkDensity implements SignalInterface
{
    const MIN_WORDS = 4;
    const URL_SHARE = 0.6;

    public function id()
    {
        return 'link_density';
    }

    public function label()
    {
        return 'Many links or link-only post';
    }

    public function group()
    {
        return self::GROUP_CONTENT;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $extract = $context->extract;
        $unlisted = $context->unlistedLinks();
        $points = 0.0;
        $reasons = [];

        $domainCount = count($extract->domains());
        $extra = $domainCount - $s->int('linkCountMaxDomains');
        if ($extra > 0) {
            $points += min($extra * $s->float('linkCountPoints'), $s->float('linkCountCap'));
            $reasons[] = sprintf('%d link domains', $domainCount);
        }

        $forceReview = $extract->linksBeyondScan || ($extract->tooManyLinks && $unlisted);
        if ($forceReview) {
            $points = max($points, $s->float('linkCountCap'));
            $reasons[] = 'too large to check fully';
        }

        $totalText = $extract->textLength + $extract->urlLength;
        $mostlyLinks = $extract->wordCount < self::MIN_WORDS
            || ($totalText > 0 && $extract->urlLength / $totalText >= self::URL_SHARE);
        if ($mostlyLinks && $unlisted) {
            $points += $s->float('linkOnlyPoints');
            $reasons[] = 'link-only post';
        }

        if ($points <= 0 && !$forceReview) {
            return null;
        }
        return new Hit($points, ucfirst(implode(', ', $reasons)), $forceReview);
    }
}
