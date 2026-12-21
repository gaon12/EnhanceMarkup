<?php

// Encoding and string transformations must not create executable HTML.
$payload = '<img src=x onerror=alert(1)>';
foreach (['lower', 'upper', 'mode', 'reverse', 'rmspaces', 'sort-asc', 'sort-desc'] as $tag) {
    $result = render($tag, $payload);
    check(!str_contains($result, '<') && !str_contains($result, '>'), "$tag escapes text output");
}
expect('urldecode', rawurlencode($payload), [], htmlspecialchars($payload, ENT_QUOTES, 'UTF-8'));
expect('unicode', '003C 0073 0063 0072 0069 0070 0074 003E', ['type' => '16', 'to' => 'str'], '&lt;script&gt;');
expect('ascii', '60', ['type' => '10', 'to' => 'str'], '&lt;');
expect('mathcalc', '"<img src=x onerror=alert(1)>"', [], htmlspecialchars($payload, ENT_QUOTES, 'UTF-8'));

foreach ([
    ['ceil', '1', ['digits' => '-1000']], ['floor', '1', ['digits' => '1000']], ['round', 'abc', []],
    ['average', '1,abc,3', []], ['median', '', []], ['average', '1e9999', []],
    ['draw', '', ['range' => '0-100000000000000']], ['draw', '', ['count' => '1025']],
    ['draw', '', ['range' => '1-2', 'count' => '3']], ['draw', '', ['duplication' => 'maybe']],
    ['rdstr', '', ['sets' => '']], ['rdstr', '', ['len' => '1025']], ['pi', '-1', []],
    ['colorpalette', 'red;position:fixed;inset:0', ['type' => 'named']],
    ['colorpalette', '999,0,0', []], ['wordcolor', 'x', ['bg' => 'url(https://example.test/a)']],
    ['wordcolor', 'x', ['color' => 'red" onmouseover="alert(1)']],
    ['mdbadge', '', ['color' => 'red;position:fixed']],
    ['progress_bar', '', ['height' => '20px;position:fixed']], ['progress_bar', '', ['percent' => '1e999']],
    ['mvphrase', 'x', ['direction' => 'left" onclick="alert(1)']], ['mvphrase', 'x', ['speed' => '0']],
    ['ascii', 'zz', ['type' => '16', 'to' => '10']], ['ascii', '256', ['type' => '10', 'to' => 'str']],
    ['unicode', 'D800', ['type' => '16', 'to' => 'str']], ['unicode', '110000', ['type' => '16', 'to' => 'str']],
    ['unicode', 'ZZ', ['type' => '16', 'to' => 'str']], ['unicode', 'ab', ['type' => 'str', 'to' => '16']],
    ['age', '2024-02-30', []], ['age', '2000-00-01', []], ['age', '9999-01-01', []],
    ['dayofweek', '2024-02-30', []], ['datecalc', '2024-01-01 + nonsense', []],
    ['svrtime', 'Mars/Olympus', []], ['count', 'x', []], ['len', str_repeat('x', 65537), []],
    ['len', "\xff", []], ['imagelink', 'bad|target [[File:A.png]]', []],
] as [$tag, $input, $args]) { rejects($tag, $input, $args); }
