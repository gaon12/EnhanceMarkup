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

$groups = ['manifest', 'tags', 'validation', 'math', 'random', 'rendering', 'dates', 'markup'];
$selected = array_unique(array_slice($argv, 1)) ?: $groups;
if (array_diff($selected, $groups)) {
    fwrite(STDERR, "Choose test groups from " . implode(', ', $groups) . "\n");
    exit(2);
}

foreach ($selected as $group) {
    require __DIR__ . "/unit/$group.php";
}

echo "$passed checks passed, $failed failed.\n";
exit($failed ? 1 : 0);
