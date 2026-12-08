<?php
/**
 * Works out which history rows an item touches, reads them into the
 * Context, and prepares the updated rows for saving.
 *
 * Row kinds (all keyed by user ID + 8-byte keyed hash):
 *   URL          per user, one normalised URL, repeat count
 *   URL_ALL      user 0, one normalised URL with the users who posted it
 *   DOMAIN       per user, unlisted domain history ("has linked this before"), sliding
 *   SPREAD       per user, unlisted domain or allow-listed URL, with its threads
 *   LAYOUT_USER  per user, layout hash repeat count
 *   LAYOUT_ALL   user 0, layout hash with the users who used it
 *   DM           per user, recipients of new conversations
 *
 * Allow-listed links are counted by full URL so repeats on file hosts are
 * still seen, but they create no domain-history row. Layouts are tracked
 * only when they have enough structure to mean something (see
 * layoutIsDistinctive()). Pure logic, used by Engine; storage is
 * Data\CounterStore.
 */

namespace NSX\TrustGuard\Core;

class HistoryPlanner
{
    const KIND_URL = 1;
    const KIND_DOMAIN = 2;
    const KIND_SPREAD = 3;
    const KIND_LAYOUT_USER = 4;
    const KIND_LAYOUT_ALL = 5;
    const KIND_DM = 6;
    const KIND_URL_ALL = 7;

    /** Kinds keyed by user 0, whose member lists hold hashed user IDs. */
    const GLOBAL_KINDS = [self::KIND_URL_ALL, self::KIND_LAYOUT_ALL];

    /** Kinds whose windows are hours long; pruned after a few days. Every kind except KIND_DOMAIN. */
    const SHORT_KINDS = [
        self::KIND_URL, self::KIND_SPREAD, self::KIND_LAYOUT_USER,
        self::KIND_LAYOUT_ALL, self::KIND_DM, self::KIND_URL_ALL,
    ];

    /** Texts shorter than this get no SimHash; short replies collide too easily. */
    const FINGERPRINT_MIN_WORDS = 5;

    /** A layout needs this many blocks, one of them a text line of 4+ words. */
    const LAYOUT_MIN_BLOCKS = 3;

    private $settings;
    private $hasher;
    private $now;
    private $entries = [];
    private $pending = [];

    public function __construct(Settings $settings, Hasher $hasher, $now)
    {
        $this->settings = $settings;
        $this->hasher = $hasher;
        $this->now = (int) $now;
    }

    /**
     * Rows to fetch for this item.
     *
     * @return array List of [user_id, counter_hash].
     */
    public function plan(Context $context, Draft $draft)
    {
        $s = $this->settings;
        $userId = $context->userId;
        $userMember = $this->hasher->memberHash('user', $userId);
        $container = $draft->containerId
            ? $this->hasher->memberHash('container', $draft->contentType . ':' . $draft->containerId)
            : random_bytes(CounterWindow::MEMBER_BYTES);
        $urlWindow = $s->int('repeatUrlWindowHours') * 3600;
        $spreadWindow = $s->int('domainSpreadWindowHours') * 3600;
        $historyWindow = $s->int('historyRetentionDays') * 86400;

        foreach ($context->links as $link) {
            $this->add($userId, self::KIND_URL, 'url', $link->url, $urlWindow);
            $this->add(0, self::KIND_URL_ALL, 'url', $link->url, $urlWindow, [$userMember]);
            $this->add($userId, self::KIND_SPREAD, 'spread', $context->spreadKey($link), $spreadWindow, [$container]);
            if (!$context->lists->isAllowed($link)) {
                $this->add($userId, self::KIND_DOMAIN, 'domain', $link->domain, $historyWindow, [], true);
            }
        }

        if ($context->unlistedLinks()) {
            $layout = Fingerprint::layout($context->extract->authoredText, $context->extract->domains());
            if (self::layoutIsDistinctive($layout)) {
                $window = $s->int('structureWindowHours') * 3600;
                $this->add($userId, self::KIND_LAYOUT_USER, 'layout', $layout, $window);
                $this->add(0, self::KIND_LAYOUT_ALL, 'layout', $layout, $window, [$userMember]);
            }
        }

        if ($draft->contentType === Draft::TYPE_CONVERSATION && $draft->recipientIds) {
            $members = [];
            foreach ($draft->recipientIds as $recipientId) {
                $members[] = $this->hasher->memberHash('user', $recipientId);
            }
            $this->add($userId, self::KIND_DM, 'dm', 'recipients', $s->int('dmFanoutWindowHours') * 3600, $members);
        }

        $keys = [];
        foreach ($this->entries as $entry) {
            $keys[] = [$entry['user_id'], $entry['hash']];
        }
        return $keys;
    }

    /**
     * Fill the context's history fields from fetched rows. Updated rows are
     * available from pendingRows(), this item's SimHash from fingerprint().
     *
     * @param array $rows  Existing rows keyed by self::key().
     * @param array $state Current user state (Engine::STATE_DEFAULTS shape).
     */
    public function apply(Context $context, array $rows, array $state)
    {
        foreach ($this->entries as $key => $entry) {
            $old = isset($rows[$key]) ? $rows[$key] : null;
            $new = CounterWindow::record($old, $this->now, $entry['window'], $entry['members'], $entry['sliding']);
            $this->pending[$key] = $new + [
                'user_id' => $entry['user_id'],
                'counter_hash' => $entry['hash'],
                'kind' => $entry['kind'],
            ];
            $this->readInto($context, $entry, $old, $new);
        }

        $context->hasLinkHistory = $state['link_items'] > 0;

        $normalised = Fingerprint::normalise($context->extract->authoredText);
        if (Fingerprint::wordCount($normalised) >= self::FINGERPRINT_MIN_WORDS) {
            $window = $this->settings->int('nearDuplicateWindowHours') * 3600;
            $context->simhash = Fingerprint::simhash($normalised);
            $context->recentFingerprints = StateRing::recentFingerprints($state['fingerprints'], $this->now, $window);
        }
    }

    /**
     * SimHash of this item, or '' when the text was too short.
     */
    public function fingerprint(Context $context)
    {
        return $context->simhash;
    }

    /**
     * Rows to write back, ready for Data\CounterStore::save().
     */
    public function pendingRows()
    {
        return array_values($this->pending);
    }

    public static function key($userId, $hash)
    {
        return (int) $userId . ':' . $hash;
    }

    /**
     * Whether a layout string has enough structure to identify a template.
     * "Same bug here: <link>" (two blocks) does not; a greeting, a sentence
     * and a link line does.
     */
    public static function layoutIsDistinctive($layout)
    {
        $blocks = explode(' ', (string) strstr($layout . '|', '|', true));
        $hasSentence = (bool) array_intersect($blocks, ['T2', 'T3', 'T4']);
        return count($blocks) >= self::LAYOUT_MIN_BLOCKS && $hasSentence;
    }

    // Internals

    private function add($userId, $kind, $label, $subject, $window, array $members = [], $sliding = false)
    {
        $hash = $this->hasher->hash($label, $subject);
        $key = self::key($userId, $hash);
        if (isset($this->entries[$key])) {
            return;
        }
        $this->entries[$key] = [
            'user_id' => (int) $userId,
            'hash' => $hash,
            'kind' => $kind,
            'subject' => $subject,
            'window' => max(60, (int) $window),
            'members' => $members,
            'sliding' => $sliding,
        ];
    }

    private function readInto(Context $context, array $entry, $old, array $new)
    {
        $subject = $entry['subject'];
        switch ($entry['kind']) {
            case self::KIND_URL:
                $context->urlRepeats[$subject] = $new['hits'];
                break;
            case self::KIND_URL_ALL:
                $context->urlUsers[$subject] = CounterWindow::memberCount($new['members']);
                break;
            case self::KIND_DOMAIN:
                $context->knownDomains[$subject] = CounterWindow::isLive($old, $this->now, $entry['window'], true);
                break;
            case self::KIND_SPREAD:
                $context->spreadThreads[$subject] = CounterWindow::memberCount($new['members']);
                break;
            case self::KIND_LAYOUT_USER:
                $context->layoutRepeats = $new['hits'];
                break;
            case self::KIND_LAYOUT_ALL:
                $context->layoutUsers = CounterWindow::memberCount($new['members']);
                break;
            case self::KIND_DM:
                $context->dmRecipients = CounterWindow::memberCount($new['members']);
                break;
        }
    }
}
