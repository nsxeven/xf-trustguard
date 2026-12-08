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
     * @param int[] $recipientIds
     */
    public static function newConversation($message, array $recipientIds)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_CONVERSATION;
        $draft->message = (string) $message;
        $draft->recipientIds = array_values(array_unique(array_map('intval', $recipientIds)));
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
