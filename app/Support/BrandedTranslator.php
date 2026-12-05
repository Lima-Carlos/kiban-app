<?php

namespace App\Support;

use Illuminate\Translation\Translator;

/**
 * The usual translator, plus "white label" (05/12/2026): for a company the Core marks so, every text that says
 * "Kiban" says the company name instead (CompanyBrand::neutral). Texts are unchanged for everybody else.
 */
class BrandedTranslator extends Translator
{
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        return is_string($line) && str_contains($line, 'Kiban') && app()->bound(CompanyBrand::class)
            ? app(CompanyBrand::class)->neutral($line)
            : $line;
    }

    /** A copy of the translator the framework built, with the same files, languages and settings. */
    public static function from(Translator $translator): self
    {
        $branded = new self($translator->getLoader(), $translator->getLocale());
        $branded->setFallback($translator->getFallback());

        return $branded;
    }
}
