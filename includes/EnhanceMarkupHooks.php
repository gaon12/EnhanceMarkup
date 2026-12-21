<?php

use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Output\OutputPage;
use MediaWiki\Page\ProperPageIdentity;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;

/** Registration and rendering of the public EnhanceMarkup tags. */
final class EnhanceMarkupHooks {
    private const STYLE_MODULE = 'ext.EnhanceMarkup.styles';
    public const TAGS = [
        'random' => 'randomRender', 'imagelink' => 'imagelinkRender',
        'pi' => 'piRender', 'log2' => 'log2Render', 'euler' => 'eulerRender', 'sqrt2' => 'sqrt2Render',
        'datecalc' => 'datecalcRender', 'float' => 'floatRender', 'vertical' => 'verticalRender',
        'draw' => 'drawRender', 'average' => 'averageRender', 'median' => 'medianRender', 'mode' => 'modeRender',
        'colorpalette' => 'colorpaletteRender', 'age' => 'ageRender', 'date' => 'dateRender',
        'datetime' => 'datetimeRender', 'dday' => 'ddayRender', 'mathcalc' => 'mathcalcRender',
        'mvphrase' => 'mvphraseRender', 'urlencode' => 'urlencodeRender', 'urldecode' => 'urldecodeRender',
        'leapyear' => 'leapYearRender', 'dayofweek' => 'dayOfWeekRender', 'blur' => 'blurRender',
        'hash' => 'hashRender', 'rdstr' => 'randomStringRender', 'folding' => 'foldingRender',
        'svrtime' => 'svrTimeRender', 'mdbadge' => 'mdbadgeRender', 'ascii' => 'asciiRender',
        'unicode' => 'unicodeRender', 'len' => 'lenRender', 'count' => 'countRender',
        'upper' => 'upperRender', 'lower' => 'lowerRender', 'isupper' => 'isupperRender', 'islower' => 'islowerRender',
        'ceil' => 'ceilRender', 'round' => 'roundRender', 'floor' => 'floorRender',
        'reverse' => 'reverseRender', 'rmspaces' => 'rmspacesRender', 'sort-asc' => 'sortAscRender',
        'sort-desc' => 'sortDescRender', 'wordcolor' => 'wordColorRender', 'wordclr' => 'wordColorRender',
        'progress_bar' => 'progressBarRender',
    ];
    private const RICH_TAGS = [
        'random', 'imagelink', 'float', 'vertical', 'colorpalette', 'mvphrase',
        'blur', 'folding', 'mdbadge', 'wordcolor', 'wordclr', 'progress_bar',
    ];
    private static int $renderDepth = 0;

    public static function onParserFirstCallInit(Parser $parser): void {
        foreach (array_keys(self::TAGS) as $tag) {
            $parser->setHook($tag, static fn($input, array $args, Parser $parser, PPFrame $frame) =>
                self::renderTag($tag, $input, $args, $parser, $frame));
        }
    }

    /** Single safety boundary: plain results are text; only designated handlers emit HTML. */
    public static function renderTag(string $tag, ?string $input, array $args, Parser $parser, PPFrame $frame): string {
        if (self::$renderDepth >= 32) { return self::error('Tags are nested too deeply.'); }
        self::$renderDepth++;
        try {
            $input ??= '';
            if (!isset(self::TAGS[$tag])) { throw new InvalidArgumentException('Unknown EnhanceMarkup tag.'); }
            $bytes = strlen($input);
            foreach ($args as $value) { $bytes += strlen((string)$value); }
            if ($bytes > 65536 || count($args) > 64 || !mb_check_encoding($input, 'UTF-8')) {
                throw new InvalidArgumentException('Tag input is too large or is not valid UTF-8.');
            }
            $result = self::{self::TAGS[$tag]}($input, $args, $parser, $frame);
            if (is_float($result) && !is_finite($result)) { throw new InvalidArgumentException('Result is outside the finite number range.'); }
            return in_array($tag, self::RICH_TAGS, true) ? (string)$result : EnhanceMarkupValue::text($result);
        } catch (InvalidArgumentException $error) {
            return self::error($error->getMessage());
        } catch (ArithmeticError | ValueError $error) {
            return self::error('Invalid numeric value or operation.');
        } finally {
            self::$renderDepth--;
        }
    }

    private static function error(string $message): string {
        return Html::element('span', ['class' => 'error em-error'], 'Error: ' . $message);
    }

    private static function styles(Parser $parser): void {
        $parser->getOutput()->addModuleStyles([self::STYLE_MODULE]);
    }

    public static function onParserBeforeInternalParse(Parser $parser, &$text, $stripState): void {
        $result = EnhanceMarkupMarkup::transform($text, array_keys(self::TAGS));
        if ($result !== $text || preg_match('/<(?:del|s)\b/i', $text)) {
            self::styles($parser);
        }
        $text = $result;
    }

    public static function onOutputPageRenderCategoryLink(
        OutputPage $outputPage, ProperPageIdentity $categoryTitle, string $text, ?string &$link
    ): void {
        if (!str_ends_with($categoryTitle->getDBkey(), '@@blur') || $link !== null) { return; }
        $outputPage->addModuleStyles([self::STYLE_MODULE]);
        // Hide only the label suffix. Membership and destination remain the same category.
        $label = preg_replace('/@@blur$/D', '', $text);
        $link = MediaWikiServices::getInstance()->getLinkRenderer()->makeLink(
            $categoryTitle, new HtmlArmor($label), ['class' => 'em-blur blur']
        );
    }

    public static function randomRender($input, $args, $parser, $frame) {
        $range = EnhanceMarkupValue::integer($args['range'] ?? 2, 1, 1000000000);
        $parts = explode('|', $input, 2);
        $parser->getOutput()->updateCacheExpiry(0);
        $selected = random_int(1, $range) <= $range / 2 ? $parts[0] : ($parts[1] ?? $parts[0]);
        return $parser->recursiveTagParse($selected, $frame);
    }

    public static function imagelinkRender($input, $args, $parser, $frame) {
        if (!preg_match('/^\s*(.*?)\s*\[\[\s*((?:File|Image|파일|그림)\s*:.*)\]\]\s*$/isD', $input, $m)) {
            throw new InvalidArgumentException('Use <imagelink>TARGET [[File:NAME|options]]</imagelink>.');
        }
        $target = trim($m[1]);
        if (preg_match('/[\[\]|<>\r\n]/', $target)) { throw new InvalidArgumentException('Invalid image link target.'); }
        $file = $m[2];
        if ($target !== '') {
            $replaced = 0;
            $file = preg_replace_callback('/\|\s*link\s*=[^|\]]*/i', static fn() => '|link=' . $target, $file, 1, $replaced);
            if (!$replaced) { $file .= '|link=' . $target; }
        }
        return $parser->recursiveTagParse('[[' . $file . ']]', $frame);
    }

    private static function constant(float $value, string $input): float {
        return round($value, trim($input) === '' ? 14 : EnhanceMarkupValue::integer($input, 0, 14));
    }
    public static function piRender($input, $args, $parser, $frame) { return self::constant(M_PI, $input); }
    public static function log2Render($input, $args, $parser, $frame): float {
        $result = EnhanceMarkupValue::log2(EnhanceMarkupValue::number($input));
        return isset($args['digits'])
            ? round($result, EnhanceMarkupValue::integer($args['digits'], 0, 14))
            : $result;
    }

    public static function eulerRender($input, $args, $parser, $frame) { return self::constant(M_E, $input); }
    public static function sqrt2Render($input, $args, $parser, $frame) { return self::constant(M_SQRT2, $input); }
    public static function mathcalcRender($input, $args, $parser, $frame) {
        return (new EnhanceMarkupMath())->execute(html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function floatRender($input, $args, $parser, $frame) {
        $alignment = strtolower($args['val'] ?? 'left');
        if (!in_array($alignment, ['left', 'right', 'center', 'tcenter'], true)) { throw new InvalidArgumentException('Use left, right, center, or tcenter.'); }
        self::styles($parser);
        return Html::rawElement('div', ['class' => 'em-float-' . $alignment], $parser->recursiveTagParse($input, $frame));
    }
    public static function verticalRender($input, $args, $parser, $frame) {
        self::styles($parser);
        return Html::rawElement('div', ['class' => 'em-vertical'], $parser->recursiveTagParse($input, $frame));
    }

    public static function drawRender($input, $args, $parser, $frame) {
        if (!preg_match('/^\s*([+-]?\d+)(?:\s*-\s*([+-]?\d+))?\s*$/D', $args['range'] ?? '0-1', $m)) {
            throw new InvalidArgumentException('Use an integer range, such as 1-10 or -10--1.');
        }
        $min = EnhanceMarkupValue::integer($m[1], -1000000000, 1000000000);
        $max = EnhanceMarkupValue::integer($m[2] ?? $m[1], -1000000000, 1000000000);
        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }
        $count = EnhanceMarkupValue::integer($args['count'] ?? 1, 1, 1024);
        $duplicates = filter_var($args['duplication'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($duplicates === null) { throw new InvalidArgumentException('duplication must be true or false.'); }
        $size = $max - $min + 1;
        if (!$duplicates && $count > $size) { throw new InvalidArgumentException('Cannot draw more unique numbers than the range contains.'); }
        $parser->getOutput()->updateCacheExpiry(0);
        $results = [];
        $swaps = [];
        // Sparse partial Fisher-Yates: O(count) time and memory, regardless of range size.
        for ($i = 0; $i < $count; $i++) {
            $remaining = $size - ($duplicates ? 0 : $i);
            $index = random_int(0, $remaining - 1);
            $results[] = $min + ($duplicates ? $index : ($swaps[$index] ?? $index));
            if (!$duplicates) {
                $last = $remaining - 1;
                $swaps[$index] = $swaps[$last] ?? $last;
                unset($swaps[$last]);
            }
        }
        return implode(', ', $results);
    }
    public static function averageRender($input, $args, $parser, $frame) {
        $values = EnhanceMarkupValue::numbers($input);
        return array_sum($values) / count($values);
    }
    public static function medianRender($input, $args, $parser, $frame) { return EnhanceMarkupValue::median(EnhanceMarkupValue::numbers($input)); }
    public static function modeRender($input, $args, $parser, $frame) {
        if (trim($input) === '') { throw new InvalidArgumentException('At least one value is required.'); }
        $values = array_map('trim', explode(',', $input));
        if (count($values) > 4096) { throw new InvalidArgumentException('At most 4096 values are allowed.'); }
        $counts = array_count_values($values);
        return implode(', ', array_keys($counts, max($counts), true));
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

    /** Legacy numeric criteria offsets are hours, including fractional-hour time zones. */
    private static function timezone($identifier = null): DateTimeZone {
        if ($identifier === 'PHP_DEFAULT') { return new DateTimeZone(date_default_timezone_get()); }
        if ($identifier === null || $identifier === 'WIKI_LOCAL') {
            $identifier = $GLOBALS['wgCriteriaTimezone'] ?? $GLOBALS['wgLocaltimezone']
                ?? MediaWikiServices::getInstance()->getMainConfig()->get('Localtimezone') ?? date_default_timezone_get();
        }
        if (is_numeric($identifier)) {
            $hours = EnhanceMarkupValue::number($identifier);
            if (abs($hours) > 14) { throw new InvalidArgumentException('Timezone offset must be between -14 and 14 hours.'); }
            $minutes = (int)round(abs($hours) * 60);
            $identifier = sprintf('%s%02d:%02d', $hours < 0 ? '-' : '+', intdiv($minutes, 60), $minutes % 60);
        }
        try { return new DateTimeZone((string)$identifier); }
        catch (Exception $error) { throw new InvalidArgumentException('Invalid timezone.'); }
    }
    private static function dateValue(string $input, Parser $parser, ?DateTimeZone $timezone = null): DateTimeImmutable {
        if (trim($input) === '') { throw new InvalidArgumentException('A date is required.'); }
        try {
            $date = new DateTimeImmutable($input, $timezone ?? self::timezone());
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) { throw new InvalidArgumentException('Invalid date.'); }
        } catch (Exception $error) { throw new InvalidArgumentException('Invalid date.'); }
        // Relative dates remain supported, but must not freeze in the parser cache.
        if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', trim($input))) {
            $parser->getOutput()->updateCacheExpiry(0);
        }
        return $date;
    }
    private static function untilTomorrow(Parser $parser, DateTimeImmutable $now): void {
        $parser->getOutput()->updateCacheExpiry(max(1, $now->modify('tomorrow')->setTime(0, 0)->getTimestamp() - $now->getTimestamp()));
    }
    public static function datecalcRender($input, $args, $parser, $frame) {
        // Whitespace around + distinguishes the separator from an ISO timezone offset.
        $parts = preg_split('/\s+\+\s+/', trim($input), 2);
        if (count($parts) !== 2) { $parts = explode('+', $input, 2); }
        if (count($parts) !== 2 || trim($parts[1]) === '') { throw new InvalidArgumentException('Use DATE + interval.'); }
        $date = self::dateValue(trim($parts[0]), $parser);
        $intervalText = trim($parts[1]);
        if (!preg_match('/^(?:[+-]?\d{1,6}\s+(?:years?|months?|weeks?|days?|hours?|minutes?|seconds?)\s*)+$/iD', $intervalText)) {
            throw new InvalidArgumentException('Use an interval such as 1 year 5 months 2 days.');
        }
        try {
            $interval = DateInterval::createFromDateString($intervalText);
            if ($interval === false) { throw new InvalidArgumentException('Invalid interval.'); }
            $result = $date->add($interval);
            if ((int)$result->format('Y') < 1 || (int)$result->format('Y') > 9999) { throw new InvalidArgumentException('Resulting date is outside years 0001-9999.'); }
            return $result->format('Y-m-d H:i:s');
        } catch (Exception $error) { throw new InvalidArgumentException('Invalid date interval.'); }
    }
    public static function ageRender($input, $args, $parser, $frame) {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', trim($input), $m)) { throw new InvalidArgumentException('Use YYYY-MM-DD; 00 is allowed for an unknown month/day.'); }
        [$year, $month, $day] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        if ($year < 1 || $month > 12 || ($month === 0 && $day !== 0) || ($day !== 0 && !checkdate($month, $day, $year))) {
            throw new InvalidArgumentException('Invalid birth date.');
        }
        $now = new DateTimeImmutable('today', self::timezone());
        $first = self::dateValue(sprintf('%04d-%02d-%02d', $year, $month ?: 1, $day ?: 1), $parser);
        if ($first > $now) { throw new InvalidArgumentException('Birth date is in the future.'); }
        $last = $day ? $first : ($month ? $first->modify('last day of this month') : $first->setDate($year, 12, 31));
        if ($last > $now) { $last = $now; }
        self::untilTomorrow($parser, new DateTimeImmutable('now', self::timezone()));
        $youngest = $last->diff($now)->y;
        $oldest = $first->diff($now)->y;
        return $youngest === $oldest ? (string)$oldest : "$youngest-$oldest";
    }
    public static function dateRender($input, $args, $parser, $frame) {
        $now = new DateTimeImmutable('now', self::timezone());
        self::untilTomorrow($parser, $now);
        return $now->format('Y-m-d');
    }
    public static function datetimeRender($input, $args, $parser, $frame) {
        $parser->getOutput()->updateCacheExpiry(1);
        return (new DateTimeImmutable('now', self::timezone()))->format('Y-m-d H:i:s');
    }
    public static function ddayRender($input, $args, $parser, $frame) {
        $now = new DateTimeImmutable('now', self::timezone());
        $date = self::dateValue($input, $parser)->setTimezone($now->getTimezone())->setTime(0, 0);
        self::untilTomorrow($parser, $now);
        $diff = $now->setTime(0, 0)->diff($date);
        return ($diff->invert ? -1 : 1) * $diff->days;
    }
    public static function dayOfWeekRender($input, $args, $parser, $frame) { return self::dateValue($input, $parser)->format('D'); }
    public static function svrTimeRender($input, $args, $parser, $frame) {
        $identifier = match (strtoupper(trim($input))) { '', 'PHP' => 'PHP_DEFAULT', 'WIKI' => 'WIKI_LOCAL', default => trim($input) };
        $timezone = self::timezone($identifier);
        $parser->getOutput()->updateCacheExpiry(1);
        return (new DateTimeImmutable('now', $timezone))->format('Y-m-d H:i:s T (P)');
    }

    public static function mvphraseRender($input, $args, $parser, $frame) {
        $direction = strtolower($args['direction'] ?? 'left');
        if (!in_array($direction, ['left', 'right', 'up', 'down'], true)) { throw new InvalidArgumentException('Use left, right, up, or down.'); }
        $speed = EnhanceMarkupValue::number($args['speed'] ?? 100);
        if ($speed < 1 || $speed > 1000) { throw new InvalidArgumentException('Speed must be between 1 and 1000.'); }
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

    public static function urlencodeRender($input, $args, $parser, $frame) { return urlencode($input); }
    public static function urldecodeRender($input, $args, $parser, $frame) { return urldecode($input); }
    public static function lenRender($input, $args, $parser, $frame) { return mb_strlen($input, 'UTF-8'); }
    public static function upperRender($input, $args, $parser, $frame) { return mb_strtoupper($input, 'UTF-8'); }
    public static function lowerRender($input, $args, $parser, $frame) { return mb_strtolower($input, 'UTF-8'); }
    public static function rmspacesRender($input, $args, $parser, $frame) { return preg_replace('/\s+/u', '', $input); }
    public static function reverseRender($input, $args, $parser, $frame) { return implode('', array_reverse(mb_str_split($input, 1, 'UTF-8'))); }
    public static function sortAscRender($input, $args, $parser, $frame) {
        $chars = mb_str_split($input, 1, 'UTF-8');
        sort($chars, SORT_STRING);
        return implode('', $chars);
    }
    public static function sortDescRender($input, $args, $parser, $frame) {
        $chars = mb_str_split($input, 1, 'UTF-8');
        rsort($chars, SORT_STRING);
        return implode('', $chars);
    }
    public static function isupperRender($input, $args, $parser, $frame) {
        return mb_strtoupper($input, 'UTF-8') === $input && mb_strtolower($input, 'UTF-8') !== $input ? 'True' : 'False';
    }
    public static function islowerRender($input, $args, $parser, $frame) {
        return mb_strtolower($input, 'UTF-8') === $input && mb_strtoupper($input, 'UTF-8') !== $input ? 'True' : 'False';
    }
    public static function countRender($input, $args, $parser, $frame) {
        if (!isset($args['value'])) { throw new InvalidArgumentException('The value argument is required.'); }
        return $args['value'] === '' ? 0 : mb_substr_count($input, $args['value'], 'UTF-8');
    }
    public static function leapYearRender($input, $args, $parser, $frame) {
        $year = EnhanceMarkupValue::integer($input, 1, 9999);
        return $year % 4 === 0 && ($year % 100 !== 0 || $year % 400 === 0) ? 'True' : 'False';
    }
    public static function hashRender($input, $args, $parser, $frame) {
        $type = strtolower($args['type'] ?? 'md5');
        if (!in_array($type, hash_algos(), true)) { throw new InvalidArgumentException('Unsupported hash algorithm.'); }
        return hash($type, $input);
    }
    public static function randomStringRender($input, $args, $parser, $frame) {
        $sets = ['up' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'low' => 'abcdefghijklmnopqrstuvwxyz', 'num' => '0123456789'];
        $characters = '';
        foreach (array_unique(array_map('trim', explode(',', strtolower($args['sets'] ?? 'up,low,num')))) as $set) {
            if (!isset($sets[$set])) { throw new InvalidArgumentException('Use up, low, and/or num for sets.'); }
            $characters .= $sets[$set];
        }
        $length = EnhanceMarkupValue::integer($args['len'] ?? 10, 1, 1024);
        $last = strlen($characters) - 1;
        $parser->getOutput()->updateCacheExpiry(0);
        $output = '';
        for ($i = 0; $i < $length; $i++) {
            $output .= $characters[random_int(0, $last)];
        }
        return $output;
    }

    private static function rounded(string $input, array $args, string $operation): float {
        $value = EnhanceMarkupValue::number($input);
        $digits = EnhanceMarkupValue::integer($args['digits'] ?? 0, -14, 14);
        // Scaling 0.29 by 100 can produce 28.999999999999996.
        // Keep numbers already at the requested precision unchanged.
        $nearest = round($value, $digits);
        if ($operation === 'round' || $nearest === $value) {
            return $nearest;
        }
        $scale = 10 ** $digits;
        $scaled = $value * $scale;
        if (!is_finite($scaled)) { throw new InvalidArgumentException('Number is too large at this precision.'); }
        return ($operation === 'ceil' ? ceil($scaled) : floor($scaled)) / $scale;
    }
    public static function ceilRender($input, $args, $parser, $frame) { return self::rounded($input, $args, 'ceil'); }
    public static function roundRender($input, $args, $parser, $frame) { return self::rounded($input, $args, 'round'); }
    public static function floorRender($input, $args, $parser, $frame) { return self::rounded($input, $args, 'floor'); }

    public static function asciiRender($input, $args, $parser, $frame) {
        $type = strtolower($args['type'] ?? '');
        $to = strtolower($args['to'] ?? '');
        if (!in_array($type, ['str', '10', '16'], true) || !in_array($to, ['str', '10', '16'], true)) { throw new InvalidArgumentException('Use str, 10, or 16 for type and to.'); }
        $results = [];
        foreach (preg_split('/[\s,]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $value) {
            if ($type === 'str') {
                if (strlen($value) !== 1 || ord($value) > 127) { throw new InvalidArgumentException('ASCII input must be a single ASCII character.'); }
                $number = ord($value);
            } elseif ($type === '16') {
                if (!preg_match('/^(?:0x)?[0-9a-f]{1,2}$/iD', $value)) { throw new InvalidArgumentException('Invalid hexadecimal byte.'); }
                $number = hexdec($value);
            } else { $number = EnhanceMarkupValue::integer($value, 0, 255); }
            $results[] = match ($to) { 'str' => mb_chr($number, 'UTF-8'), '10' => (string)$number, '16' => strtoupper(dechex($number)) };
        }
        return implode(', ', $results);
    }
    public static function unicodeRender($input, $args, $parser, $frame) {
        $type = strtolower($args['type'] ?? '');
        $to = strtolower($args['to'] ?? '');
        if (!(($type === 'str' && $to === '16') || ($type === '16' && $to === 'str'))) { throw new InvalidArgumentException('Use str to 16 or 16 to str.'); }
        $results = [];
        foreach (preg_split('/[\s,]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $value) {
            if ($type === 'str') {
                if (mb_strlen($value, 'UTF-8') !== 1) { throw new InvalidArgumentException('Each value must be one Unicode code point.'); }
                $results[] = 'U+' . strtoupper(dechex(mb_ord($value, 'UTF-8')));
            } else {
                if (!preg_match('/^(?:U\+)?([0-9a-f]{1,6})$/iD', $value, $m)) { throw new InvalidArgumentException('Invalid Unicode code point.'); }
                $codepoint = hexdec($m[1]);
                if ($codepoint > 0x10ffff || ($codepoint >= 0xd800 && $codepoint <= 0xdfff)) { throw new InvalidArgumentException('Invalid Unicode scalar value.'); }
                $results[] = mb_chr($codepoint, 'UTF-8');
            }
        }
        $result = implode($to === 'str' ? '' : ', ', $results);
        // Keep NFC normalization when intl is installed; conversion itself only requires mbstring.
        return $to === 'str' && class_exists(Normalizer::class) ? Normalizer::normalize($result, Normalizer::FORM_C) : $result;
    }
}
