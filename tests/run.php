<?php

require __DIR__ . '/bootstrap.php';
ini_set('memory_limit', '128M');

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;

error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$passed = 0;
$failed = 0;
function check(bool $condition, string $label): void {
    global $passed, $failed;
    if ($condition) { $passed++; } else { $failed++; fwrite(STDERR, "FAIL: $label\n"); }
}
function render(string $tag, ?string $input = '', array $args = [], ?Parser $parser = null): string {
    $parser ??= new Parser();
    EnhanceMarkupHooks::onParserFirstCallInit($parser);
    return ($parser->hooks[$tag])($input, $args, $parser, new PPFrame());
}
function expect(string $tag, ?string $input, array $args, string $expected): void {
    $actual = render($tag, $input, $args);
    check($actual === $expected, "$tag: " . json_encode([$input, $args, $actual, $expected], JSON_UNESCAPED_UNICODE));
}
function rejects(string $tag, ?string $input = '', array $args = []): void {
    check(str_contains(render($tag, $input, $args), 'class="error em-error"'), "$tag rejects invalid input");
}

// All manifest callbacks and autoload paths must exist; no Composer autoloader or script modules.
$manifest = json_decode(file_get_contents(dirname(__DIR__) . '/extension.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($manifest['Hooks'] as $hook => $callback) { check(is_callable($callback), "manifest callback $hook"); }
foreach ($manifest['AutoloadClasses'] as $class => $file) { check(class_exists($class) && is_file(dirname(__DIR__) . '/' . $file), "autoload $class"); }
check(!isset($manifest['load_composer_autoloader']), 'no Composer autoloader');
check(!isset($manifest['ResourceModules']['ext.EnhanceMarkup.scripts']), 'no JavaScript module');
$composer = json_decode(file_get_contents(dirname(__DIR__) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
check(array_diff(array_keys($composer['require']), ['php', 'ext-mbstring']) === [], 'no third-party runtime dependencies');

foreach ([
    ['average', '0', [], '0'], ['median', '0', [], '0'], ['mode', '0', [], '0'],
    ['average', '1,2,3', [], '2'], ['median', '4,1,2,3', [], '2.5'], ['mode', 'a,b,a,c,b', [], 'a, b'],
    ['count', '1000', ['value' => '0'], '3'], ['count', 'test', ['value' => ''], '0'],
    ['pi', '0', [], '3'], ['pi', '2', [], '3.14'], ['sqrt2', '3', [], '1.414'], ['log2', '3', [], '0.693'],
    ['euler', '3', [], '2.718'], ['ceil', '1.231', ['digits' => '2'], '1.24'],
    ['floor', '-1.231', ['digits' => '2'], '-1.24'], ['round', '1234', ['digits' => '-2'], '1200'],
    ['len', '가😀0', [], '3'], ['upper', 'abc', [], 'ABC'], ['lower', 'ABC', [], 'abc'],
    ['reverse', '가😀0', [], '0😀가'], ['sort-asc', 'cba', [], 'abc'], ['sort-desc', 'abc', [], 'cba'],
    ['rmspaces', " 가\t나\n ", [], '가나'], ['isupper', 'ABC', [], 'True'], ['islower', 'abc', [], 'True'],
    ['isupper', '123', [], 'False'], ['islower', '', [], 'False'],
    ['urlencode', '가 a+', [], '%EA%B0%80+a%2B'], ['urldecode', 'a%2Bb+c', [], 'a+b c'],
    ['leapyear', '2000', [], 'True'], ['leapyear', '1900', [], 'False'], ['leapyear', '2024', [], 'True'],
    ['dayofweek', '2024-02-29', [], 'Thu'], ['hash', 'test', ['type' => 'sha256'], hash('sha256', 'test')],
    ['ascii', '0 65 255', ['type' => '10', 'to' => '16'], '0, 41, FF'],
    ['ascii', '0 A', ['type' => 'str', 'to' => '10'], '48, 65'],
    ['ascii', '0x41', ['type' => '16', 'to' => 'str'], 'A'],
    ['unicode', 'U+AC00 1F600', ['type' => '16', 'to' => 'str'], '가😀'],
    ['unicode', '가 😀', ['type' => 'str', 'to' => '16'], 'U+AC00, U+1F600'],
    ['unicode', '0', ['type' => 'str', 'to' => '16'], 'U+30'],
    ['unicode', '0000', ['type' => '16', 'to' => 'str'], "\0"],
    ['datecalc', '2024-02-28 + 1 day', [], '2024-02-29 00:00:00'],
    ['datecalc', '2024-01-01T00:00:00+09:00 + 1 day', [], '2024-01-02 00:00:00'],
] as [$tag, $input, $args, $expected]) { expect($tag, $input, $args, $expected); }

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

// Rich tags delegate body parsing and load CSS only where needed.
$parser = new Parser(); $parser->parseCallback = static fn($text) => '<b>parsed</b>';
$folding = render('folding', '제목||내용', [], $parser);
check(str_contains($folding, '<details') && str_contains($folding, '<summary') && str_contains($folding, '<b>parsed</b>'), 'native disclosure preserves parsed markup');
check($parser->parsed === ['제목', '내용'] && count($parser->styles) === 1, 'disclosure parses both parts and adds one CSS module');
$parser = new Parser(); render('random', 'left|right', ['range' => '1'], $parser); check($parser->parsed === ['right'], 'only selected random branch is parsed');
$parser = new Parser(); render('pi', null, [], $parser); check($parser->styles === [], 'plain math needs no CSS');
$parser = new Parser(); render('imagelink', 'Page$1 [[File:A.png|link=Old]]', [], $parser);
check($parser->parsed === ['[[File:A.png|link=Page$1]]'], 'image links parsed and replacement dollar signs preserved');
$parser = new Parser();
$parser->parseCallback = static fn($text, $frame) => EnhanceMarkupHooks::renderTag('blur', 'x', [], $GLOBALS['recursiveParser'], $frame);
$GLOBALS['recursiveParser'] = $parser;
check(str_contains(render('blur', 'x', [], $parser), 'nested too deeply'), 'tag recursion is bounded');
unset($GLOBALS['recursiveParser']);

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

$transform = static fn($text) => EnhanceMarkupMarkup::transform($text, array_keys(EnhanceMarkupHooks::TAGS));
foreach ([
    'https://example.test/a----b', '<nowiki>~~x~~ [br]</nowiki>', '<pre>----\n[br]</pre>',
    '<code>~~x~~</code>', '<syntaxhighlight lang="php">[br]</syntaxhighlight>',
    '<span title="~~x~~ [br]">text</span>', '<!-- [br] ~~x~~ -->', '~~~', '~~~~',
    '<mathcalc>2**4</mathcalc>', '<urldecode>%3Cscript%3E</urldecode>',
] as $text) { check($transform($text) === $text, 'opaque markup preserved: ' . $text); }
foreach ([
    '~~text~~' => '<s>text</s>', ',,x,,' => '<sub>x</sub>', '^^x^^' => '<sup>x</sup>',
    '[br][hr]' => '<br><hr>', 'a----b' => 'a----b', '----' => '<hr>',
    '[*A note]' => '<ref group="A" name="A">note</ref>', '[*A]' => '<ref group="A" name="A"></ref>',
    '[**0]' => '<references group="0" />', '[* note]' => '<ref>note</ref>',
    '{{{+2 text}}}' => '<span class="em-size-up-2">text</span>',
] as $text => $expected) { check($transform($text) === $expected, 'markup conversion: ' . $text); }

$page = new MediaWiki\Output\OutputPage(); $category = new MediaWiki\Page\ProperPageIdentity('A&B@@blur'); $link = null;
EnhanceMarkupHooks::onOutputPageRenderCategoryLink($page, $category, 'A&amp;B@@blur', $link);
check(str_contains($link, 'A&amp;B</a>') && str_contains($link, '%40%40blur') && str_contains($link, 'em-blur'), 'blurred category retains destination, safely changes label');
check(count($page->styles) === 1, 'category hook loads CSS');
$link = '<a>another extension</a>';
EnhanceMarkupHooks::onOutputPageRenderCategoryLink($page, $category, 'A&amp;B@@blur', $link);
check($link === '<a>another extension</a>', 'category hook respects another extension override');

echo "$passed checks passed, $failed failed.\n";
exit($failed ? 1 : 0);
