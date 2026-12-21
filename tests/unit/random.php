<?php

use MediaWiki\Parser\Parser;

// Random paths are bounded and uncached; the entire small range must occur exactly once.
for ($i = 0; $i < 30; $i++) {
    $draw = array_map('intval', explode(', ', render('draw', '', ['range' => '-10--1', 'count' => '10'])));
    sort($draw); check($draw === range(-10, -1), 'unique negative-range draw');
}
$before = memory_get_usage();
$draw = explode(', ', render('draw', '', ['range' => '-1000000000-1000000000', 'count' => '1024']));
check(count($draw) === 1024 && count(array_unique($draw)) === 1024, 'sparse draw on two-billion range');
check(memory_get_usage() - $before < 2 * 1024 * 1024, 'large range avoids a full range array');
expect('draw', '', ['range' => '3-3', 'count' => '3', 'duplication' => 'true'], '3, 3, 3');
expect('draw', '', ['range' => '3'], '3');
foreach (['random', 'draw', 'rdstr'] as $tag) {
    $parser = new Parser(); render($tag, $tag === 'random' ? 'a|b' : '', [], $parser); check($parser->expiry === 0, "$tag uncached");
}
$randomText = render('rdstr', '', ['sets' => 'num', 'len' => '1024']);
check(strlen($randomText) === 1024 && ctype_digit($randomText), 'random string respects length and selected set');
