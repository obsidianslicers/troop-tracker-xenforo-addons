<?php

namespace ObsidianSlicers\TroopTracker;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;

class Setup extends AbstractSetup
{
    use StepRunnerInstallTrait;
    use StepRunnerUpgradeTrait;
    use StepRunnerUninstallTrait;

    /**
     * Class extensions dropped in 1.2.1. Upgrading clears any leftover
     * registrations so the old files are no longer loaded.
     */
    private const RETIRED_EXTENSIONS = [
        'ObsidianSlicers\TroopTracker\XF\Entity\User',
        'ObsidianSlicers\TroopTracker\XF\Pub\Controller\Attachment',
    ];

    public function installStep1(): void
    {
        $this->createTrackerCacheTable();
    }

    public function upgrade1020170Step1(): void
    {
        $placeholders = implode(', ', array_fill(0, count(self::RETIRED_EXTENSIONS), '?'));
        $this->db()->delete(
            'xf_class_extension',
            "to_class IN ($placeholders)",
            self::RETIRED_EXTENSIONS
        );

        \XF::repository('XF:ClassExtension')->rebuildExtensionCache();
    }

    public function upgrade1030070Step1(): void
    {
        $this->createTrackerCacheTable();
    }

    public function uninstallStep1(): void
    {
        $this->schemaManager()->dropTable('xf_tt_tracker_cache');
    }

    /**
     * Troop Tracker's answers for event boxes, trooper cards and the upcoming troops widget,
     * kept for a few minutes (see Service\TrackerApi).
     */
    private function createTrackerCacheTable(): void
    {
        $schema = $this->schemaManager();

        if ($schema->tableExists('xf_tt_tracker_cache')) {
            return;
        }

        $schema->createTable('xf_tt_tracker_cache', function (\XF\Db\Schema\Create $table) {
            $table->addColumn('cache_key', 'varbinary', 64)->primaryKey();
            $table->addColumn('data', 'mediumblob');
            $table->addColumn('expires_at', 'int');
            $table->addKey('expires_at');
        });
    }
}
