<?php
/**
 * Class extension of XF\Service\Thread\Creator (new threads).
 *
 * Checks the first post before the thread is saved. When the verdict asks
 * for moderation in enforce mode, the whole thread goes to the approval
 * queue, the same way XenForo moderates a thread itself.
 */

namespace NSX\TrustGuard\XF\Service\Thread;

use NSX\TrustGuard\Service\Checker;
use NSX\TrustGuard\Service\DraftFactory;

class Creator extends XFCP_Creator
{
    protected function _save()
    {
        $checker = new Checker();
        $verdict = $checker->check(DraftFactory::newThread($this->thread, $this->post), $this->thread->User);
        if ($verdict && $verdict->shouldModerate() && $this->thread->discussion_state === 'visible') {
            $this->thread->discussion_state = 'moderated';
        }

        $thread = parent::_save();

        $checker->commit($verdict, 'thread', $this->thread->thread_id);
        return $thread;
    }
}
