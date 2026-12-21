<?php

use MediaWiki\Parser\Parser;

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
