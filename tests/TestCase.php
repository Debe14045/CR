<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Unggahan dari test tidak boleh masuk ke folder lampiran asli.
        Storage::fake('local');
        Storage::fake('public');
    }
}
