<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    /**
     * The `public` disk is faked for every test, so no test can ever read, write or
     * delete the real `storage/app/public` (e.g. the tool delete test removes `tools/{id}`).
     * The fake keeps the configured `url`, so image URLs stay absolute like in production.
     * A test that needs a fresh disk mid-test can call `Storage::fake('public', [...])` again
     * (pass the same `url` if it asserts URLs).
     */
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public', ['url' => config('filesystems.disks.public.url')]);
    }
}
