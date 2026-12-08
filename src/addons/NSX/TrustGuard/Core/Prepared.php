<?php
/**
 * A draft that passed Engine::prepare(): its links are known and it has
 * something worth scoring. Lets the caller skip all database work for the
 * large majority of posts, which carry no external links, and most of it
 * for ordinary private conversations.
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

    /** @var bool A link (authored or quoted) is on the deny list. */
    public $denied;

    /**
     * @var bool A conversation without links: only the fan-out counter is
     *           updated (Engine::fanOutGate()) unless it reaches the
     *           recipient count, then the full check runs.
     */
    public $fanOutOnly = false;

    public function __construct(Draft $draft, ExtractResult $extract, array $links, $denied)
    {
        $this->draft = $draft;
        $this->extract = $extract;
        $this->links = $links;
        $this->denied = (bool) $denied;
    }
}
