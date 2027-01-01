<?php

namespace ObsidianSlicers\TroopTracker\Admin\Controller;

use ObsidianSlicers\TroopTracker\Service\OldTemplateEdits;
use ObsidianSlicers\TroopTracker\Service\StyleBuilder;
use ObsidianSlicers\TroopTracker\Service\TrackerApi;
use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

/**
 * Troop Tracker > Dashboard: every setting of the add-on in one place, whether the forum can
 * reach the tracker, which features are on, the widgets and styles, and the tracker cache.
 */
class Dashboard extends AbstractController
{
    private const WIDGETS = ['tt_event_box', 'tt_upcoming_troops'];

    protected function preDispatchController($action, ParameterBag $params)
    {
        $this->assertAdminPermission('option');
    }

    public function actionIndex()
    {
        $group = $this->em()->find('XF:OptionGroup', 'troopTracker');

        return $this->view('ObsidianSlicers\TroopTracker:Dashboard', 'tt_dashboard', [
            'group' => $group,
            'options' => $group ? $this->repository('XF:Option')->findOptionsInGroup($group)->fetch() : [],
            'version' => $this->em()->find('XF:AddOn', 'ObsidianSlicers/TroopTracker'),
            'urlSet' => trim((string) \XF::options()->ttTrackerUrl) !== '',
            'configured' => TrackerApi::isConfigured(),
            'connection' => $this->filter('tested', 'bool') ? TrackerApi::testConnection() : null,
            'widgets' => $this->placedWidgets(),
            'builtStyles' => count(StyleBuilder::builtStyles()),
            'followDefault' => StyleBuilder::followsTrackerDefault(),
            'oldEdits' => count((new OldTemplateEdits())->find()),
            'cache' => TrackerApi::cacheStats(),
        ]);
    }

    public function actionTest()
    {
        $this->assertPostOnly();

        return $this->redirect($this->buildLink('troop-tracker', null, ['tested' => 1]));
    }

    public function actionClearCache()
    {
        $this->assertPostOnly();

        TrackerApi::clearAll();

        return $this->redirect($this->buildLink('troop-tracker'), \XF::phrase('tt_tracker_cache_cleared'));
    }

    /**
     * @return array<string, int> widgets placed, by definition
     */
    private function placedWidgets(): array
    {
        $counts = array_fill_keys(self::WIDGETS, 0);
        $rows = $this->app->db()->fetchPairs(
            'SELECT definition_id, COUNT(*) FROM xf_widget WHERE definition_id IN ('
            . $this->app->db()->quote(self::WIDGETS) . ') GROUP BY definition_id'
        );

        foreach ($rows as $id => $count) {
            $counts[$id] = (int) $count;
        }

        return $counts;
    }
}
