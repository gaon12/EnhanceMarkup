<?php

use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Output\OutputPage;
use MediaWiki\Page\ProperPageIdentity;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;

/** Registration and rendering of the public EnhanceMarkup tags. */
final class EnhanceMarkupHooks {
    use EnhanceMarkupDateTags;
    use EnhanceMarkupNumberTags;
    use EnhanceMarkupTextTags;
    use EnhanceMarkupRandomTags;
    use EnhanceMarkupDisplayTags;

    private const STYLE_MODULE = 'ext.EnhanceMarkup.styles';
    public const TAGS = [
        'random' => 'randomRender', 'imagelink' => 'imagelinkRender',
        'pi' => 'piRender', 'log2' => 'log2Render', 'euler' => 'eulerRender', 'sqrt2' => 'sqrt2Render',
        'datecalc' => 'datecalcRender', 'float' => 'floatRender', 'vertical' => 'verticalRender',
        'draw' => 'drawRender', 'average' => 'averageRender', 'median' => 'medianRender', 'mode' => 'modeRender',
        'colorpalette' => 'colorpaletteRender', 'age' => 'ageRender', 'date' => 'dateRender',
        'datetime' => 'datetimeRender', 'dday' => 'ddayRender', 'mathcalc' => 'mathcalcRender',
        'mvphrase' => 'mvphraseRender', 'urlencode' => 'urlencodeRender', 'urldecode' => 'urldecodeRender',
        'leapyear' => 'leapYearRender', 'dayofweek' => 'dayOfWeekRender', 'blur' => 'blurRender',
        'hash' => 'hashRender', 'rdstr' => 'randomStringRender', 'folding' => 'foldingRender',
        'svrtime' => 'svrTimeRender', 'mdbadge' => 'mdbadgeRender', 'ascii' => 'asciiRender',
        'unicode' => 'unicodeRender', 'len' => 'lenRender', 'count' => 'countRender',
        'upper' => 'upperRender', 'lower' => 'lowerRender', 'isupper' => 'isupperRender', 'islower' => 'islowerRender',
        'ceil' => 'ceilRender', 'round' => 'roundRender', 'floor' => 'floorRender',
        'reverse' => 'reverseRender', 'rmspaces' => 'rmspacesRender', 'sort-asc' => 'sortAscRender',
        'sort-desc' => 'sortDescRender', 'wordcolor' => 'wordColorRender', 'wordclr' => 'wordColorRender',
        'progress_bar' => 'progressBarRender',
    ];
    private const RICH_TAGS = [
        'random', 'imagelink', 'float', 'vertical', 'colorpalette', 'mvphrase',
        'blur', 'folding', 'mdbadge', 'wordcolor', 'wordclr', 'progress_bar',
    ];
    private static int $renderDepth = 0;

    public static function onParserFirstCallInit(Parser $parser): void {
        foreach (self::TAGS as $tag => $method) {
            $parser->setHook($tag, static fn($input, array $args, Parser $parser, PPFrame $frame) =>
                self::renderTag($tag, $input, $args, $parser, $frame));
        }
    }

    /** Single safety boundary: plain results are text; only designated handlers emit HTML. */
    public static function renderTag(string $tag, ?string $input, array $args, Parser $parser, PPFrame $frame): string {
        if (self::$renderDepth >= 32) { return self::error('Tags are nested too deeply.'); }
        self::$renderDepth++;
        try {
            $input ??= '';
            if (!isset(self::TAGS[$tag])) { throw new InvalidArgumentException('Unknown EnhanceMarkup tag.'); }
            $bytes = strlen($input);
            foreach ($args as $value) { $bytes += strlen((string)$value); }
            if ($bytes > 65536 || count($args) > 64 || !mb_check_encoding($input, 'UTF-8')) {
                throw new InvalidArgumentException('Tag input is too large or is not valid UTF-8.');
            }
            $result = self::{self::TAGS[$tag]}($input, $args, $parser, $frame);
            if (is_float($result) && !is_finite($result)) { throw new InvalidArgumentException('Result is outside the finite number range.'); }
            return in_array($tag, self::RICH_TAGS, true) ? (string)$result : EnhanceMarkupValue::text($result);
        } catch (InvalidArgumentException $error) {
            return self::error($error->getMessage());
        } catch (ArithmeticError | ValueError $error) {
            return self::error('Invalid numeric value or operation.');
        } finally {
            self::$renderDepth--;
        }
    }

    private static function error(string $message): string {
        return Html::element('span', ['class' => 'error em-error'], 'Error: ' . $message);
    }

    public static function onParserBeforeInternalParse(Parser $parser, &$text, $stripState): void {
        static $tagNames = null;
        $tagNames ??= array_keys(self::TAGS);
        $result = EnhanceMarkupMarkup::transform($text, $tagNames);
        if ($result !== $text || preg_match('/<(?:del|s)\b/i', $text)) {
            self::styles($parser);
        }
        $text = $result;
    }

    public static function onOutputPageRenderCategoryLink(
        OutputPage $outputPage, ProperPageIdentity $categoryTitle, string $text, ?string &$link
    ): void {
        if (!str_ends_with($categoryTitle->getDBkey(), '@@blur') || $link !== null) { return; }
        $outputPage->addModuleStyles([self::STYLE_MODULE]);
        // Hide only the label suffix. Membership and destination remain the same category.
        $label = preg_replace('/@@blur$/D', '', $text);
        $link = MediaWikiServices::getInstance()->getLinkRenderer()->makeLink(
            $categoryTitle, new HtmlArmor($label), ['class' => 'em-blur blur']
        );
    }
}
