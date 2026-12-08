<?php
/**
 * Works out which history rows an item touches, reads them into the
 * Context, and prepares the updated rows for saving.
 *
 * Row kinds (all keyed by user ID + 8-byte keyed hash):
 *   URL          per user, one normalised URL, repeat count
 *   URL_ALL      user 0, one normalised URL with the users who posted it
 *   DOMAIN       per user, domain history ("has linked this before")
 *   SPREAD       per user, domain with the threads it appeared in
 *   LAYOUT_USER  per user, layout hash repeat count
 *   LAYOUT_ALL   user 0, layout hash with the users who used it
 *   DM           per user, recipients of new conversations
 *
 * Only non-allow-listed links create rows, which keeps the tables small.
 * Pure logic, used by Engine; storage is Data\CounterStore.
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

    /** Texts shorter than this get no SimHash; short replies collide too easily. */
    const FINGERPRINT_MIN_WORDS = 5;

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
        $unlisted = $context->unlistedLinks();
        $container = $draft->containerId
            ? $this->hasher->shortHash('container', $draft->contentType . ':' . $draft->containerId)
            : random_bytes(4);

        foreach ($unlisted as $link) {
            $urlWindow = $s->int('repeatUrlWindowHours') * 3600;
            $this->add($userId, self::KIND_URL, 'url', $link->url, $urlWindow);
            $this->add(0, self::KIND_URL_ALL, 'url', $link->url, $urlWindow, [$this->hasher->shortHash('user', $userId)]);
            $this->add($userId, self::KIND_DOMAIN, 'domain', $link->domain, $s->int('historyRetentionDays') * 86400);
            $this->add($userId, self::KIND_SPREAD, 'spread', $link->domain, $s->int('domainSpreadWindowHours') * 3600, [$container]);
        }

        if ($unlisted) {
            $layout = Fingerprint::layout($context->extract->authoredText, $context->extract->domains());
            $window = $s->int('structureWindowHours') * 3600;
            $this->add($userId, self::KIND_LAYOUT_USER, 'layout', $layout, $window);
            $this->add(0, self::KIND_LAYOUT_ALL, 'layout', $layout, $window, [$this->hasher->shortHash('user', $userId)]);
        }

        if ($draft->contentType === Draft::TYPE_CONVERSATION && $draft->recipientIds) {
            $members = [];
            foreach ($draft->recipientIds as $recipientId) {
                $members[] = $this->hasher->shortHash('user', $recipientId);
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
     * Fill the context's history fields from fetched rows and return the
     * updated user state. Updated rows are available from pendingRows().
     *
     * @param array $rows  Existing rows keyed by self::key().
     * @param array $state Current user state (Engine::STATE_DEFAULTS shape).
     */
    public function apply(Context $context, array $rows, array $state)
    {
        foreach ($this->entries as $key => $entry) {
            $old = isset($rows[$key]) ? $rows[$key] : null;
            $new = CounterWindow::record($old, $this->now, $entry['window'], $entry['members']);
            $this->pending[$key] = $new + [
                'user_id' => $entry['user_id'],
                'counter_hash' => $entry['hash'],
                'kind' => $entry['kind'],
            ];
            $this->readInto($context, $entry, $old, $new);
        }

        $context->hasLinkHistory = $state['link_items'] > 0;
        if ($context->links) {
            $state['link_items'] = min(65535, $state['link_items'] + 1);
        }

        $normalised = Fingerprint::normalise($context->extract->authoredText);
        if (Fingerprint::wordCount($normalised) >= self::FINGERPRINT_MIN_WORDS) {
            $window = $this->settings->int('nearDuplicateWindowHours') * 3600;
            $context->simhash = Fingerprint::simhash($normalised);
            $context->recentFingerprints = StateRing::recentFingerprints($state['fingerprints'], $this->now, $window);
            $state['fingerprints'] = StateRing::addFingerprint($state['fingerprints'], $this->now, $context->simhash);
        }

        return $state;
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

    // Internals

    private function add($userId, $kind, $label, $subject, $window, array $members = [])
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
                $context->knownDomains[$subject] = CounterWindow::isLive($old, $this->now, $entry['window']);
                break;
            case self::KIND_SPREAD:
                $context->domainThreads[$subject] = CounterWindow::memberCount($new['members']);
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
