<?php

namespace Tests\Feature;

use App\Core\Files\FileStorage;
use App\Core\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FileStorageTest extends TestCase
{
    public function test_images_are_stored_privately_under_the_tenant_folder(): void
    {
        Storage::fake('local');
        [$a, $owner] = $this->makeInstitution('School A');

        $file = app(TenantContext::class)->runAs($a, fn () => app(FileStorage::class)->store(UploadedFile::fake()->image('photo.jpg', 800, 600), 'image'));

        $this->assertStringStartsWith("tenants/{$a->id}/image/", $file->path);
        Storage::disk('local')->assertExists($file->path);

        $this->actingAs($owner)->get("/files/{$file->uuid}")->assertOk();
    }

    public function test_other_schools_cannot_download_the_file(): void
    {
        Storage::fake('local');
        [$a] = $this->makeInstitution('School A');
        [, $ownerB] = $this->makeInstitution('School B');

        $file = app(TenantContext::class)->runAs($a, fn () => app(FileStorage::class)->store(UploadedFile::fake()->image('photo.png'), 'image'));

        $this->actingAs($ownerB)->get("/files/{$file->uuid}")->assertNotFound();
    }

    public function test_disguised_scripts_are_rejected(): void
    {
        Storage::fake('local');
        [$a] = $this->makeInstitution('School A');
        $evil = UploadedFile::fake()->createWithContent('photo.jpg', "<?php system(\$_GET['c']); ?>");

        $this->expectException(ValidationException::class);
        app(TenantContext::class)->runAs($a, fn () => app(FileStorage::class)->store($evil, 'image'));
    }

    public function test_disallowed_extensions_are_rejected(): void
    {
        Storage::fake('local');
        [$a] = $this->makeInstitution('School A');

        $this->expectException(ValidationException::class);
        app(TenantContext::class)->runAs($a, fn () => app(FileStorage::class)->store(UploadedFile::fake()->create('shell.php', 1), 'document'));
    }
}
