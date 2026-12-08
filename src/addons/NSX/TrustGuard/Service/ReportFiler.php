<?php
/**
 * Files one TrustGuard report into XenForo's report queue.
 *
 * The report is created with XenForo's own report service, as the reporter
 * account chosen in the options, so moderators handle it like any member
 * report. Limits, in this order:
 *   - another open report on this member's content: skipped
 *   - one report per member per "reportCooldownHours" (claimed atomically)
 *   - the hourly report budget ("reportsPerHour"), reserved atomically with
 *     Data\Stats::reserve(); over it, items are only logged and the review
 *     page shows a banner
 * Claims and reservations are given back when the report is not filed.
 *
 * The reporter account is checked before each report (Data\ReporterAccount:
 * exists, valid, not banned, may report) and must be allowed to report this
 * item. When it is not, or XenForo refuses the report, the item stays
 * log-only (fail-open), the hourly "report_failed" count goes up and the
 * review page shows a warning.
 * A second report on the same content is added to the open report by
 * XenForo's report service. Called by Service\ActionRunner in enforce mode.
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Core\ReportMessage;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Data\ReporterAccount;
use NSX\TrustGuard\Data\Stats;
use NSX\TrustGuard\Data\UserStateStore;
use NSX\TrustGuard\Signal\Registry;
use XF\Entity\User;

class ReportFiler
{
    private $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * @param string[] $otherDone Plain names of other actions already applied.
     * @return string 'filed', 'budget', 'open', 'cooldown', 'no_reporter',
     *                'bad_reporter', 'refused' or 'no_content'.
     */
    public function file(Verdict $verdict, User $user, $contentType, $contentId, array $otherDone)
    {
        $username = $this->settings->string('reporterUsername');
        if (trim($username) === '') {
            return 'no_reporter';
        }
        list($reporter) = ReporterAccount::find($username);
        if (!$reporter) {
            $this->countFailure();
            return 'bad_reporter';
        }
        $content = $this->reportableContent($contentType, $contentId);
        if (!$content) {
            return 'no_content';
        }
        if (!$this->reporterMayReport($reporter, $content)) {
            $this->countFailure();
            return 'refused';
        }

        if ($this->hasOtherOpenReport($user->user_id, $content)) {
            return 'open';
        }
        $states = new UserStateStore();
        if (!$states->claimReport($user->user_id, \XF::$time, $this->settings->int('reportCooldownHours') * 3600)) {
            return 'cooldown';
        }
        $stats = new Stats();
        if (!$stats->reserve('reported', \XF::$time, $this->settings->int('reportsPerHour'))) {
            $states->unclaimReport($user->user_id, \XF::$time);
            $stats->bump('budget', \XF::$time);
            return 'budget';
        }

        try {
            $message = ReportMessage::build(
                $verdict,
                Registry::labels(),
                $otherDone,
                \XF::app()->router('admin')->buildLink('canonical:trustguard')
            );
            \XF::asVisitor($reporter, function () use ($content, $message) {
                /** @var \XF\Service\Report\Creator $creator */
                $creator = \XF::service('XF:Report\Creator', $content->getEntityContentType(), $content);
                $creator->setMessage($message);
                if (!$creator->validate($errors)) {
                    throw new \RuntimeException('Report not accepted: ' . implode('; ', array_map('strval', (array) $errors)));
                }
                $creator->save();
                $creator->sendNotifications();
            });
        } catch (\Throwable $e) {
            $stats->release('reported', \XF::$time);
            $states->unclaimReport($user->user_id, \XF::$time);
            $this->countFailure();
            throw $e;
        }
        return 'filed';
    }

    /**
     * Whether XenForo lets the reporter account report this item (it may not
     * see a conversation it is not part of, for example). True when the
     * content has no canReport() check.
     */
    private function reporterMayReport(User $reporter, $content)
    {
        if (!method_exists($content, 'canReport')) {
            return true;
        }
        $allowed = true;
        \XF::asVisitor($reporter, function () use ($content, &$allowed) {
            $allowed = (bool) $content->canReport();
        });
        return $allowed;
    }

    /**
     * Count a report that could not be filed, for the review page warning.
     */
    private function countFailure()
    {
        try {
            (new Stats())->bump(Stats::REPORT_FAILED, \XF::$time);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard could not count a failed report: ');
        }
    }

    /**
     * The entity a moderator would report: the post, or the first post of a
     * new thread, or the conversation message.
     */
    private function reportableContent($contentType, $contentId)
    {
        $em = \XF::em();
        switch ($contentType) {
            case 'post':
                return $em->find('XF:Post', $contentId);
            case 'thread':
                $thread = $em->find('XF:Thread', $contentId);
                return $thread ? $thread->FirstPost : null;
            case 'conversation':
                $conversation = $em->find('XF:ConversationMaster', $contentId);
                return $conversation ? $conversation->FirstMessage : null;
            case 'conversation_message':
                return $em->find('XF:ConversationMessage', $contentId);
        }
        return null;
    }

    /**
     * An open or assigned report on other content by this member.
     */
    private function hasOtherOpenReport($userId, $content)
    {
        return (bool) \XF::db()->fetchOne(
            "SELECT report_id FROM xf_report WHERE content_user_id = ? AND report_state IN ('open', 'assigned')"
            . ' AND NOT (content_type = ? AND content_id = ?) LIMIT 1',
            [(int) $userId, $content->getEntityContentType(), (int) $content->getEntityId()]
        );
    }
}
