<?php
/**
 * Class extension of XF\Service\Conversation\Creator (new conversations).
 *
 * Conversations have no approval queue, so in enforce mode a flagged
 * conversation is refused with a neutral message that reveals nothing about
 * scores or signals. The check runs in _validate(); history and the log are
 * written after the save, or straight away when the conversation is refused.
 */

namespace NSX\TrustGuard\XF\Service\Conversation;

use NSX\TrustGuard\Service\Checker;
use NSX\TrustGuard\Service\DraftFactory;

class Creator extends XFCP_Creator
{
    /** @var Checker|null */
    protected $nsxTgChecker;

    /** @var \NSX\TrustGuard\Core\Verdict|null */
    protected $nsxTgVerdict;

    protected function _validate()
    {
        $errors = parent::_validate();
        if ($errors) {
            return $errors;
        }

        $this->nsxTgChecker = new Checker();
        $this->nsxTgVerdict = $this->nsxTgChecker->check(
            DraftFactory::newConversation($this->nsxTgMessageText(), $this->nsxTgRecipientIds())
        );
        if ($this->nsxTgVerdict && $this->nsxTgVerdict->shouldBlock()) {
            $this->nsxTgChecker->commit($this->nsxTgVerdict, 'conversation', 0);
            $this->nsxTgVerdict = null;
            $errors[] = \XF::phrase('nsx_tg_message_not_sent');
        }
        return $errors;
    }

    protected function _save()
    {
        $result = parent::_save();
        if ($this->nsxTgChecker && $this->nsxTgVerdict) {
            $this->nsxTgChecker->commit($this->nsxTgVerdict, 'conversation', $this->conversation->conversation_id);
        }
        return $result;
    }

    private function nsxTgMessageText()
    {
        return (isset($this->message) && $this->message instanceof \XF\Entity\ConversationMessage)
            ? (string) $this->message->message
            : '';
    }

    /**
     * @return int[]
     */
    private function nsxTgRecipientIds()
    {
        $ids = [];
        if (isset($this->recipients) && is_array($this->recipients)) {
            foreach ($this->recipients as $key => $recipient) {
                $ids[] = is_object($recipient) ? (int) $recipient->user_id : (int) $key;
            }
        }
        return $ids;
    }
}
