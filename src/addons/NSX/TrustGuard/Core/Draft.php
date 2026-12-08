<?php
/**
 * A submitted item as TrustGuard sees it, before scoring.
 *
 * Built by Service\DraftFactory from the XenForo service that is saving the
 * content. Plain data, no XenForo types.
 */

namespace NSX\TrustGuard\Core;

class Draft
{
    const TYPE_POST = 'post';
    const TYPE_THREAD = 'thread';
    const TYPE_CONVERSATION = 'conversation';
    const TYPE_CONVERSATION_MESSAGE = 'conversation_message';

    public $contentType = self::TYPE_POST;

    /** @var string BBCode as submitted. */
    public $message = '';

    /** @var string|null Previous BBCode for edits; null for new content. */
    public $previousMessage;

    /** @var int Thread or conversation ID; 0 while it is being created. */
    public $containerId = 0;

    public $nodeId = 0;
    public $isOwnThread = false;

    /** @var int Original post date, for edits. */
    public $contentDate = 0;

    /** @var int Poster's user ID, used to check that a quote is someone else's post. */
    public $authorId = 0;

    /** @var int[] Recipient user IDs of a new conversation. */
    public $recipientIds = [];

    /** @var bool Every recipient is a staff member (moderator or administrator). */
    public $toStaffOnly = false;

    public function isEdit()
    {
        return $this->previousMessage !== null;
    }

    public function isConversation()
    {
        return $this->contentType === self::TYPE_CONVERSATION
            || $this->contentType === self::TYPE_CONVERSATION_MESSAGE;
    }
}
