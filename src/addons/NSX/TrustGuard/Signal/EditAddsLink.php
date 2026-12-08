<?php
/**
 * Signal: an edit adds a new external link.
 *
 * Old posts are trusted and indexed, and edits get far less attention than
 * new posts, so adding a link later is a known trick. Only links that were
 * not in the previous version and are not allow-listed count. Points double
 * when the post is older than "editLinkOldPostDays".
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class EditAddsLink implements SignalInterface
{
    public function id()
    {
        return 'edit_adds_link';
    }

    public function label()
    {
        return 'Edit added a link';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        if (!$context->isEdit || !$context->unlistedLinks()) {
            return null;
        }
        $s = $context->settings;
        $points = $s->float('editLinkPoints');
        $reason = 'Edit added a link';

        $ageDays = $context->contentDate > 0 ? ($context->now - $context->contentDate) / 86400 : 0;
        if ($ageDays > $s->int('editLinkOldPostDays')) {
            $points *= 2;
            $reason .= sprintf(' to a %d-day-old post', $ageDays);
        }

        $points = min($points, $s->float('editLinkCap'));
        return $points > 0 ? new Hit($points, $reason) : null;
    }
}
