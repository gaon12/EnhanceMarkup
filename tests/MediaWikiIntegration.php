<?php

/** Run from MediaWiki: php maintenance/run.php extensions/EnhanceMarkup/tests/MediaWikiIntegration.php */
$installPath = getenv('MW_INSTALL_PATH') ?: dirname(__DIR__, 3);
require_once $installPath . '/maintenance/Maintenance.php';

use MediaWiki\Context\RequestContext;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;

class EnhanceMarkupIntegration extends Maintenance {
    public function execute() {
        $parser = MediaWikiServices::getInstance()->getParserFactory()->create();
        $options = ParserOptions::newFromAnon();
        $title = Title::newFromText('EnhanceMarkup integration tests');
        $passed = 0;
        $failed = [];
        $check = static function (bool $condition, string $label) use (&$passed, &$failed): void {
            if ($condition) { $passed++; } else { $failed[] = $label; }
        };
        $parse = static fn(string $text) => $parser->parse($text, $title, $options);
        $dom = static function (string $html): DOMXPath {
            $previous = libxml_use_internal_errors(true);
            $document = new DOMDocument();
            $document->loadHTML('<?xml encoding="utf-8" ?>' . $html);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            return new DOMXPath($document);
        };
        foreach ([
            '<urldecode>%3Cimg%20src=x%20onerror=alert(1)%3E</urldecode>',
            '<lower><IMG SRC=X ONERROR=ALERT(1)></lower>',
            '<unicode type=16 to=str>003C 0073 0063 0072 0069 0070 0074 003E</unicode>',
            '<mathcalc>"&lt;img src=x onerror=alert(1)&gt;"</mathcalc>',
        ] as $text) {
            $html = $parse($text)->getText();
            $xpath = $dom($html);
            $check($xpath->query('//img|//script|//@onerror|//@onclick')->length === 0, 'escaped text: ' . $text);
        }
        $output = $parse("<folding>Title||'''bold''' [[Main Page|link]]</folding>");
        $xpath = $dom($output->getText());
        $check($xpath->query('//details/summary')->length === 1, 'native disclosure');
        $check($xpath->query('//details//b')->length === 1 && $xpath->query('//details//a')->length === 1, 'disclosure rich text');
        $check(in_array('ext.EnhanceMarkup.styles', $output->getModuleStyles(), true), 'parser styles registered as an array');
        $output = $parse("<mvphrase direction=right speed=100>'''bold''' [[Main Page|link]]</mvphrase>");
        $xpath = $dom($output->getText());
        $check($xpath->query('//div[contains(@class,"em-move-right")]//b')->length === 1, 'motion preserves formatting');
        $check($xpath->query('//marquee|//script')->length === 0, 'motion has no script or marquee');
        $check(str_contains($output->getText(), '--em-duration:10s'), 'motion has bounded CSS duration');
        $output = $parse('<folding>outer||{{#tag:folding|inner{{!}}{{!}}body}}</folding>');
        $check($dom($output->getText())->query('//details//details')->length === 1, 'nested disclosure using #tag');

        foreach ([
            '<mathcalc>if(1&lt;2, sqrt(9)+2^3, 1/0)</mathcalc>' => '11',
            '<average>0</average> / <median>0</median> / <count value=0>1000</count>' => '0 / 0 / 3',
            '<unicode type=16 to=str>AC00 1F600</unicode>' => '가😀',
        ] as $text => $expected) {
            $output = $parse($text);
            $check(str_contains(html_entity_decode(strip_tags($output->getText()), ENT_QUOTES, 'UTF-8'), $expected), 'parsed output: ' . $text);
        }
        foreach ([
            '<wordcolor color="red;position:fixed">x</wordcolor>',
            '<progress_bar height="20px;position:fixed" />',
            '<ceil digits=-1000>1</ceil>',
            '<mathcalc>sqrt(-1)</mathcalc>',
        ] as $text) {
            $check(str_contains($parse($text)->getText(), 'error em-error'), 'safe error: ' . $text);
        }
        $output = $parse('https://example.test/a----b <nowiki>~~literal~~ [br]</nowiki>');
        $check(str_contains($output->getText(), 'https://example.test/a----b'), 'URL is intact');
        $check(str_contains($output->getText(), '~~literal~~ [br]'), 'nowiki is intact');
        $output = $parse("~~strike~~\n----\n{{{+2 large}}}");
        $xpath = $dom($output->getText());
        $check($xpath->query('//s')->length === 1 && $xpath->query('//hr')->length === 1, 'shorthand formatting');
        $check($xpath->query('//span[@class="em-size-up-2"]')->length === 1, 'font-size class');
        foreach (['<random>a|b</random>', '<draw range="-1000000000-1000000000" count=10 />', '<rdstr />'] as $text) {
            $check($parse($text)->getCacheExpiry() === 0, 'random output uncached');
        }
        $check($parse('<datetime />')->getCacheExpiry() <= 1, 'clock cache expiry');
        $output = $parse('<progress_bar percent=75 /><mdbadge type=build value=passing />');
        $xpath = $dom($output->getText());
        $check($xpath->query('//*[@role="progressbar" and @aria-valuenow="75"]')->length === 1, 'accessible progress');
        $check($xpath->query('//span[@class="mdbadge-value"]')->length === 1, 'badge classes');
        $page = RequestContext::getMain()->getOutput();
        $page->addParserOutput($parse('[[Category:EnhanceMarkup integration@@blur]]'));
        $links = implode('', array_merge(...array_values($page->getCategoryLinks())));
        $xpath = $dom($links);
        $check($xpath->query('//a[contains(@class,"em-blur")]')->length === 1, 'category blur class');
        $check(!str_contains(strip_tags($links), '@@blur') && str_contains($links, '@@blur'), 'category destination retained');

        $this->output("$passed integration checks passed, " . count($failed) . " failed.\n");
        if ($failed) { $this->fatalError(implode("\n", $failed)); }
    }
}

$maintClass = EnhanceMarkupIntegration::class;
require_once RUN_MAINTENANCE_IF_MAIN;
