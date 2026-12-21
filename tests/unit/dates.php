<?php

use MediaWiki\Parser\Parser;

// Cache policy uses calendar boundaries and supports fractional timezone offsets.
$GLOBALS['wgCriteriaTimezone'] = 5.5;
expect('date', '', [], (new DateTimeImmutable('now', new DateTimeZone('+05:30')))->format('Y-m-d'));
unset($GLOBALS['wgCriteriaTimezone']);
foreach (['date', 'age', 'dday'] as $tag) {
    $parser = new Parser(); render($tag, $tag === 'age' ? '2000-00-00' : ($tag === 'dday' ? '2024-01-01' : ''), [], $parser);
    check($parser->expiry > 0 && $parser->expiry <= 90000, "$tag expires by next local midnight");
}
foreach (['datetime', 'svrtime'] as $tag) { $parser = new Parser(); render($tag, '', [], $parser); check($parser->expiry === 1, "$tag second-level cache"); }
$parser = new Parser(); render('dayofweek', 'tomorrow', [], $parser); check($parser->expiry === 0, 'relative dates uncached');
$today = new DateTimeImmutable('today');
expect('dday', $today->modify('+5 days')->format('Y-m-d'), [], '5');
expect('dday', $today->modify('-5 days')->format('Y-m-d'), [], '-5');
