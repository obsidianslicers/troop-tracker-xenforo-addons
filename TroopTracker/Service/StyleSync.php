<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Keeps a trooper's forum style and tracker theme the same. Picking a Troop Tracker style on the
 * forum sets their tracker theme; picking a theme on the tracker puts them on the matching style
 * (the tracker calls POST api/trooper-api/trooper-style), unless they chose another forum style,
 * which is kept. Other forum styles leave the tracker alone, and a change that came from the
 * tracker isn't sent back.
 */
class StyleSync
{
    /** @var bool set while applying the tracker's choice, so it isn't echoed back */
    private static $fromTracker = false;

    /**
     * The tracker's theme for a member: their style becomes the one built for it.
     *
     * @return bool false when no style is built for that theme
     */
    public static function applyTrackerTheme(\XF\Entity\User $user, string $theme): bool
    {
        $styleId = (int) (StyleBuilder::builtStyles()[$theme] ?? 0);

        if ($styleId <= 0 || !\XF::em()->find('XF:Style', $styleId)) {
            return false;
        }

        $current = (int) $user->style_id;
        $trackerStyles = array_map('intval', StyleBuilder::builtStyles());

        // a member who picked some other forum style keeps it
        if ($current === $styleId || ($current !== 0 && !in_array($current, $trackerStyles, true))) {
            return true;
        }

        self::$fromTracker = true;

        try {
            $user->style_id = $styleId;
            $user->save();
        } finally {
            self::$fromTracker = false;
        }

        return true;
    }

    /**
     * entity_post_save for XF\Entity\User: a member who picked a Troop Tracker style gets the
     * matching theme on the tracker, once the save is committed.
     */
    public static function userPostSave(\XF\Mvc\Entity\Entity $entity): void
    {
        if (self::$fromTracker || !$entity instanceof \XF\Entity\User || !$entity->isChanged('style_id')) {
            return;
        }

        $theme = array_search((int) $entity->style_id, array_map('intval', StyleBuilder::builtStyles()), true);
        $trackerId = $entity->Profile ? (int) $entity->Profile->custom_fields->getFieldValue('trackerid') : 0;

        if ($theme === false || $trackerId <= 0 || !TrackerApi::isConfigured()) {
            return;
        }

        \XF::runLater(function () use ($trackerId, $theme) {
            TrackerApi::setTrooperTheme($trackerId, (string) $theme);
        });
    }
}
