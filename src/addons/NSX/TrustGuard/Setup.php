<?php
/**
 * Install, upgrade and uninstall steps.
 *
 * Install creates five small tables and the per-install HMAC secret.
 * Uninstall drops the tables, the secret and TrustGuard's registry keys.
 * Quarantine group memberships added by TrustGuard are left in place on
 * uninstall so staff can review them (they are listed under the
 * "nsxTgQuarantine" user group change key).
 */

namespace NSX\TrustGuard;

use NSX\TrustGuard\Cron\Prune;
use NSX\TrustGuard\Data\Secret;
use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Create;

class Setup extends AbstractSetup
{
    use StepRunnerInstallTrait;
    use StepRunnerUpgradeTrait;
    use StepRunnerUninstallTrait;

    // Install

    public function installStep1()
    {
        $schema = $this->schemaManager();
        foreach ($this->getTables() as $name => $definition) {
            $schema->createTable($name, $definition);
        }
    }

    public function installStep2()
    {
        Secret::create();
    }

    // Uninstall

    public function uninstallStep1()
    {
        $schema = $this->schemaManager();
        foreach (array_keys($this->getTables()) as $name) {
            $schema->dropTable($name);
        }
    }

    public function uninstallStep2()
    {
        Secret::delete();
        \XF::registry()->delete(Prune::HEIGHTENED_SINCE_KEY);
    }

    // Tables

    protected function getTables()
    {
        return [
            'xf_nsx_tg_user_state' => function (Create $table) {
                $table->addColumn('user_id', 'int');
                $table->addColumn('score', 'float')->setDefault(0);
                $table->addColumn('score_date', 'int')->setDefault(0);
                $table->addColumn('hold_links_until', 'int')->setDefault(0);
                $table->addColumn('last_alert_date', 'int')->setDefault(0);
                $table->addColumn('dampen_until', 'int')->setDefault(0);
                $table->addColumn('contained_at', 'int')->setDefault(0);
                $table->addColumn('rate_limit_until', 'int')->setDefault(0);
                $table->addColumn('last_link_at', 'int')->setDefault(0);
                $table->addColumn('last_report_at', 'int')->setDefault(0);
                $table->addColumn('fingerprints', 'varbinary', 240)->setDefault('');
                $table->addColumn('countries', 'varbinary', 80)->setDefault('');
                $table->addColumn('link_items', 'smallint')->setDefault(0);
                $table->addColumn('last_seen', 'int')->setDefault(0);
                $table->addPrimaryKey('user_id');
                $table->addKey('last_seen');
            },
            'xf_nsx_tg_counter' => function (Create $table) {
                $table->addColumn('user_id', 'int');
                $table->addColumn('counter_hash', 'binary', 8);
                $table->addColumn('kind', 'tinyint');
                $table->addColumn('hits', 'smallint')->setDefault(0);
                $table->addColumn('members', 'varbinary', 128)->setDefault('');
                $table->addColumn('first_seen', 'int');
                $table->addColumn('last_seen', 'int');
                $table->addPrimaryKey(['user_id', 'counter_hash']);
                $table->addKey(['kind', 'last_seen']);
            },
            'xf_nsx_tg_stat' => function (Create $table) {
                $table->addColumn('stat_hour', 'int');
                $table->addColumn('bucket', 'varbinary', 16);
                $table->addColumn('hits', 'int')->setDefault(0);
                $table->addPrimaryKey(['stat_hour', 'bucket']);
            },
            'xf_nsx_tg_erase' => function (Create $table) {
                $table->addColumn('user_id', 'int');
                $table->addColumn('queued_at', 'int');
                $table->addPrimaryKey('user_id');
                $table->addKey('queued_at');
            },
            'xf_nsx_tg_event' => function (Create $table) {
                $table->addColumn('event_id', 'int')->autoIncrement();
                $table->addColumn('user_id', 'int');
                $table->addColumn('content_type', 'varbinary', 25);
                $table->addColumn('content_id', 'int')->setDefault(0);
                $table->addColumn('event_date', 'int');
                $table->addColumn('item_score', 'float')->setDefault(0);
                $table->addColumn('user_score', 'float')->setDefault(0);
                $table->addColumn('tier', 'tinyint')->setDefault(0);
                $table->addColumn('actions', 'varbinary', 100)->setDefault('');
                $table->addColumn('applied', 'varbinary', 100)->setDefault('');
                $table->addColumn('enforced', 'tinyint')->setDefault(0);
                $table->addColumn('preset', 'varbinary', 20)->setDefault('');
                $table->addColumn('signals', 'blob');
                $table->addColumn('review_state', 'tinyint')->setDefault(0);
                $table->addColumn('reviewed_by', 'int')->setDefault(0);
                $table->addColumn('reviewed_date', 'int')->setDefault(0);
                $table->addKey(['user_id', 'event_date']);
                $table->addKey('event_date');
                $table->addKey(['tier', 'event_date']);
                $table->addKey(['review_state', 'tier', 'event_date']);
            },
        ];
    }
}
