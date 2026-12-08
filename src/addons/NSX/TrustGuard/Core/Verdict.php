<?php
/**
 * The outcome of one check, handed back to the XenForo service that is
 * saving the content.
 *
 * Created by Service\Checker::check(). The service reads shouldModerate()
 * (posts, threads, edits) or shouldBlock() (conversations, which have no
 * moderation queue), saves, then passes the verdict to Checker::commit()
 * which writes the pending history, log row and actions.
 */

namespace NSX\TrustGuard\Core;

class Verdict
{
    public $tier = 0;

    /** @var string[] Actions the tier calls for (ActionLadder constants). */
    public $actions = [];

    /** @var bool False in shadow mode or for exempt staff: nothing is applied. */
    public $enforced = false;

    public $itemScore = 0.0;
    public $userScore = 0.0;

    /** @var ScoreResult|null */
    public $result;

    /** @var array|null Data Checker::commit() writes after the content is saved. */
    public $pending;

    public function shouldModerate()
    {
        return $this->enforced && in_array(ActionLadder::MODERATE, $this->actions, true);
    }

    /**
     * Conversations cannot be queued, so a moderate decision blocks them.
     */
    public function shouldBlock()
    {
        return $this->shouldModerate();
    }

    public function wants($action)
    {
        return $this->enforced && in_array($action, $this->actions, true);
    }
}
