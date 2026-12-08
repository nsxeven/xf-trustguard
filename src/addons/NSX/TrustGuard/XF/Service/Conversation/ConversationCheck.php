<?php
/**
 * Shared TrustGuard steps for the two conversation service extensions.
 *
 * Reads the message and recipients from the service's protected properties.
 * If a XenForo version names them differently, the check is skipped and one
 * error per request is written to the server error log, instead of silently
 * scoring an empty message.
 */

namespace NSX\TrustGuard\XF\Service\Conversation;

use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Service\Checker;

trait ConversationCheck
{
    /** @var Checker|null */
    protected $nsxTgChecker;

    /** @var Verdict|null */
    protected $nsxTgVerdict;

    /** @var bool[] Missing-property errors already logged in this request. */
    protected static $nsxTgMissingLogged = [];

    /**
     * Run the check; returns the error to show when the message is refused.
     *
     * @return \XF\Phrase|null
     */
    protected function nsxTgCheck(?Draft $draft, $contentType)
    {
        if (!$draft) {
            return null;
        }
        $this->nsxTgChecker = new Checker();
        $this->nsxTgVerdict = $this->nsxTgChecker->check($draft);
        if ($this->nsxTgVerdict && $this->nsxTgVerdict->shouldBlock()) {
            $this->nsxTgChecker->commit($this->nsxTgVerdict, $contentType, 0);
            $this->nsxTgVerdict = null;
            return \XF::phrase('nsx_tg_message_not_sent');
        }
        return null;
    }

    protected function nsxTgCommit($contentType, $contentId)
    {
        if ($this->nsxTgChecker && $this->nsxTgVerdict) {
            $this->nsxTgChecker->commit($this->nsxTgVerdict, $contentType, $contentId);
        }
    }

    /**
     * Message text of the service, or null (with one logged error) when the
     * expected property is missing.
     */
    protected function nsxTgMessageText()
    {
        if (isset($this->message) && $this->message instanceof \XF\Entity\ConversationMessage) {
            return (string) $this->message->message;
        }
        $this->nsxTgReportMissing('message');
        return null;
    }

    protected function nsxTgReportMissing($property)
    {
        $key = get_class($this) . '::' . $property;
        if (empty(self::$nsxTgMissingLogged[$key])) {
            self::$nsxTgMissingLogged[$key] = true;
            \XF::logError(sprintf(
                'TrustGuard skipped a conversation check: %s has no usable $%s property. See VERIFY.md.',
                get_parent_class($this),
                $property
            ));
        }
    }
}
