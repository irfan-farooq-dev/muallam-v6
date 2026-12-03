<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * dev.muallam.com's PHP has no intl extension, and local PHP does, so code that needs it passes every test
 * here and then fails with a 500 on the server. Keep intl-only calls out of the app and its views.
 */
class NoIntlDependencyTest extends TestCase
{
    private const INTL_ONLY = '/\bNumber::(format|fileSize|currency|percentage|spell|spellOrdinal|ordinal|forHumans|abbreviate|parse|parseInt|parseFloat)\b|\b(NumberFormatter|IntlDateFormatter|Collator|Transliterator|ResourceBundle)\b|\bLocale::(getDisplay\w+|lookup|acceptFromHttp)\b/';

    public function test_the_app_does_not_call_functions_that_need_the_intl_extension(): void
    {
        $offenders = [];

        foreach (['app', 'resources/views', 'routes', 'config'] as $folder) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/'.$folder, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                foreach (file($file->getPathname()) as $number => $line) {
                    if (preg_match(self::INTL_ONLY, $line) === 1 && ! str_contains($line, '*')) {
                        $offenders[] = "{$folder}/".substr($file->getPathname(), strlen(dirname(__DIR__, 2).'/'.$folder) + 1).':'.($number + 1);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, 'These lines need the intl PHP extension, which the hosting server does not have.');
    }
}
