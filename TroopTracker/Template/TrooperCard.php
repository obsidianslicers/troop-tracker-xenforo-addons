<?php

namespace ObsidianSlicers\TroopTracker\Template;

use ObsidianSlicers\TroopTracker\Service\TrackerApi;

/**
 * A member's Troop Tracker identity on the forum: their TKID and name (from the custom fields the
 * tracker's user sync fills in) under their name on posts, on their profile and in their tooltip,
 * plus their troop count when the Tracker read key is set.
 *
 * The thread page loads every poster's troop count in one request (Pub\Controller\Thread). A
 * poster not loaded shows no count, so other pages never call the tracker once per post. The
 * profile page asks for the one member it shows, which is cached like every tracker answer.
 */
class TrooperCard
{
    /** @var array<int, array> */
    private static $cards = [];

    /**
     * @param int[] $tracker_ids
     */
    public static function load(array $tracker_ids): void
    {
        if (!\XF::options()->ttShowTrooperCards || !TrackerApi::isConfigured()) {
            return;
        }

        self::$cards = (new TrackerApi())->troopers($tracker_ids) + self::$cards;
    }

    public static function renderCard($contents, array $params, \XF\Template\Templater $templater): string
    {
        return self::render($params[0] ?? null, 'post', $templater);
    }

    public static function renderProfile($contents, array $params, \XF\Template\Templater $templater): string
    {
        $user = $params[0] ?? null;
        $id = self::trackerIdOf($user instanceof \XF\Entity\User ? $user : null);

        if ($id && !isset(self::$cards[$id])) {
            self::load([$id]);
        }

        return self::render($user, 'profile', $templater);
    }

    public static function renderTooltip($contents, array $params, \XF\Template\Templater $templater): string
    {
        return self::render($params[0] ?? null, 'tooltip', $templater);
    }

    public static function trackerIdOf(?\XF\Entity\User $user): int
    {
        return $user && $user->Profile
            ? (int) $user->Profile->custom_fields->getFieldValue('trackerid')
            : 0;
    }

    private static function render($user, string $place, \XF\Template\Templater $templater): string
    {
        if (!$user instanceof \XF\Entity\User || trim((string) \XF::options()->ttTrackerUrl) === '') {
            return '';
        }

        $id = self::trackerIdOf($user);

        if ($id <= 0) {
            return '';
        }

        $fields = $user->Profile->custom_fields;
        $showIds = (bool) \XF::options()->ttShowTrooperIds;
        $tkid = $showIds ? trim((string) $fields->getFieldValue('tkid')) : '';
        $name = $showIds ? trim((string) $fields->getFieldValue('fullname')) : '';
        $card = self::$cards[$id] ?? null;

        if ($tkid === '' && $name === '' && !$card) {
            return '';
        }

        return $templater->renderTemplate('public:tt_trooper_card', [
            'place' => $place,
            'tkid' => $tkid,
            'name' => $name,
            'troops' => $card ? (int) ($card['troops'] ?? 0) : null,
            'url' => TrackerApi::goUrl((string) ($card['path'] ?? '/service-records/trooper/' . $id)),
        ]);
    }
}
