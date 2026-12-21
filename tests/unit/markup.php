<?php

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
    '****' => '<hr>', '____' => '<hr>',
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

$plain = 'A plain paragraph with no short syntax.';
check($transform($plain) === $plain, 'plain text stays unchanged');
$custom = '<custom>[br]</custom>';
check(EnhanceMarkupMarkup::transform($custom, ['custom']) === $custom, 'protect the current tag list');
check($transform($custom) === '<custom><br></custom>', 'restore the normal tag list');

$parser = new MediaWiki\Parser\Parser();
EnhanceMarkupHooks::onParserBeforeInternalParse($parser, $plain, null);
check($parser->styles === [], 'plain pages need no styles');
$strike = '<del>removed</del>';
EnhanceMarkupHooks::onParserBeforeInternalParse($parser, $strike, null);
check(isset($parser->styles['ext.EnhanceMarkup.styles']), 'native deletion still loads styles');
