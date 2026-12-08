<?php
/**
 * In-memory stand-in for XenForo's database adapter, for store tests.
 *
 * Understands only the statements Data\Stats and Data\UserStateStore send
 * (hourly stat rows and user state rows), keeps every call in $log, and
 * applies writes to a pending copy that commit() keeps and rollback()
 * throws away, the way one InnoDB transaction would. Each statement runs
 * whole before the next one starts, as a single SQL statement does on the
 * server, so tests can interleave several "requests" statement by
 * statement. failOn() makes the next matching statement throw.
 */

namespace NSX\TrustGuard\Tests\Support;

class FakeDb
{
    /** @var string[] Every call: 'begin', 'commit', 'rollback' or the SQL. */
    public $log = [];

    /** @var array Committed rows: 'stat' => [hour|bucket => hits], 'state' => [user_id => row]. */
    public $tables = ['stat' => [], 'state' => []];

    /** @var array|null Working copy while a transaction is open. */
    private $pending;

    private $depth = 0;
    private $failPattern;

    public function failOn($pattern)
    {
        $this->failPattern = $pattern;
    }

    public function beginTransaction()
    {
        $this->log[] = 'begin';
        if ($this->depth++ === 0) {
            $this->pending = $this->tables;
        }
    }

    public function commit()
    {
        $this->log[] = 'commit';
        if (--$this->depth === 0) {
            $this->tables = $this->pending;
            $this->pending = null;
        }
    }

    public function rollback()
    {
        $this->log[] = 'rollback';
        $this->depth = 0;
        $this->pending = null;
    }

    public function inTransaction()
    {
        return $this->depth > 0;
    }

    public function query($sql, $params = [])
    {
        $params = array_values((array) $params);
        $this->record($sql);
        $data = &$this->data();
        $affected = 0;

        if (preg_match('/^INSERT IGNORE INTO xf_nsx_tg_stat .* VALUES \(\?, \?, (\d)\)$/', $sql, $m)) {
            $key = $params[0] . '|' . $params[1];
            if (!isset($data['stat'][$key])) {
                $data['stat'][$key] = (int) $m[1];
                $affected = 1;
            }
        } elseif (strpos($sql, 'INSERT INTO xf_nsx_tg_stat') === 0) {
            $key = $params[0] . '|' . $params[1];
            $data['stat'][$key] = (isset($data['stat'][$key]) ? $data['stat'][$key] : 0) + 1;
            $affected = 1;
        } elseif (strpos($sql, 'UPDATE xf_nsx_tg_stat SET hits = hits + 1') === 0) {
            $key = $params[0] . '|' . $params[1];
            if (isset($data['stat'][$key]) && $data['stat'][$key] < $params[2]) {
                $data['stat'][$key]++;
                $affected = 1;
            }
        } elseif (strpos($sql, 'UPDATE xf_nsx_tg_stat SET hits = hits - 1') === 0) {
            $key = $params[0] . '|' . $params[1];
            if (isset($data['stat'][$key]) && $data['stat'][$key] > 0) {
                $data['stat'][$key]--;
                $affected = 1;
            }
        } elseif (strpos($sql, 'INSERT IGNORE INTO xf_nsx_tg_user_state') === 0) {
            if (!isset($data['state'][$params[0]])) {
                $data['state'][$params[0]] = ['user_id' => $params[0]];
                $affected = 1;
            }
        } else {
            throw new \LogicException('FakeDb does not understand: ' . $sql);
        }
        return new FakeStatement($affected);
    }

    public function fetchOne($sql, $params = [])
    {
        $params = array_values((array) $params);
        $this->record($sql);
        $data = $this->data();
        $key = $params[0] . '|' . $params[1];
        return isset($data['stat'][$key]) ? $data['stat'][$key] : false;
    }

    public function fetchRow($sql, $params = [])
    {
        $params = array_values((array) $params);
        $this->record($sql);
        $data = $this->data();
        return isset($data['state'][$params[0]]) ? $data['state'][$params[0]] : false;
    }

    public function update($table, array $values, $where, $params = [])
    {
        $params = array_values((array) $params);
        $this->record("UPDATE $table");
        $data = &$this->data();
        $data['state'][$params[0]] = $values + ['user_id' => $params[0]];
        return 1;
    }

    /**
     * Calls that were SQL statements, without transaction markers.
     */
    public function statements()
    {
        return array_values(array_diff($this->log, ['begin', 'commit', 'rollback']));
    }

    private function record($sql)
    {
        $this->log[] = $sql;
        if ($this->failPattern !== null && preg_match($this->failPattern, $sql)) {
            $this->failPattern = null;
            throw new \RuntimeException('FakeDb: forced failure on ' . $sql);
        }
    }

    private function &data()
    {
        if ($this->depth > 0) {
            return $this->pending;
        }
        return $this->tables;
    }
}
