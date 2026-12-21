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
