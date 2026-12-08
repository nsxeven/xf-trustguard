<?php
/**
 * A draft that passed Engine::prepare(): its extracted links are known and
 * it has something worth scoring. Lets the caller skip all database work for
 * the large majority of posts, which carry no external links.
 */

namespace NSX\TrustGuard\Core;

class Prepared
{
    /** @var Draft */
    public $draft;

    /** @var ExtractResult */
    public $extract;

    /** @var Link[] Links to score (only the added ones for edits). */
    public $links;

    public function __construct(Draft $draft, ExtractResult $extract, array $links)
    {
        $this->draft = $draft;
        $this->extract = $extract;
        $this->links = $links;
    }
}
