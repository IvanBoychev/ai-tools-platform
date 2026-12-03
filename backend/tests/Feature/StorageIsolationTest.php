<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageIsolationTest extends TestCase
{
    public function test_the_public_disk_is_faked_for_every_test(): void
    {
        $root = str_replace('\\', '/', Storage::disk('public')->path(''));

        $this->assertStringContainsString('storage/framework/testing/disks/public', $root);
        $this->assertStringNotContainsString('storage/app/public', $root);
    }
}
