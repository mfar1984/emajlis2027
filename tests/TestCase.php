<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Ujian ditulis dengan Bahasa Melayu sebagai bahasa asal laman. LanguageTest menguji bahasa asal yang sebenar.
     */
    protected function setUp(): void
    {
        parent::setUp();
        config(['site.default_locale' => 'ms']);
        app()->setLocale('ms');
    }
}
