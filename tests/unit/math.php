<?php

// Expression precedence, compatibility functions, safe branches, and resource limits.
foreach ([
    '2+3*4' => 14, '(2+3)*4' => 20, '2^3^2' => 512, '-2^2' => -4, '2^-2' => .25,
    '2**3' => 8, '1e2 + .5' => 100.5, '10%3' => 1, '1<2 && 3>=3' => 1, '1!=2' => 1,
    '0 && 1/0' => 0, '1 || 1/0' => 1, 'if(1,2,1/0)' => 2, 'if(0,1/0,3)' => 3,
    'if("2>1","10/2","1/0")' => 5, 'if("a"=="a",7,8)' => 7,
    'sqrt(9)+abs(-2)' => 5, 'sin(pi()/2)' => 1, 'ln(e)' => 1, 'log(8,2)' => 3,
    'avg(array(1,2,3))' => 2, 'median(4,1,3,2)' => 2.5, 'min(2,1)' => 1,
    'max(array(1,9))' => 9, 'round(1.235,2)' => 1.24, 'intdiv(7,2)' => 3,
    'hexdec("ff")' => 255, 'bindec("101")' => 5, 'cosec(pi()/2)' => 1,
    'arcctg(1)' => M_PI / 4, 'true && !false' => 1,
] as $expression => $expected) {
    $actual = render('mathcalc', $expression);
    check(is_numeric($actual) && abs((float)$actual - $expected) < 1e-10, "math $expression => $actual");
}
expect('mathcalc', 'dechex(255)', [], 'ff');
expect('mathcalc', 'if(1&lt;2,3,4)', [], '3');
foreach (['system("whoami")', 'phpinfo()', '1/0', 'sqrt(-1)', '10^10000', '1e999',
    'sqrt()', 'pi(1)', '1 +', '(1+2', '1 2', '1 foo', '"x" "y"', 'min()', 'array(1,2)',
    'round(1,1000)', 'if(1,2)', '1=2', str_repeat('(', 100) . '1' . str_repeat(')', 100),
    str_repeat('1+', 3000) . '1', 'min("not a number",1)', 'if("\"x\"",1,2)',
] as $expression) { rejects('mathcalc', $expression); }

expect('log2', '8', [], '3');
expect('log2', '1', [], '0');
expect('log2', '0.5', [], '-1');
expect('log2', '3', ['digits' => '3'], '1.585');
expect('mathcalc', 'log2(16)', [], '4');
expect('mathcalc', 'round(ln(2),3)', [], '0.693');
foreach (['', '0', '-2', 'abc'] as $input) {
    rejects('log2', $input);
}
rejects('log2', '8', ['digits' => '15']);
rejects('mathcalc', 'log2(0)');
rejects('mathcalc', 'log2(2,3)');

// Decimal values on a rounding boundary must stay on that boundary.
foreach (['0.29', '0.07', '-0.29', '-0.07', '1.15'] as $value) {
    expect('ceil', $value, ['digits' => '2'], $value);
    expect('floor', $value, ['digits' => '2'], $value);
}
expect('ceil', '0.070001', ['digits' => '2'], '0.08');
expect('floor', '0.289999', ['digits' => '2'], '0.28');
expect('floor', '-101', ['digits' => '-2'], '-200');
expect('ceil', '1e-20', ['digits' => '2'], '0.01');

foreach (['1e308,1e308' => 1e308, '1e16,1,-1e16' => 1 / 3, '1e308,1e308,-1e308,-1e308' => 0] as $list => $mean) {
    expect('average', $list, [], (string)$mean);
    expect('mathcalc', "avg($list)", [], (string)$mean);
}
foreach (['average', 'median', 'mode'] as $tag) {
    rejects($tag, str_repeat('1,', 4096) . '1');
}
