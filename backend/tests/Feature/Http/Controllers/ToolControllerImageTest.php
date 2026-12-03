<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Tool;
use App\Models\ToolImage;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\InteractsWithToolApi;
use Tests\TestCase;

class ToolControllerImageTest extends TestCase
{
    use InteractsWithToolApi;
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function png(string $name = 'shot.png', int $kilobytes = 100): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes, 'image/png');
    }

    /**
     * A tool image with a real file on the fake disk.
     */
    private function storedImage(Tool $tool, string $name, int $sortOrder = 0): ToolImage
    {
        $path = "tools/{$tool->id}/{$name}";
        Storage::disk('public')->put($path, 'file contents');

        return ToolImage::factory()->for($tool)->create(['path' => $path, 'original_name' => $name, 'sort_order' => $sortOrder]);
    }

    /**
     * Tool owned by a fresh user, ready for update requests.
     *
     * @return array{User, Tool}
     */
    private function toolWithCreator(): array
    {
        $creator = User::factory()->create();

        return [$creator, Tool::factory()->for($creator, 'creator')->create()];
    }

    public function test_create_stores_the_files_and_rows_in_upload_order(): void
    {
        $user = User::factory()->create();

        $response = $this->postTool($user, $this->validToolPayload([
            'images' => [$this->png('first.png', 40), $this->png('second.png', 80)],
        ]));

        $response->assertCreated();
        $tool = Tool::where('name', 'Some New Tool')->sole();
        $images = $tool->images;
        $this->assertSame(['first.png', 'second.png'], $images->pluck('original_name')->all());
        $this->assertSame([1, 2], $images->pluck('sort_order')->all());
        foreach ($images as $image) {
            $this->assertStringStartsWith("tools/{$tool->id}/", $image->path);
            Storage::disk('public')->assertExists($image->path);
        }
        $this->assertCount(2, Storage::disk('public')->allFiles());
        $response->assertJsonCount(2, 'images');
        $response->assertJsonPath('images.0.id', $images[0]->id);
        $response->assertJsonPath('images.0.original_name', 'first.png');
        $this->assertStringEndsWith("/storage/{$images[0]->path}", $response->json('images.0.url'));
        $response->assertJsonPath('image.id', $images[0]->id);
    }

    public function test_create_without_images_returns_an_empty_list(): void
    {
        $response = $this->postTool(User::factory()->create(), $this->validToolPayload());

        $response->assertCreated();
        $response->assertJsonPath('images', []);
        $response->assertJsonPath('image', null);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_update_adds_new_images_after_the_existing_ones(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        $existing = $this->storedImage($tool, 'old.png', 3);

        $response = $this->putTool($creator, $tool, $this->validToolPayload(['images' => [$this->png('new.png')]]));

        $response->assertOk();
        $this->assertSame([$existing->id, $tool->images()->where('original_name', 'new.png')->value('id')], $response->json('images.*.id'));
        $this->assertSame([3, 4], $tool->images()->pluck('sort_order')->all());
        Storage::disk('public')->assertExists($existing->path);
        $this->assertCount(2, Storage::disk('public')->allFiles("tools/{$tool->id}"));
    }

    public function test_update_without_image_fields_keeps_the_existing_images(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        $image = $this->storedImage($tool, 'keep.png');

        $response = $this->putTool($creator, $tool, $this->validToolPayload());

        $response->assertOk();
        $this->assertModelExists($image);
        Storage::disk('public')->assertExists($image->path);
    }

    public function test_removed_images_are_deleted_from_the_database_and_the_disk(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        $removed = $this->storedImage($tool, 'remove.png', 1);
        $kept = $this->storedImage($tool, 'keep.png', 2);

        $response = $this->putTool($creator, $tool, $this->validToolPayload(['remove_image_ids' => [$removed->id]]));

        $response->assertOk();
        $response->assertJsonCount(1, 'images');
        $response->assertJsonPath('images.0.id', $kept->id);
        $this->assertModelMissing($removed);
        Storage::disk('public')->assertMissing($removed->path);
        $this->assertModelExists($kept);
        Storage::disk('public')->assertExists($kept->path);
    }

    public function test_a_tool_can_be_filled_to_five_by_replacing_one_image(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        $images = collect(range(1, 5))->map(fn (int $n) => $this->storedImage($tool, "old{$n}.png", $n));

        $response = $this->putTool($creator, $tool, $this->validToolPayload([
            'remove_image_ids' => [$images[0]->id],
            'images' => [$this->png('replacement.png')],
        ]));

        $response->assertOk();
        $response->assertJsonCount(5, 'images');
    }

    public function test_remove_image_ids_of_another_tool_are_rejected_and_nothing_is_deleted(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        $foreign = $this->storedImage(Tool::factory()->create(), 'foreign.png');

        $response = $this->putTool($creator, $tool, $this->validToolPayload(['remove_image_ids' => [$foreign->id]]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('remove_image_ids.0');
        $this->assertModelExists($foreign);
        Storage::disk('public')->assertExists($foreign->path);
    }

    public function test_someone_else_cannot_upload_or_remove_images(): void
    {
        $tool = Tool::factory()->create();
        $image = $this->storedImage($tool, 'protected.png');
        $other = User::factory()->create();

        $response = $this->putTool($other, $tool, $this->validToolPayload([
            'images' => [$this->png()],
            'remove_image_ids' => [$image->id],
        ]));

        $response->assertForbidden();
        $this->assertModelExists($image);
        Storage::disk('public')->assertExists($image->path);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function invalidFiles(): array
    {
        return [
            'svg' => ['logo.svg', 'image/svg+xml', 10],
            'gif' => ['anim.gif', 'image/gif', 10],
            'pdf' => ['doc.pdf', 'application/pdf', 10],
            'php disguised as png name' => ['shell.php', 'application/x-php', 10],
            'over 5 MB' => ['huge.png', 'image/png', 5121],
        ];
    }

    #[DataProvider('invalidFiles')]
    public function test_invalid_files_are_rejected_and_nothing_is_stored(string $name, string $mime, int $kilobytes): void
    {
        $response = $this->postTool(User::factory()->create(), $this->validToolPayload([
            'images' => [UploadedFile::fake()->create($name, $kilobytes, $mime)],
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('images.0');
        $this->assertDatabaseCount('tools', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function allowedFiles(): array
    {
        return [
            'jpg' => ['photo.jpg', 'image/jpeg'],
            'jpeg' => ['photo.jpeg', 'image/jpeg'],
            'png' => ['photo.png', 'image/png'],
            'webp' => ['photo.webp', 'image/webp'],
        ];
    }

    #[DataProvider('allowedFiles')]
    public function test_jpg_jpeg_png_and_webp_are_accepted(string $name, string $mime): void
    {
        $response = $this->postTool(User::factory()->create(), $this->validToolPayload([
            'images' => [UploadedFile::fake()->create($name, 50, $mime)],
        ]));

        $response->assertCreated();
        $response->assertJsonPath('images.0.original_name', $name);
    }

    public function test_an_image_of_exactly_5_mb_is_accepted(): void
    {
        $response = $this->postTool(User::factory()->create(), $this->validToolPayload([
            'images' => [$this->png('limit.png', 5120)],
        ]));

        $response->assertCreated();
    }

    public function test_a_sixth_image_is_rejected_on_create(): void
    {
        $images = array_map(fn (int $n) => $this->png("shot{$n}.png", 10), range(1, 6));

        $response = $this->postTool(User::factory()->create(), $this->validToolPayload(['images' => $images]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('images');
        $this->assertDatabaseCount('tools', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_limit_counts_existing_images_on_update(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        foreach (range(1, 4) as $n) {
            $this->storedImage($tool, "old{$n}.png", $n);
        }

        $response = $this->putTool($creator, $tool, $this->validToolPayload([
            'images' => [$this->png('a.png'), $this->png('b.png')],
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['images' => 'Един инструмент може да има най-много 5 снимки.']);
        $this->assertCount(4, $tool->images);
        $this->assertCount(4, Storage::disk('public')->allFiles());
    }

    public function test_image_errors_are_in_bulgarian(): void
    {
        $response = $this->postTool(User::factory()->create(), $this->validToolPayload([
            'images' => [UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'), $this->png('huge.png', 5121)],
        ]));

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'images.0' => 'Полето „Снимка“ трябва да е изображение.',
            'images.1' => 'Файлът „Снимка“ не може да е по-голям от 5120 KB.',
        ]);
    }

    public function test_deleting_a_tool_removes_its_image_folder(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        $this->storedImage($tool, 'a.png');
        $this->storedImage($tool, 'b.png');
        $other = Tool::factory()->create();
        $otherImage = $this->storedImage($other, 'other.png');

        $response = $this->actingAs($creator)->deleteJson("/api/tools/{$tool->id}");

        $response->assertNoContent();
        $this->assertSame([], Storage::disk('public')->allFiles("tools/{$tool->id}"));
        Storage::disk('public')->assertExists($otherImage->path);
        $this->assertDatabaseMissing('tool_images', ['tool_id' => $tool->id]);
    }

    public function test_a_failed_create_leaves_no_orphan_files_and_no_tool(): void
    {
        $created = 0;
        ToolImage::creating(function () use (&$created): void {
            if (++$created === 2) {
                throw new RuntimeException('Simulated failure after the first file was written.');
            }
        });

        $response = $this->postTool(User::factory()->create(), $this->validToolPayload([
            'images' => [$this->png('one.png'), $this->png('two.png')],
        ]));

        $response->assertStatus(500);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('tools', 0);
        $this->assertDatabaseCount('tool_images', 0);
    }

    public function test_a_failed_update_removes_new_files_and_keeps_the_old_ones(): void
    {
        [$creator, $tool] = $this->toolWithCreator();
        $tool->update(['name' => 'Before']);
        $toRemove = $this->storedImage($tool, 'remove.png', 1);
        $toKeep = $this->storedImage($tool, 'keep.png', 2);
        ToolImage::creating(function (): void {
            throw new RuntimeException('Simulated failure while adding a new image.');
        });

        $response = $this->putTool($creator, $tool, $this->validToolPayload([
            'name' => 'After',
            'images' => [$this->png('new.png')],
            'remove_image_ids' => [$toRemove->id],
        ]));

        $response->assertStatus(500);
        $this->assertEqualsCanonicalizing([$toRemove->path, $toKeep->path], Storage::disk('public')->allFiles());
        $this->assertModelExists($toRemove);
        $this->assertModelExists($toKeep);
        $this->assertDatabaseHas('tools', ['id' => $tool->id, 'name' => 'Before']);
    }

    public function test_the_list_shows_only_the_first_image_of_each_tool(): void
    {
        $withImages = Tool::factory()->create();
        $this->storedImage($withImages, 'second.png', 2);
        $first = $this->storedImage($withImages, 'first.png', 1);
        $withoutImages = Tool::factory()->create();

        $response = $this->actingAs(User::factory()->create())->getJson('/api/tools');

        $response->assertOk();
        $byId = collect($response->json('data'))->keyBy('id');
        $this->assertSame($first->id, $byId[$withImages->id]['image']['id']);
        $this->assertSame(['id', 'url', 'original_name', 'size'], array_keys($byId[$withImages->id]['image']));
        $this->assertNull($byId[$withoutImages->id]['image']);
        $response->assertJsonMissingPath('data.0.images');
        $response->assertJsonMissingPath('data.1.images');
    }

    public function test_show_returns_all_images_in_display_order(): void
    {
        $tool = Tool::factory()->create();
        $second = $this->storedImage($tool, 'second.png', 2);
        $first = $this->storedImage($tool, 'first.png', 1);

        $response = $this->actingAs(User::factory()->create())->getJson("/api/tools/{$tool->id}");

        $response->assertOk();
        $this->assertSame([$first->id, $second->id], $response->json('images.*.id'));
        $response->assertJsonPath('image.id', $first->id);
    }
}
