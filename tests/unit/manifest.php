<?php

// All manifest callbacks and autoload paths must exist; no Composer autoloader or script modules.
$manifest = json_decode(file_get_contents(dirname(__DIR__, 2) . '/extension.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($manifest['Hooks'] as $hook => $callback) { check(is_callable($callback), "manifest callback $hook"); }
foreach ($manifest['AutoloadClasses'] as $class => $file) { check(class_exists($class) && is_file(dirname(__DIR__, 2) . '/' . $file), "autoload $class"); }
check(!isset($manifest['load_composer_autoloader']), 'no Composer autoloader');
check(!isset($manifest['ResourceModules']['ext.EnhanceMarkup.scripts']), 'no JavaScript module');
$composer = json_decode(file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
check(array_diff(array_keys($composer['require']), ['php', 'ext-mbstring']) === [], 'no third-party runtime dependencies');
