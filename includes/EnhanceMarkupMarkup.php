<?php

/** Convert shorthand before MediaWiki sanitizes and parses the generated tags. */
final class EnhanceMarkupMarkup {
    private static ?string $pattern = null;
    private static array $protectedTags = [];

    public static function transform(string $text, array $extensionTags): string {
        // Skip the full protection and replacement pattern on ordinary paragraphs.
        if (!preg_match('/\[|~~|,,|\^\^|\{\{\{|----|\*\*\*\*|____/', $text)) {
            return $text;
        }
        if (self::$pattern === null || self::$protectedTags !== $extensionTags) {
            self::$protectedTags = $extensionTags;
            $tags = implode('|', array_map(static fn($tag) => preg_quote($tag, '~'),
                array_merge(['nowiki', 'pre', 'code', 'source', 'syntaxhighlight', 'math'], $extensionTags)));
            // Opaque bodies are handled by their own callbacks. Preserve attributes and URL paths.
            $attribute = '(?:"[^"]*"|\x27[^\x27]*\x27|[^\x27">])*';
            $protected = '<(?P<opaque>' . $tags . ')\b' . $attribute . '(?<!/)>.*?(?:</(?P=opaque)\s*>|\z)';
            self::$pattern = '~(?:' . $protected . '|<!--[\s\S]*?(?:-->|\z)|<' . $attribute . '>'
                . '|https?://[^\s<>\[\]]+|\x7f[^\x7f]*\x7f)(*SKIP)(*F)'
                . '|(?P<rule>^[\t ]*(?:-{4,}|\*{4,}|_{4,})[\t ]*$)'
                . '|\[\*\*(?P<references>[\p{L}\p{N}_-]+)\]'
                . '|\[\*(?P<group>[\p{L}\p{N}_-]+)(?:[\t ]+(?P<named>[^\]]+))?\]'
                . '|\[\*[\t ]+(?P<reference>[^\]]+)\]'
                . '|(?P<break>\[br\])|(?P<hr>\[hr\])'
                . '|(?<!\x7e)\x7e\x7e(?!\x7e)(?P<strike>.*?)\x7e\x7e(?!\x7e)'
                . '|,,(?P<sub>.*?),,|\^\^(?P<sup>.*?)\^\^'
                . '|\{\{\{(?P<sign>[+-])(?P<size>[1-5]) (?P<font>.*?)\}\}\}~imsu';
        }
        $result = preg_replace_callback(self::$pattern, static function (array $m): string {
            if (!empty($m['rule']) || !empty($m['hr'])) { return '<hr>'; }
            if (!empty($m['break'])) { return '<br>'; }
            if (isset($m['references']) && $m['references'] !== '') {
                return '<references group="' . EnhanceMarkupValue::text($m['references']) . '" />';
            }
            if (isset($m['group']) && $m['group'] !== '') {
                $group = EnhanceMarkupValue::text($m['group']);
                return '<ref group="' . $group . '" name="' . $group . '">' . ($m['named'] ?? '') . '</ref>';
            }
            if (isset($m['reference']) && $m['reference'] !== '') { return '<ref>' . $m['reference'] . '</ref>'; }
            foreach (['strike' => ['~~', 's'], 'sub' => [',,', 'sub'], 'sup' => ['^^', 'sup']] as $key => [$prefix, $tag]) {
                if (str_starts_with($m[0], $prefix)) { return '<' . $tag . '>' . $m[$key] . '</' . $tag . '>'; }
            }
            $direction = $m['sign'] === '+' ? 'up' : 'down';
            return '<span class="em-size-' . $direction . '-' . $m['size'] . '">' . $m['font'] . '</span>';
        }, $text);
        // PCRE failure must not blank the page.
        return $result ?? $text;
    }
}
