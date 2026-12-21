<?php

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;

/** Calculate calendar dates and cache results in the selected time zone. */
trait EnhanceMarkupDateTags {
    /** Legacy numeric criteria offsets are hours, including fractional-hour time zones. */
    private static function timezone($identifier = null): DateTimeZone {
        if ($identifier === 'PHP_DEFAULT') {
            return new DateTimeZone(date_default_timezone_get());
        }
        if ($identifier === null || $identifier === 'WIKI_LOCAL') {
            $identifier = $GLOBALS['wgCriteriaTimezone'] ?? $GLOBALS['wgLocaltimezone']
                ?? MediaWikiServices::getInstance()->getMainConfig()->get('Localtimezone') ?? date_default_timezone_get();
        }
        if (is_numeric($identifier)) {
            $hours = EnhanceMarkupValue::number($identifier);
            if (abs($hours) > 14) {
                throw new InvalidArgumentException('Timezone offset must be between -14 and 14 hours.');
            }
            $minutes = (int)round(abs($hours) * 60);
            $identifier = sprintf('%s%02d:%02d', $hours < 0 ? '-' : '+', intdiv($minutes, 60), $minutes % 60);
        }
        try {
            return new DateTimeZone((string)$identifier);
        }
        catch (Exception $error) {
            throw new InvalidArgumentException('Invalid timezone.');
        }
    }

    private static function dateValue(string $input, Parser $parser, ?DateTimeZone $timezone = null): DateTimeImmutable {
        if (trim($input) === '') {
            throw new InvalidArgumentException('A date is required.');
        }
        try {
            $date = new DateTimeImmutable($input, $timezone ?? self::timezone());
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) {
                throw new InvalidArgumentException('Invalid date.');
            }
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
        if (count($parts) !== 2) {
            $parts = explode('+', $input, 2);
        }
        if (count($parts) !== 2 || trim($parts[1]) === '') {
            throw new InvalidArgumentException('Use DATE + interval.');
        }
        $date = self::dateValue(trim($parts[0]), $parser);
        $intervalText = trim($parts[1]);
        if (!preg_match('/^(?:[+-]?\d{1,6}\s+(?:years?|months?|weeks?|days?|hours?|minutes?|seconds?)\s*)+$/iD', $intervalText)) {
            throw new InvalidArgumentException('Use an interval such as 1 year 5 months 2 days.');
        }
        try {
            $interval = DateInterval::createFromDateString($intervalText);
            if ($interval === false) {
                throw new InvalidArgumentException('Invalid interval.');
            }
            $result = $date->add($interval);
            if ((int)$result->format('Y') < 1 || (int)$result->format('Y') > 9999) {
                throw new InvalidArgumentException('Resulting date is outside years 0001-9999.');
            }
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
        if ($first > $now) {
            throw new InvalidArgumentException('Birth date is in the future.');
        }
        $last = $day ? $first : ($month ? $first->modify('last day of this month') : $first->setDate($year, 12, 31));
        if ($last > $now) {
            $last = $now;
        }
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

    public static function dayOfWeekRender($input, $args, $parser, $frame) {
        return self::dateValue($input, $parser)->format('D');
    }

    public static function svrTimeRender($input, $args, $parser, $frame) {
        $identifier = match (strtoupper(trim($input))) { '', 'PHP' => 'PHP_DEFAULT', 'WIKI' => 'WIKI_LOCAL', default => trim($input) };
        $timezone = self::timezone($identifier);
        $parser->getOutput()->updateCacheExpiry(1);
        return (new DateTimeImmutable('now', $timezone))->format('Y-m-d H:i:s T (P)');
    }

    public static function leapYearRender($input, $args, $parser, $frame) {
        $year = EnhanceMarkupValue::integer($input, 1, 9999);
        return $year % 4 === 0 && ($year % 100 !== 0 || $year % 400 === 0) ? 'True' : 'False';
    }
}
