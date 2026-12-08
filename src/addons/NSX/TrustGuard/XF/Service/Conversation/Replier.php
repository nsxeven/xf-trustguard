<?php
/**
 * Class extension of XF\Service\Conversation\Replier (replies inside an
 * existing conversation). Same refusal behaviour as the Creator extension;
 * only replies that carry external links are scored.
 */

namespace NSX\TrustGuard\XF\Service\Conversation;

use NSX\TrustGuard\Service\DraftFactory;

class Replier extends XFCP_Replier
{
    use ConversationCheck;

    protected function _validate()
    {
        $errors = parent::_validate();
        if ($errors) {
            return $errors;
        }

        $text = $this->nsxTgMessageText();
        $draft = ($text !== null && isset($this->conversation))
            ? DraftFactory::conversationReply($this->conversation->conversation_id, $text)
            : null;
        $error = $this->nsxTgCheck($draft, 'conversation_message');
        if ($error) {
            $errors[] = $error;
        }
        return $errors;
    }

    protected function _save()
    {
        $result = parent::_save();
        $this->nsxTgCommit('conversation_message', $this->message->message_id);
        return $result;
    }
}
