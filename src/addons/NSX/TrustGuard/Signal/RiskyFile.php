<?php
/**
 * Signal: links straight to executables or archives.
 *
 * Executable extensions count on any host. Archive extensions count only on
 * hosts outside the allow list, since game files on known file hosts are
 * normal on a game forum.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class RiskyFile implements SignalInterface
{
    public function id()
    {
        return 'risky_file';
    }

    public function label()
    {
        return 'Executable or archive link';
    }

    public function group()
    {
        return self::GROUP_CONTENT;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $lists = $context->lists;
        $found = [];

        foreach ($context->links as $link) {
            if ($lists->isExecutable($link)) {
                $found['executable .' . $link->extension] = $s->float('executablePoints');
            } elseif ($lists->isArchive($link) && !$lists->isAllowed($link)) {
                $found['archive .' . $link->extension] = $s->float('archivePoints');
            }
        }

        $points = min(array_sum($found), $s->float('riskyFileCap'));
        return $points > 0 ? new Hit($points, ucfirst(implode(', ', array_keys($found)))) : null;
    }
}
