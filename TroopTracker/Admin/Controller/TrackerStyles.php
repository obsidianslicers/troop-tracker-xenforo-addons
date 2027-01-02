<?php

namespace ObsidianSlicers\TroopTracker\Admin\Controller;

use ObsidianSlicers\TroopTracker\Service\OldTemplateEdits;
use ObsidianSlicers\TroopTracker\Service\StyleBuilder;
use ObsidianSlicers\TroopTracker\Service\TrackerApi;
use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

/**
 * Appearance > Troop Tracker styles: builds a forum style for each tracker theme.
 */
class TrackerStyles extends AbstractController
{
    protected function preDispatchController($action, ParameterBag $params)
    {
        $this->assertAdminPermission('style');
    }

    public function actionIndex()
    {
        $built = StyleBuilder::builtStyles();
        $styles = $built ? $this->em()->findByIds('XF:Style', array_values($built)) : [];

        return $this->view('ObsidianSlicers\TroopTracker:TrackerStyles', 'tt_tracker_styles', [
            'configured' => TrackerApi::isConfigured(),
            'themes' => (new TrackerApi())->themes(),
            'built' => $built,
            'styles' => $styles,
            'oldEdits' => (new OldTemplateEdits())->find(),
            'followDefault' => StyleBuilder::followsTrackerDefault(),
            'memberSync' => \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker')
                ->getValue(\ObsidianSlicers\TroopTracker\Job\MatchMemberStyles::SUMMARY_KEY),
        ]);
    }

    public function actionBuild()
    {
        $this->assertPostOnly();

        $themes = (new TrackerApi())->themes();

        if (!$themes) {
            return $this->error(\XF::phrase('tt_tracker_themes_unavailable'));
        }

        (new StyleBuilder())->build($themes, (bool) $this->filter('set_default', 'bool'));

        if ($this->filter('match_members', 'bool')) {
            $default = '';

            foreach ($themes as $theme) {
                if (!empty($theme['is_default'])) {
                    $default = (string) $theme['key'];
                }
            }

            $jobId = $this->app->jobManager()->enqueueUnique(
                'ttMatchMemberStyles',
                'ObsidianSlicers\TroopTracker:MatchMemberStyles',
                ['include_default' => (bool) $this->filter('include_default', 'bool'), 'default_theme' => $default],
                true
            );

            return $this->redirect($this->buildLink('tools/run-job', null, [
                'only_id' => $jobId,
                '_xfRedirect' => $this->buildLink('troop-tracker-styles'),
            ]));
        }

        return $this->redirect($this->buildLink('troop-tracker-styles'), \XF::phrase('tt_forum_styles_built'));
    }

    public function actionRemoveOldEdits()
    {
        $this->assertPostOnly();

        $edits = new OldTemplateEdits();
        $count = $edits->remove();

        // TKIDs were held off only because of these edits (Setup::switchOnForumFeatures)
        if ($count > 0 && $edits->find()->count() === 0) {
            \XF::repository('XF:Option')->updateOptions(['ttShowTrooperIds' => 1]);
        }

        return $this->redirect(
            $this->buildLink('troop-tracker-styles'),
            \XF::phrase('tt_old_template_edits_removed', ['count' => $count])
        );
    }
}
