<?php

namespace ObsidianSlicers\TroopTracker\Template;

use ObsidianSlicers\TroopTracker\Service\Holidays as HolidayService;

/**
 * What a Galactic Holidays day adds to every forum page (template modifications on
 * PAGE_CONTAINER): the look and script in the head, the canvases before </body>, and the
 * buttons in the footer. Nothing on other days.
 */
class Holidays
{
    public static function renderHead($contents, array $params, \XF\Template\Templater $templater): string
    {
        return self::render('tt_holidays_head', $templater);
    }

    public static function renderStage($contents, array $params, \XF\Template\Templater $templater): string
    {
        return self::render('tt_holidays_stage', $templater);
    }

    public static function renderBanner($contents, array $params, \XF\Template\Templater $templater): string
    {
        return self::render('tt_holidays_banner', $templater);
    }

    public static function renderControls($contents, array $params, \XF\Template\Templater $templater): string
    {
        return self::render('tt_holidays_controls', $templater);
    }

    private static function render(string $template, \XF\Template\Templater $templater): string
    {
        $day = HolidayService::current();

        if (!$day) {
            return '';
        }

        $holiday = $day['holiday'];
        $config = [
            'day' => (string) $holiday['key'],
            'date' => (string) ($holiday['date'] ?? ''),
            'endsAt' => $day['is_preview'] ? null : ($holiday['ends_at'] ?? null),
            'isOff' => (bool) $day['is_off'],
            'hasStyle' => !empty($day['style_id']),
            'entersOverPage' => $holiday['key'] === 'fifth',
            'cookie' => HolidayService::OFF_COOKIE,
        ];

        return $templater->renderTemplate('public:' . $template, [
            'day' => $day,
            'holiday' => $holiday,
            'texts' => $day['texts'],
            // safe inside <script>: no <, >, & or quotes survive unescaped
            'configJson' => json_encode(
                $config,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
            ),
        ]);
    }
}
