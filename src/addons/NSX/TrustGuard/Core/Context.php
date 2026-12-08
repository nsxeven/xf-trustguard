<?php
/**
 * Everything a signal may look at for one submitted item.
 *
 * Filled by Service\ContextBuilder on a live forum (one user-state read, one
 * counter query, and a couple of indexed lookups), or by hand in tests.
 * Signals only read from it. History counts already include the current item.
 */

namespace NSX\TrustGuard\Core;

class Context
{
    /** @var Settings */
    public $settings;

    /** @var DomainLists */
    public $lists;

    /** @var int Unix time of the check. */
    public $now;

    // Account

    public $userId = 0;
    public $registerDate = 0;
    public $messageCount = 0;

    /** @var int Last activity before the current visit (0 = unknown). */
    public $previousActivity = 0;

    public $passwordChangedAt = 0;
    public $emailChangedAt = 0;

    /** @var bool|null True if the current IP prefix is missing from the user's IP history; null = unknown. */
    public $isNewNetwork;

    /** @var bool|null Same for country, only when a country header is configured. */
    public $isNewCountry;

    public $isTrusted = false;

    /** @var bool Staff cleared this user recently; their score is damped. */
    public $isDampened = false;

    // Item

    /** @var string post, thread, conversation or conversation_message */
    public $contentType = 'post';

    public $isEdit = false;
    public $isConversation = false;

    /** @var bool Reply inside a thread this user started. */
    public $isOwnThread = false;

    /** @var int Original post date, for edits. */
    public $contentDate = 0;

    public $nodeId = 0;

    /** @var ExtractResult */
    public $extract;

    /** @var Link[] Links to score: all links, or only the added ones for edits. */
    public $links = [];

    /** @var string 8-byte SimHash of the normalised text, or '' when too short. */
    public $simhash = '';

    // History

    /** @var array normalised URL => times this user posted it in the window */
    public $urlRepeats = [];

    /** @var array normalised URL => distinct accounts that posted it in the window */
    public $urlUsers = [];

    /** @var array domain => distinct threads/conversations it appeared in, in the window */
    public $domainThreads = [];

    /** @var array domain => true when this user linked it before */
    public $knownDomains = [];

    /** @var bool False when TrustGuard has never seen an external link from this user. */
    public $hasLinkHistory = true;

    /** @var string[] Recent 8-byte SimHashes of this user's posts. */
    public $recentFingerprints = [];

    /** @var int Times this user used the same layout in the window. */
    public $layoutRepeats = 1;

    /** @var int Distinct users who used the same layout in the window. */
    public $layoutUsers = 1;

    /** @var int Distinct people this user started conversations with in the window. */
    public $dmRecipients = 0;

    public function __construct(Settings $settings, ExtractResult $extract, $now)
    {
        $this->settings = $settings;
        $this->lists = new DomainLists($settings);
        $this->extract = $extract;
        $this->links = array_values($extract->links);
        $this->now = (int) $now;
    }

    /**
     * Links that are not on the allow list.
     *
     * @return Link[]
     */
    public function unlistedLinks()
    {
        $out = [];
        foreach ($this->links as $link) {
            if (!$this->lists->isAllowed($link)) {
                $out[] = $link;
            }
        }
        return $out;
    }

    public function accountAgeDays()
    {
        return $this->registerDate > 0 ? ($this->now - $this->registerDate) / 86400 : 0;
    }
}
