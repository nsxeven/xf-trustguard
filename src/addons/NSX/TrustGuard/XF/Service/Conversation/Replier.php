<?php
/**
 * Class extension of XF\Service\Conversation\Replier (replies inside an
 * existing conversation). Same refusal behaviour as the Creator extension;
 * only replies that carry external links are scored.
 */

namespace NSX\TrustGuard\XF\Service\Conversation;

use NSX\TrustGuard\Service\Checker;
use NSX\TrustGuard\Service\DraftFactory;

class Replier extends XFCP_Replier
{
    /** @var Checker|null */
    protected $nsxTgChecker;

    /** @var \NSX\TrustGuard\Core\Verdict|null */
    protected $nsxTgVerdict;

    protected function _validate()
    {
        $errors = parent::_validate();
        if ($errors || !isset($this->message) || !$this->message instanceof \XF\Entity\ConversationMessage) {
            return $errors;
        }

        $this->nsxTgChecker = new Checker();
        $this->nsxTgVerdict = $this->nsxTgChecker->check(
            DraftFactory::conversationReply($this->conversation->conversation_id, $this->message->message)
        );
        if ($this->nsxTgVerdict && $this->nsxTgVerdict->shouldBlock()) {
            $this->nsxTgChecker->commit($this->nsxTgVerdict, 'conversation_message', 0);
            $this->nsxTgVerdict = null;
            $errors[] = \XF::phrase('nsx_tg_message_not_sent');
        }
        return $errors;
    }

    protected function _save()
    {
        $result = parent::_save();
        if ($this->nsxTgChecker && $this->nsxTgVerdict) {
            $this->nsxTgChecker->commit($this->nsxTgVerdict, 'conversation_message', $this->message->message_id);
        }
        return $result;
    }
}
