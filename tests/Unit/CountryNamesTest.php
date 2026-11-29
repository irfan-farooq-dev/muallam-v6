<?php

namespace Tests\Unit;

use App\Services\CountryLookup;
use App\Support\CountryNames;
use PHPUnit\Framework\TestCase;

class CountryNamesTest extends TestCase
{
    public function test_country_codes_have_full_names_without_the_intl_extension(): void
    {
        $this->assertSame('Pakistan', CountryNames::for('PK'));
        $this->assertSame('United States of America', CountryNames::for('us'));
        $this->assertSame('United Kingdom', CountryLookup::countryName('GB'));
        $this->assertSame('Unknown', CountryLookup::countryName(null));
        $this->assertSame('ZZ', CountryLookup::countryName('ZZ'));
    }
}
