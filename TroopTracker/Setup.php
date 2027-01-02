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

    /**
     * The Tracker tab, TKIDs and trooper cards start on, and the two widgets are placed; each
     * shows nothing until the Tracker URL (and, for cards and widgets, the key) is set. TKIDs stay
     * off while a style still has the old hand-made TKID template edits, which would show every
     * TKID twice. This runs once, so a widget an admin removes later stays removed.
     */
    public function postInstall(array &$stateChanges): void
    {
        $this->switchOnForumFeatures();
    }

    public function postUpgrade($previousVersion, array &$stateChanges): void
    {
        // 1.3.0 added these options switched off
        if ($previousVersion && $previousVersion < 1030170) {
            $this->switchOnForumFeatures();
        }

        // Moves the built styles from the simple cache (1.3.0) to the registry now, so an
        // uninstall before anything reads them doesn't forget them
        \ObsidianSlicers\TroopTracker\Service\StyleBuilder::builtStyles();

        $this->rebuildTrackerStyles();

        // the Galactic Holidays styles, so a day's style is ready before the hourly cron runs
        \ObsidianSlicers\TroopTracker\Service\Holidays::buildStyles();
    }

    /**
     * Styles built by an older version keep its colours until they are built again, so an
     * upgrade rebuilds them, keeping the default-style choice of the last build. When the tracker
     * can't be reached the styles stay as they were and the admin builds them by hand.
     */
    private function rebuildTrackerStyles(): void
    {
        $builder = \ObsidianSlicers\TroopTracker\Service\StyleBuilder::class;

        if (!$builder::builtStyles() || !\ObsidianSlicers\TroopTracker\Service\TrackerApi::isConfigured()) {
            return;
        }

        $themes = (new \ObsidianSlicers\TroopTracker\Service\TrackerApi())->themes();

        if (!$themes) {
            \XF::logError('Troop Tracker: the tracker\'s themes could not be read during the upgrade,'
                . ' so the Troop Tracker styles were not rebuilt. Use Build forum styles.');

            return;
        }

        (new $builder())->build($themes, $builder::followsTrackerDefault());
    }

    public function uninstallStep1(): void
    {
        $this->schemaManager()->dropTable('xf_tt_tracker_cache');
    }

    private function switchOnForumFeatures(): void
    {
        $hasOldEdits = (new \ObsidianSlicers\TroopTracker\Service\OldTemplateEdits())->find()->count() > 0;

        \XF::repository('XF:Option')->updateOptions([
            'ttShowTrackerTab' => 1,
            'ttShowTrooperCards' => 1,
            'ttShowTrooperIds' => $hasOldEdits ? 0 : 1,
        ]);

        $this->placeWidget('tt_event_box', 'thread_view_sidebar', 'Troop');
        $this->placeWidget('tt_upcoming_troops', 'forum_list_sidebar', 'Upcoming troops');
    }

    /**
     * Adds the widget in that position, unless the forum already has one of its kind.
     */
    private function placeWidget(string $definitionId, string $position, string $title): void
    {
        $finder = \XF::finder('XF:Widget');
        $exists = $finder->whereOr([['definition_id', $definitionId], ['widget_key', $definitionId]])->total();

        if ($exists > 0) {
            return;
        }

        /** @var \XF\Entity\Widget $widget */
        $widget = \XF::em()->create('XF:Widget');
        $widget->widget_key = $definitionId;
        $widget->definition_id = $definitionId;
        $widget->positions = [$position => 5];
        $widget->options = [];

        $phrase = $widget->getMasterPhrase();
        $phrase->phrase_text = $title;
        $widget->addCascadedSave($phrase);
        $widget->save();
    }

    /**
     * Troop Tracker's answers for event boxes, trooper cards and the upcoming troops widget,
     * kept for a few minutes (see Service\TrackerApi).
     */
    private function createTrackerCacheTable(): void
    {
        $schema = $this->schemaManager();

        if ($schema->tableExists('xf_tt_tracker_cache')) {
            // an early 1.3.0 test install made the table without event_id
            if (!$schema->columnExists('xf_tt_tracker_cache', 'event_id')) {
                $schema->alterTable('xf_tt_tracker_cache', function (\XF\Db\Schema\Alter $table) {
                    $table->addColumn('event_id', 'int')->nullable();
                    $table->addKey('event_id');
                });
            }

            return;
        }

        $schema->createTable('xf_tt_tracker_cache', function (\XF\Db\Schema\Create $table) {
            $table->addColumn('cache_key', 'varbinary', 64)->primaryKey();
            $table->addColumn('data', 'mediumblob');
            $table->addColumn('expires_at', 'int');
            // the event an answer is about (0 for lists of events), so one event can be cleared
            $table->addColumn('event_id', 'int')->nullable();
            $table->addKey('expires_at');
            $table->addKey('event_id');
        });
    }
}
