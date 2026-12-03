<?php

namespace Tests\Feature\Models;

use App\Models\Tool;
use App\Models\ToolImage;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ToolImageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_url_is_the_public_disk_url_of_the_path(): void
    {
        $image = ToolImage::factory()->make(['path' => 'tools/7/screenshot.png']);

        $this->assertSame(
            config('filesystems.disks.public.url').'/tools/7/screenshot.png',
            $image->url,
        );
    }

    public function test_size_and_sort_order_are_integers(): void
    {
        $image = ToolImage::factory()->create(['size' => 2048, 'sort_order' => 3])->fresh();

        $this->assertSame(2048, $image->size);
        $this->assertSame(3, $image->sort_order);
    }

    public function test_sort_order_defaults_to_zero(): void
    {
        $tool = Tool::factory()->create();

        $image = $tool->images()->create(['path' => 'tools/1/a.png', 'original_name' => 'a.png', 'size' => 10]);

        $this->assertSame(0, $image->fresh()->sort_order);
    }

    public function test_tool_relation_returns_the_tool(): void
    {
        $image = ToolImage::factory()->create();

        $this->assertTrue($image->tool->is(Tool::findOrFail($image->tool_id)));
    }
}
