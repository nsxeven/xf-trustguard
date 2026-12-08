<?php
/**
 * Class extension of XF\Service\Conversation\Creator (new conversations).
 *
 * Conversations have no approval queue, so in enforce mode a flagged
 * conversation is refused with a neutral message that reveals nothing about
 * scores or signals. A conversation without links whose recipients are all
 * staff is never refused. History and the log are written after the save,
 * or straight away when the conversation is refused.
 */

namespace NSX\TrustGuard\XF\Service\Conversation;

use NSX\TrustGuard\Service\DraftFactory;

class Creator extends XFCP_Creator
{
    use ConversationCheck;

    protected function _validate()
    {
        $errors = parent::_validate();
        if ($errors) {
            return $errors;
        }

        $error = $this->nsxTgCheck($this->nsxTgDraft(), 'conversation');
        if ($error) {
            $errors[] = $error;
        }
        return $errors;
    }

    protected function _save()
    {
        $result = parent::_save();
        $this->nsxTgCommit('conversation', $this->conversation->conversation_id);
        return $result;
    }

    /**
     * @return \NSX\TrustGuard\Core\Draft|null
     */
    private function nsxTgDraft()
    {
        $text = $this->nsxTgMessageText();
        if ($text === null) {
            return null;
        }
        if (!isset($this->recipients) || !is_array($this->recipients)) {
            $this->nsxTgReportMissing('recipients');
            return null;
        }
        $recipients = [];
        foreach ($this->recipients as $recipient) {
            if ($recipient instanceof \XF\Entity\User) {
                $recipients[] = $recipient;
            }
        }
        return DraftFactory::newConversation($text, $recipients);
    }
}
