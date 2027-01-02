<?php

namespace ObsidianSlicers\TroopTracker\Job;

use ObsidianSlicers\TroopTracker\Service\StyleBuilder;
use ObsidianSlicers\TroopTracker\Service\TrackerApi;
use XF\Job\AbstractJob;
use XF\Job\JobResult;

/**
 * Started by Build: moves each member linked to the tracker to the Troop Tracker style of their
 * tracker theme, so both sites start matched. The tracker wins. Members on the tracker's default
 * theme are left on their forum style unless the admin asked to include them. The style is set
 * straight in the database, so nothing is sent back to the tracker.
 */
class MatchMemberStyles extends AbstractJob
{
    public const SUMMARY_KEY = 'memberStyleSync';

    private const BATCH = 200;

    protected $defaultData = [
        'include_default' => false,
        'default_theme' => '',
        'last_user_id' => 0,
        'moved' => 0,
        'matched' => 0,
        'skipped' => 0,
    ];

    public function run($maxRunTime): JobResult
    {
        $start = microtime(true);
        $built = array_map('intval', StyleBuilder::builtStyles());

        if (!$built || !TrackerApi::isConfigured()) {
            return $this->finish(null);
        }

        do {
            $rows = \XF::db()->fetchPairs(
                "SELECT user_id, field_value FROM xf_user_field_value
                WHERE field_id = 'trackerid' AND user_id > ? AND field_value REGEXP '^[0-9]+$'
                ORDER BY user_id LIMIT " . self::BATCH,
                $this->data['last_user_id']
            );

            if (!$rows) {
                return $this->finish(null);
            }

            $themes = (new TrackerApi())->trooperThemes(array_map('intval', array_values($rows)));

            if ($themes === null) {
                return $this->finish((string) \XF::phrase('tt_member_styles_tracker_unreachable'));
            }

            $styles = \XF::db()->fetchPairs(
                'SELECT user_id, style_id FROM xf_user WHERE user_id IN (' . \XF::db()->quote(array_keys($rows)) . ')'
            );

            foreach ($rows as $userId => $trackerId) {
                $this->matchMember((int) $userId, $themes[(int) $trackerId] ?? null, $built, $styles);
                $this->data['last_user_id'] = (int) $userId;
            }
        } while (microtime(true) - $start < $maxRunTime);

        return $this->resume();
    }

    /**
     * @param array<string, int> $built
     * @param array<int, int|string> $styles
     */
    private function matchMember(int $userId, ?string $theme, array $built, array $styles): void
    {
        $styleId = $theme !== null ? ($built[$theme] ?? 0) : 0;

        if (!$styleId || !array_key_exists($userId, $styles)
            || (!$this->data['include_default'] && $theme === $this->data['default_theme'])) {
            $this->data['skipped']++;

            return;
        }

        if ((int) $styles[$userId] === $styleId) {
            $this->data['matched']++;

            return;
        }

        \XF::db()->update('xf_user', ['style_id' => $styleId], 'user_id = ?', $userId);
        $this->data['moved']++;
    }

    private function finish(?string $error): JobResult
    {
        \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker')->setValue(self::SUMMARY_KEY, [
            'moved' => $this->data['moved'],
            'matched' => $this->data['matched'],
            'skipped' => $this->data['skipped'],
            'error' => $error,
            'date' => \XF::$time,
        ]);

        return $this->complete();
    }

    public function getStatusMessage(): string
    {
        return (string) \XF::phrase('tt_matching_member_styles_x', ['count' => $this->data['moved']]);
    }

    public function canCancel(): bool
    {
        return true;
    }

    public function canTriggerByChoice(): bool
    {
        return false;
    }
}
