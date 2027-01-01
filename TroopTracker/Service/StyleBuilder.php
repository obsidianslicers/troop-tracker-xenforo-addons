<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Builds one XenForo style per Troop Tracker theme from the tracker's theme colours, as children
 * of the default style, and rebuilds them in place when run again. The styles it made are
 * remembered in the add-on's simple cache, so renaming one on the forum doesn't make a second.
 */
class StyleBuilder
{
    private const CACHE_KEY = 'trackerStyles';

    private const FOLLOW_KEY = 'followTrackerDefault';

    /**
     * @return array<string, int> theme key => style id
     */
    public static function builtStyles(): array
    {
        $cache = \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker');

        return (array) $cache->getValue(self::CACHE_KEY);
    }

    /**
     * @param array<int, array> $themes the tracker's /forum-api/themes answer
     * @return array<string, int> theme key => style id
     */
    public function build(array $themes, bool $setDefault = false): array
    {
        $built = self::builtStyles();
        $parent_id = (int) \XF::options()->defaultStyleId ?: 1;

        // Once one of our styles is the default, keep new ones under the style it came from
        if (in_array($parent_id, $built, true)) {
            $own = \XF::em()->find('XF:Style', $parent_id);
            $parent_id = $own ? (int) $own->parent_id : 1;
        }

        foreach ($themes as $theme) {
            $key = (string) ($theme['key'] ?? '');

            if ($key === '' || empty($theme['colors'])) {
                continue;
            }

            $style = $this->styleFor($built[$key] ?? null, $parent_id, (string) $theme['name']);
            $built[$key] = $style->style_id;

            $repo = \XF::repository('XF:StyleProperty');
            $repo->updatePropertyValues($style, $this->withVariations($style, $this->properties($theme['colors'])));
            $this->writeExtraLess($style, $theme['colors']);
        }

        \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker')->setValue(self::CACHE_KEY, $built);

        \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker')->setValue(self::FOLLOW_KEY, $setDefault);

        if ($setDefault) {
            $this->makeDefault($themes, $built);
        }

        return $built;
    }

    /**
     * Whether the last build made the forum's default style follow the tracker. Ticked before
     * the first build.
     */
    public static function followsTrackerDefault(): bool
    {
        $value = \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker')->getValue(self::FOLLOW_KEY);

        return $value === null ? true : (bool) $value;
    }

    /**
     * Hourly: when the last build made the tracker's default theme the forum's default, follow
     * the tracker if its default theme has changed since.
     */
    public static function followTrackerDefault(): void
    {
        $cache = \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker');

        if (!$cache->getValue(self::FOLLOW_KEY) || !TrackerApi::isConfigured()) {
            return;
        }

        $themes = (new TrackerApi())->themes();

        if ($themes) {
            (new self())->makeDefault($themes, self::builtStyles());
        }
    }

    /**
     * The forum's default style becomes the style of the tracker's default theme (the one guests
     * and new troopers see there), so both sites open with the same look.
     *
     * @param array<string, int> $built
     */
    private function makeDefault(array $themes, array $built): void
    {
        foreach ($themes as $theme) {
            $styleId = $built[(string) ($theme['key'] ?? '')] ?? null;

            if (!empty($theme['is_default']) && $styleId) {
                if ((int) \XF::options()->defaultStyleId !== (int) $styleId) {
                    \XF::repository('XF:Option')->updateOption('defaultStyleId', $styleId);
                }

                return;
            }
        }
    }

    private function styleFor(?int $style_id, int $parent_id, string $name): \XF\Entity\Style
    {
        /** @var \XF\Entity\Style|null $style */
        $style = $style_id ? \XF::em()->find('XF:Style', $style_id) : null;

        if (!$style) {
            /** @var \XF\Entity\Style $style */
            $style = \XF::em()->create('XF:Style');
            $style->parent_id = $parent_id;
            $style->title = \XF::phrase('tt_troop_tracker_x_style', ['name' => $name])->render('raw');
            $style->description = \XF::phrase('tt_style_built_from_tracker_theme')->render('raw');
            $style->user_selectable = true;

            // One look per tracker theme: no light/dark switch inside the style.
            if ($style->isValidColumn('enable_variations')) {
                $style->enable_variations = false;
            }

            $style->save();

            // A new style has no property map until it is rebuilt, and property values
            // written before then are dropped.
            $this->rebuildPropertyMap();
        }

        return $style;
    }

    /**
     * Text XenForo colours from its own darker shades (inactive tabs, the staff bar, plain
     * buttons, links inside posts) would nearly vanish on a dark tracker theme, so the style's
     * extra.less sets them from the theme. The styles are the builder's own, so it overwrites
     * extra.less each time.
     *
     * @param array<string, string> $c
     */
    private function writeExtraLess(\XF\Entity\Style $style, array $c): void
    {
        $text = $c['body_color'] ?? '#ffffff';
        $link = $c['primary'] ?? $text;
        $navbar = $c['navbar_bg'] ?? ($c['body_bg'] ?? '#101010');

        $less = <<<LESS
// Written by Troop Tracker's style builder; building again replaces it.
.p-staffBar { background: {$navbar}; color: {$text}; }
.p-staffBar-link, .p-staffBar .p-navgroup-link { color: {$text}; }
.p-nav .p-nav-list .p-navEl .p-navEl-link, .p-nav .p-navgroup-link { color: fade({$text}, 85%); }
.p-nav .p-nav-list .p-navEl .p-navEl-link:hover, .p-nav .p-nav-list .p-navEl.is-selected .p-navEl-link { color: {$text}; }
.p-nav .p-nav-list .p-navEl .p-navEl-splitTrigger { color: fade({$text}, 85%); }
.p-footer { background: {$navbar}; color: fade({$text}, 80%); }
.p-footer a, .p-footer-linkList a, .p-footer-copyright a, .p-footer .button { color: {$text}; }
.p-footer-copyright, .p-footer-debug { color: fade({$text}, 70%); }
.node:not(.node--unread) .node-icon i { color: fade({$text}, 40%); }
.button:not(.button--primary):not(.button--cta), a.button:not(.button--primary):not(.button--cta) { color: {$text}; }
.bbWrapper a, .bbWrapper a.link { color: {$link}; }
LESS;

        $template = \XF::finder('XF:Template')
            ->where(['style_id' => $style->style_id, 'type' => 'public', 'title' => 'extra.less'])
            ->fetchOne();

        if (!$template) {
            /** @var \XF\Entity\Template $template */
            $template = \XF::em()->create('XF:Template');
            $template->style_id = $style->style_id;
            $template->type = 'public';
            $template->title = 'extra.less';
        }

        // marked with the master template's version, so XenForo doesn't list it as outdated
        $master = \XF::finder('XF:Template')
            ->where(['style_id' => 0, 'type' => 'public', 'title' => 'extra.less'])
            ->fetchOne();

        $template->template = $less;
        $template->addon_id = $master ? $master->addon_id : 'XF';
        $template->version_id = $master ? $master->version_id : 0;
        $template->version_string = $master ? $master->version_string : '';
        $template->last_edit_date = \XF::$time;
        $template->save();
    }

    /**
     * The colour, or the fallback when it is too dark or light to read on the background
     * (a contrast ratio under 3, WCAG's minimum for large text and UI parts). The Sith theme's
     * success colour is a dark red, which vanished on its dark red page.
     */
    public static function readable(string $color, string $background, string $fallback): string
    {
        $luminance = function (string $hex): ?float {
            if (!preg_match('/^#?([0-9a-f]{6}|[0-9a-f]{3})$/i', trim($hex), $m)) {
                return null;
            }

            $h = strlen($m[1]) === 3 ? preg_replace('/(.)/', '$1$1', $m[1]) : $m[1];
            $channels = array_map(function (string $pair): float {
                $v = hexdec($pair) / 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split($h, 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };

        $a = $luminance($color);
        $b = $luminance($background);

        if ($a === null || $b === null) {
            return $color;
        }

        $ratio = (max($a, $b) + 0.05) / (min($a, $b) + 0.05);

        return $ratio >= 3 ? $color : $fallback;
    }

    private function rebuildPropertyMap(): void
    {
        /** @var \XF\Service\StyleProperty\RebuildService $rebuild */
        $rebuild = \XF::service('XF:StyleProperty\Rebuild');
        $rebuild->rebuildFullPropertyMap();
        $rebuild->rebuildPropertyStyleCache();
    }

    /**
     * XenForo 2.3 stores colour properties per style variation, as ['default' => value].
     * A plain string there is saved as empty, so wrap it for properties that have variations.
     *
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private function withVariations(\XF\Entity\Style $style, array $values): array
    {
        $properties = \XF::finder('XF:StyleProperty')
            ->where('property_name', array_keys($values))
            ->where('style_id', 0)
            ->fetch();

        foreach ($properties as $property) {
            $name = $property->property_name;

            if ($property->isValidColumn('has_variations') && $property->has_variations && is_string($values[$name])) {
                $values[$name] = ['default' => $values[$name]];
            }
        }

        return $values;
    }

    /**
     * XenForo style properties from the tracker's colours. Properties a XenForo version lacks
     * are skipped by XenForo itself.
     *
     * @param array<string, string> $c
     * @return array<string, string>
     */
    private function properties(array $c): array
    {
        $get = fn (string $key, string $fallback): string => $c[$key] ?? $fallback;

        $primary = $get('primary', '#2577b1');
        $body = $get('body_bg', '#101010');
        $text = $get('body_color', '#ffffff');
        $border = $get('border', '#444444');
        $navbar = $get('navbar_bg', $body);
        $content = $get('content_bg', $body);
        $card = $get('card_bg', $content);
        $cardCap = $get('card_cap_bg', $card);

        return [
            'styleType' => 'dark',
            'paletteColor1' => $cardCap,
            'paletteColor2' => $card,
            'paletteColor3' => $primary,
            'paletteColor4' => $cardCap,
            'paletteColor5' => $navbar,
            'paletteAccent1' => $primary,
            'paletteAccent2' => $primary,
            'paletteAccent3' => $get('primary_hover', $primary),
            'paletteNeutral1' => $body,
            'paletteNeutral2' => $border,
            'paletteNeutral3' => $text,
            'pageBg' => $body,
            'contentBg' => $content,
            'contentAltBg' => $card,
            'contentHighlightBg' => $get('input_bg', $cardCap),
            'contentAccentBg' => $cardCap,
            'textColor' => $text,
            'textColorDimmed' => "fade($text, 80%)",
            'textColorMuted' => "fade($text, 60%)",
            'textColorEmphasized' => $get('heading_color', $text),
            'textColorAttention' => $get('warning', '#f1c40f'),
            'linkColor' => $primary,
            'linkHoverColor' => $get('primary_hover', $primary),
            'borderColor' => $border,
            'borderColorFaint' => "fade($border, 40%)",
            'borderColorLight' => "fade($border, 60%)",
            'borderColorHeavy' => $border,
            'borderColorAttention' => $primary,
            'successColor' => self::readable($get('success', '#2ecc71'), $content, '#2ecc71'),
            'errorColor' => $get('danger', '#e74c3c'),
            'warningColor' => $get('warning', '#f1c40f'),
        ];
    }
}
