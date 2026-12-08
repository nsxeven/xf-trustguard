<?php
/**
 * Class extension of XF\Service\Post\Editor (post edits).
 *
 * Only links the edit added are scored. A flagged edit to a reply sends the
 * post to the approval queue. A flagged edit to a thread's first post sends
 * the thread there instead; the thread is moderated in the same transaction
 * and before the edited post is saved, so the edit is never visible on its
 * own. If moderating the thread fails, the post itself is moderated.
 */

namespace NSX\TrustGuard\XF\Service\Post;

use NSX\TrustGuard\Service\Checker;
use NSX\TrustGuard\Service\DraftFactory;

class Editor extends XFCP_Editor
{
    protected function _save()
    {
        $post = $this->post;
        $checker = new Checker();
        $verdict = $post->isChanged('message') ? $checker->check(DraftFactory::edit($post), $post->User) : null;
        $moderate = $verdict && $verdict->shouldModerate();

        if (!$moderate) {
            $result = parent::_save();
            $checker->commit($verdict, 'post', $post->post_id);
            return $result;
        }

        $db = \XF::db();
        $db->beginTransaction();
        try {
            if ($post->isFirstPost()) {
                $this->nsxTgModerateThread($post);
            } elseif ($post->message_state === 'visible') {
                $post->message_state = 'moderated';
            }
            $result = parent::_save();
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }

        $checker->commit($verdict, 'post', $post->post_id);
        return $result;
    }

    /**
     * Moderate the thread of an edited first post; fall back to moderating
     * the post if the thread cannot be saved.
     */
    protected function nsxTgModerateThread(\XF\Entity\Post $post)
    {
        $thread = $post->Thread;
        try {
            if ($thread && $thread->discussion_state === 'visible') {
                $thread->discussion_state = 'moderated';
                $thread->save(true, false);
            }
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard could not moderate the thread; moderating the post instead: ');
            $post->message_state = 'moderated';
        }
    }
}
