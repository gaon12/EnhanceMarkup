<?php

use MediaWiki\Html\Html;
use MediaWiki\Parser\Parser;

/** Render wiki content, images, colors and layout with the shared style module. */
trait EnhanceMarkupDisplayTags {
    private static function styles(Parser $parser): void {
        $parser->getOutput()->addModuleStyles([self::STYLE_MODULE]);
    }

    public static function imagelinkRender($input, $args, $parser, $frame) {
        if (!preg_match('/^\s*(.*?)\s*\[\[\s*((?:File|Image|파일|그림)\s*:.*)\]\]\s*$/isD', $input, $m)) {
            throw new InvalidArgumentException('Use <imagelink>TARGET [[File:NAME|options]]</imagelink>.');
        }
        $target = trim($m[1]);
        if (preg_match('/[\[\]|<>\r\n]/', $target)) {
            throw new InvalidArgumentException('Invalid image link target.');
        }
        $file = $m[2];
        if ($target !== '') {
            $replaced = 0;
            $file = preg_replace_callback('/\|\s*link\s*=[^|\]]*/i', static fn() => '|link=' . $target, $file, 1, $replaced);
            if (!$replaced) {
                $file .= '|link=' . $target;
            }
        }
        return $parser->recursiveTagParse('[[' . $file . ']]', $frame);
    }

    public static function floatRender($input, $args, $parser, $frame) {
        $alignment = strtolower($args['val'] ?? 'left');
        if (!in_array($alignment, ['left', 'right', 'center', 'tcenter'], true)) {
            throw new InvalidArgumentException('Use left, right, center, or tcenter.');
        }
        self::styles($parser);
        return Html::rawElement('div', ['class' => 'em-float-' . $alignment], $parser->recursiveTagParse($input, $frame));
    }

    public static function verticalRender($input, $args, $parser, $frame) {
        self::styles($parser);
        return Html::rawElement('div', ['class' => 'em-vertical'], $parser->recursiveTagParse($input, $frame));
    }

    public static function colorpaletteRender($input, $args, $parser, $frame) {
        $type = strtolower($args['type'] ?? 'rgb');
        $color = match ($type) {
            'rgb', 'rgba', 'hsl', 'hsla' => $type . '(' . trim($input) . ')',
            'hex' => '#' . ltrim(trim($input), '#'),
            'cmyk', 'cmyka' => throw new InvalidArgumentException('Convert CMYK to RGB or HEX first.'), default => $input,
        };
        $color = EnhanceMarkupValue::color($color);
        self::styles($parser);
        return Html::element('span', ['class' => 'em-colorpalette', 'style' => 'background-color:' . $color,
            'role' => 'img', 'aria-label' => $color, 'title' => $color]);
    }

    public static function mvphraseRender($input, $args, $parser, $frame) {
        $direction = strtolower($args['direction'] ?? 'left');
        if (!in_array($direction, ['left', 'right', 'up', 'down'], true)) {
            throw new InvalidArgumentException('Use left, right, up, or down.');
        }
        $speed = EnhanceMarkupValue::number($args['speed'] ?? 100);
        if ($speed < 1 || $speed > 1000) {
            throw new InvalidArgumentException('Speed must be between 1 and 1000.');
        }
        $duration = round(1000 / $speed, 3);
        self::styles($parser);
        return Html::rawElement('div', ['class' => 'mv-phrase em-move-' . $direction, 'style' => '--em-duration:' . $duration . 's'],
            Html::rawElement('span', ['class' => 'mv-phrase-content'], $parser->recursiveTagParse($input, $frame)));
    }

    public static function foldingRender($input, $args, $parser, $frame) {
        $parts = explode('||', $input, 2);
        $title = $parts[0] === '' ? '[접기 · 펼치기]' : $parts[0];
        self::styles($parser);
        return Html::rawElement('details', ['class' => 'folding-container'],
            Html::rawElement('summary', ['class' => 'folding-title'], $parser->recursiveTagParse($title, $frame))
            . Html::rawElement('div', ['class' => 'folding-content'], $parser->recursiveTagParse($parts[1] ?? '', $frame)));
    }

    public static function blurRender($input, $args, $parser, $frame) {
        self::styles($parser);
        return Html::rawElement('span', ['class' => 'blur em-blur', 'tabindex' => '0'], $parser->recursiveTagParse($input, $frame));
    }

    public static function mdbadgeRender($input, $args, $parser, $frame) {
        $type = $args['type'] ?? 'N/A';
        $colors = ['build' => '#007ec6', 'coverage' => '#4c1', 'tests' => '#97ca00', 'analysis' => '#a4a61d',
            'chat' => '#7289da', 'dependencies' => '#e05d44', 'size' => '#7b2d00', 'downloads' => '#007ec6',
            'funding' => '#fe7d37', 'issues' => '#b1361e', 'license' => '#f89406', 'version' => '#007ec6'];
        $key = strtolower(str_replace([' ', '_', '-'], '', $type));
        $color = EnhanceMarkupValue::color($args['color'] ?? ($colors[$key] ?? '#9f9f9f'));
        self::styles($parser);
        return Html::rawElement('span', ['class' => 'mdbadge'],
            Html::rawElement('span', ['class' => 'mdbadge-type'], $parser->recursiveTagParse($type, $frame))
            . Html::rawElement('span', ['class' => 'mdbadge-value', 'style' => 'background-color:' . $color], $parser->recursiveTagParse($args['value'] ?? 'N/A', $frame)));
    }

    public static function wordColorRender($input, $args, $parser, $frame) {
        $color = EnhanceMarkupValue::color($args['color'] ?? 'inherit');
        $background = EnhanceMarkupValue::color($args['bg'] ?? 'transparent');
        return Html::rawElement('span', ['style' => 'color:' . $color . ';background-color:' . $background], $parser->recursiveTagParse($input, $frame));
    }

    public static function progressBarRender($input, $args, $parser, $frame) {
        $percent = max(0, min(100, EnhanceMarkupValue::number($args['percent'] ?? 0)));
        $color = EnhanceMarkupValue::color($args['color'] ?? '#007bff');
        $background = EnhanceMarkupValue::color($args['bgcolor'] ?? '#e9ecef');
        $width = EnhanceMarkupValue::length($args['width'] ?? '100%');
        $height = EnhanceMarkupValue::length($args['height'] ?? '20px');
        self::styles($parser);
        return Html::rawElement('div', ['class' => 'em-progress-bar-container', 'role' => 'progressbar',
            'aria-valuemin' => '0', 'aria-valuemax' => '100', 'aria-valuenow' => (string)$percent,
            'style' => 'width:' . $width . ';height:' . $height . ';background-color:' . $background],
            Html::element('div', ['class' => 'em-progress-bar-fill', 'style' => 'width:' . $percent . '%;background-color:' . $color])
            . Html::rawElement('span', ['class' => 'em-progress-bar-text'], $parser->recursiveTagParse($args['value'] ?? ($percent . '%'), $frame)));
    }
}
