<?php
/**
 * Class extension of XF\Service\Thread\Replier (new replies).
 *
 * Runs the TrustGuard check for every member, whatever their message count,
 * just before the reply is saved, and sends the reply to the approval queue
 * when the verdict asks for it in enforce mode.
 */

namespace NSX\TrustGuard\XF\Service\Thread;

use NSX\TrustGuard\Service\Checker;
use NSX\TrustGuard\Service\DraftFactory;

class Replier extends XFCP_Replier
{
    protected function _save()
    {
        $checker = new Checker();
        $verdict = $checker->check(DraftFactory::reply($this->thread, $this->post), $this->post->User);
        if ($verdict && $verdict->shouldModerate() && $this->post->message_state === 'visible') {
            $this->post->message_state = 'moderated';
        }

        $post = parent::_save();

        $checker->commit($verdict, 'post', $this->post->post_id);
        return $post;
    }
}
