<?php
/**
 * The one database transaction a check writes in.
 *
 * Service\Checker::commit() owns it: run() begins the transaction, runs the
 * writes, commits, and rolls everything back if any write throws. Stores
 * that must run inside it (Data\UserStateStore::applyDelta()) call
 * assertOpen() and never begin, commit or roll back themselves, so the
 * result does not depend on how the XenForo adapter nests transactions.
 *
 * run() refuses to nest: a second run() while one is open is a bug.
 */

namespace NSX\TrustGuard\Data;

class WriteTransaction
{
    /** @var bool */
    private static $open = false;

    /**
     * Run $writes in one transaction and return what it returns.
     *
     * @param \XF\Db\AbstractAdapter $db
     * @throws \Throwable Whatever $writes threw, after the rollback.
     */
    public static function run($db, callable $writes)
    {
        if (self::$open) {
            throw new \LogicException('TrustGuard write transaction is already open.');
        }
        $db->beginTransaction();
        self::$open = true;
        try {
            $result = $writes();
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        } finally {
            self::$open = false;
        }
    }

    /**
     * Throw unless the caller runs inside run().
     *
     * @param string $caller Name for the error message.
     */
    public static function assertOpen($caller)
    {
        if (!self::$open) {
            throw new \LogicException($caller . ' must run inside Data\WriteTransaction::run().');
        }
    }

    public static function isOpen()
    {
        return self::$open;
    }
}
