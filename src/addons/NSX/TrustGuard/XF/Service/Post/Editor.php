<?php
/**
 * Class extension of XF\Service\Post\Editor (post edits).
 *
 * Only links the edit added are scored. A flagged edit to a reply sends the
 * post to the approval queue; a flagged edit to a thread's first post sends
 * the thread there instead, since a moderated first post inside a visible
 * thread would look broken.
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
        $verdict = $post->isChanged('message') ? $checker->check(DraftFactory::edit($post)) : null;
        $moderate = $verdict && $verdict->shouldModerate();

        if ($moderate && !$post->isFirstPost() && $post->message_state === 'visible') {
            $post->message_state = 'moderated';
        }

        $result = parent::_save();

        if ($moderate && $post->isFirstPost()) {
            $thread = $post->Thread;
            if ($thread && $thread->discussion_state === 'visible') {
                $thread->discussion_state = 'moderated';
                $thread->save();
            }
        }
        $checker->commit($verdict, 'post', $post->post_id);
        return $result;
    }
}
