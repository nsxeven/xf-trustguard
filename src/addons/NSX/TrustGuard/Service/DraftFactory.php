<?php
/**
 * Turns the XenForo entities being saved into a Core\Draft.
 *
 * Called by the service extensions in XF/Service/. Keeps all knowledge of
 * XenForo entity fields in one place.
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Core\Draft;

class DraftFactory
{
    public static function reply(\XF\Entity\Thread $thread, \XF\Entity\Post $post)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_POST;
        $draft->message = (string) $post->message;
        $draft->containerId = (int) $thread->thread_id;
        $draft->nodeId = (int) $thread->node_id;
        $draft->isOwnThread = (int) $thread->user_id === (int) $post->user_id;
        return $draft;
    }

    public static function newThread(\XF\Entity\Thread $thread, \XF\Entity\Post $post)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_THREAD;
        $draft->message = (string) $post->message;
        $draft->nodeId = (int) $thread->node_id;
        return $draft;
    }

    public static function edit(\XF\Entity\Post $post)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_POST;
        $draft->message = (string) $post->message;
        $draft->previousMessage = (string) $post->getExistingValue('message');
        $draft->containerId = (int) $post->thread_id;
        $draft->contentDate = (int) $post->post_date;
        $thread = $post->Thread;
        if ($thread) {
            $draft->nodeId = (int) $thread->node_id;
            $draft->isOwnThread = (int) $thread->user_id === (int) $post->user_id;
        }
        return $draft;
    }

    /**
     * @param \XF\Entity\User[] $recipients
     */
    public static function newConversation($message, array $recipients)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_CONVERSATION;
        $draft->message = (string) $message;
        $staffOnly = (bool) $recipients;
        foreach ($recipients as $recipient) {
            $draft->recipientIds[] = (int) $recipient->user_id;
            $staffOnly = $staffOnly && $recipient->is_staff;
        }
        $draft->recipientIds = array_values(array_unique($draft->recipientIds));
        $draft->toStaffOnly = $staffOnly;
        return $draft;
    }

    public static function conversationReply($conversationId, $message)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_CONVERSATION_MESSAGE;
        $draft->message = (string) $message;
        $draft->containerId = (int) $conversationId;
        return $draft;
    }
}
