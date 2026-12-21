<?php

/** Minimal test doubles: these record framework calls, not a replacement MediaWiki parser. */
namespace MediaWiki\Html {
    final class Html {
        public static function element($tag, $attrs = [], $content = ''): string {
            return self::rawElement($tag, $attrs, htmlspecialchars((string)$content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }
        public static function rawElement($tag, $attrs = [], $content = ''): string {
            $html = '<' . $tag;
            foreach ($attrs as $name => $value) {
                $html .= ' ' . $name . '="' . htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }
            return $html . '>' . $content . '</' . $tag . '>';
        }
    }
}
namespace MediaWiki\Parser {
    class PPFrame {}
    class Parser {
        public array $hooks = [];
        public array $parsed = [];
        public array $styles = [];
        public int $expiry = 864000;
        public $parseCallback = null;
        public function setHook($tag, $callback): void { $this->hooks[$tag] = $callback; }
        public function getOutput(): self { return $this; }
        public function addModuleStyles(array $modules): void { foreach ($modules as $module) { $this->styles[$module] = true; } }
        public function updateCacheExpiry($seconds): void { $this->expiry = min($this->expiry, $seconds); }
        public function recursiveTagParse($text, $frame): string {
            $this->parsed[] = $text;
            if ($this->parseCallback) { return ($this->parseCallback)($text, $frame); }
            return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
    }
}
namespace MediaWiki\Output {
    class OutputPage {
        public array $styles = [];
        public function addModuleStyles(array $modules): void { foreach ($modules as $module) { $this->styles[$module] = true; } }
    }
}
namespace MediaWiki\Page {
    class ProperPageIdentity {
        public function __construct(private string $key) {}
        public function getDBkey(): string { return $this->key; }
    }
}
namespace MediaWiki {
    class MediaWikiServices {
        public static function getInstance(): self { return new self(); }
        public function getMainConfig(): object {
            return new class { public function get($key) { return 'UTC'; } };
        }
        public function getLinkRenderer(): object {
            return new class {
                public function makeLink($target, $text, $attrs = []): string {
                    return \MediaWiki\Html\Html::rawElement('a', ['href' => '/wiki/Category:' . rawurlencode($target->getDBkey())] + $attrs, $text->html);
                }
            };
        }
    }
}
namespace {
    class HtmlArmor { public function __construct(public string $html) {} }
    $root = dirname(__DIR__);
    $classes = json_decode(file_get_contents($root . '/extension.json'), true, 512, JSON_THROW_ON_ERROR)['AutoloadClasses'];
    spl_autoload_register(static function (string $class) use ($root, $classes): void {
        if (isset($classes[$class])) {
            require_once $root . '/' . $classes[$class];
        }
    });
    date_default_timezone_set('UTC');
}
