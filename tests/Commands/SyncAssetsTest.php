<?php

namespace Tests\Commands;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FilesystemOperator;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Eloquent\Assets\AssetContainerModel;
use Statamic\Eloquent\Assets\AssetModel;
use Statamic\Facades\File;
use Statamic\Filesystem\Manager;
use Tests\TestCase;

class SyncAssetsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.disks.test' => [
            'driver' => 'local',
            'root' => __DIR__.'/tmp',
        ]]);

        AssetContainerModel::create([
            'handle' => 'test',
            'title' => 'Test',
            'disk' => 'test',
            'settings' => [],
        ]);
    }

    protected function tearDown(): void
    {
        app('files')->deleteDirectory(__DIR__.'/tmp');
        app('files')->deleteDirectory(__DIR__.'/tmp-other');
        parent::tearDown();
    }

    #[Test]
    public function it_adds_new_root_level_file_to_the_database()
    {
        Storage::disk('test')->put('hero.webp', 'fake image data');

        $this->artisan('statamic:eloquent:sync-assets')->assertExitCode(0);

        $this->assertDatabaseHas('assets_meta', [
            'container' => 'test',
            'path' => 'hero.webp',
        ]);
    }

    #[Test]
    public function it_adds_new_nested_folder_file_to_the_database()
    {
        Storage::disk('test')->put('img/landing-page/hero.webp', 'fake image data');

        $this->artisan('statamic:eloquent:sync-assets')->assertExitCode(0);

        $this->assertDatabaseHas('assets_meta', [
            'container' => 'test',
            'path' => 'img/landing-page/hero.webp',
        ]);
    }

    #[Test]
    public function it_does_not_delete_existing_nested_folder_assets_from_the_database()
    {
        Storage::disk('test')->put('img/landing-page/hero.webp', 'fake image data');

        AssetModel::create([
            'container' => 'test',
            'folder' => 'img/landing-page',
            'basename' => 'hero.webp',
            'filename' => 'hero',
            'extension' => 'webp',
            'path' => 'img/landing-page/hero.webp',
            'meta' => [],
        ]);

        $this->artisan('statamic:eloquent:sync-assets')->assertExitCode(0);

        $this->assertDatabaseHas('assets_meta', [
            'container' => 'test',
            'path' => 'img/landing-page/hero.webp',
        ]);
    }

    #[Test]
    public function it_deletes_stale_nested_folder_assets_from_the_database()
    {
        // folder exists on disk with one current file and one that was deleted
        Storage::disk('test')->put('img/landing-page/current.png', 'fake image data');

        AssetModel::create([
            'container' => 'test',
            'folder' => 'img/landing-page',
            'basename' => 'current.png',
            'filename' => 'current',
            'extension' => 'png',
            'path' => 'img/landing-page/current.png',
            'meta' => [],
        ]);

        AssetModel::create([
            'container' => 'test',
            'folder' => 'img/landing-page',
            'basename' => 'old-file.svg',
            'filename' => 'old-file',
            'extension' => 'svg',
            'path' => 'img/landing-page/old-file.svg',
            'meta' => [],
        ]);

        $this->artisan('statamic:eloquent:sync-assets')->assertExitCode(0);

        $this->assertDatabaseMissing('assets_meta', [
            'container' => 'test',
            'path' => 'img/landing-page/old-file.svg',
        ]);

        $this->assertDatabaseHas('assets_meta', [
            'container' => 'test',
            'path' => 'img/landing-page/current.png',
        ]);
    }

    #[Test]
    public function it_deletes_stale_root_level_assets_from_the_database()
    {
        Storage::disk('test')->put('current.png', 'fake image data');

        AssetModel::create([
            'container' => 'test',
            'folder' => '/',
            'basename' => 'current.png',
            'filename' => 'current',
            'extension' => 'png',
            'path' => 'current.png',
            'meta' => [],
        ]);

        AssetModel::create([
            'container' => 'test',
            'folder' => '/',
            'basename' => 'old-file.svg',
            'filename' => 'old-file',
            'extension' => 'svg',
            'path' => 'old-file.svg',
            'meta' => [],
        ]);

        $this->artisan('statamic:eloquent:sync-assets')->assertExitCode(0);

        $this->assertDatabaseMissing('assets_meta', [
            'container' => 'test',
            'path' => 'old-file.svg',
        ]);

        $this->assertDatabaseHas('assets_meta', [
            'container' => 'test',
            'path' => 'current.png',
        ]);
    }

    #[Test]
    public function it_keeps_assets_when_a_folder_is_missing_from_the_listing_but_the_file_exists()
    {
        $asset = AssetModel::create([
            'container' => 'test',
            'folder' => 'img/landing-page',
            'basename' => 'hero.webp',
            'filename' => 'hero',
            'extension' => 'webp',
            'path' => 'img/landing-page/hero.webp',
            'meta' => [],
        ]);

        $filesystem = Mockery::mock(FilesystemOperator::class);
        $filesystem->shouldReceive('listContents')
            ->andReturn(new DirectoryListing([]));
        $filesystem->shouldReceive('fileExists')
            ->with($asset->path)
            ->andReturnTrue();

        $disk = Mockery::mock();
        $disk->shouldReceive('filesystem')->andReturn($filesystem);
        $disk->shouldReceive('getFolders')->andReturn(collect());

        File::shouldReceive('disk')->andReturn($disk);

        try {
            $this->artisan('statamic:eloquent:sync-assets')->assertExitCode(0);

            $this->assertDatabaseHas('assets_meta', [
                'container' => 'test',
                'path' => $asset->path,
            ]);
        } finally {
            File::clearResolvedInstance(Manager::class);
        }
    }

    #[Test]
    public function it_does_not_delete_assets_from_another_container_when_a_folder_is_missing()
    {
        config(['filesystems.disks.other' => [
            'driver' => 'local',
            'root' => __DIR__.'/tmp-other',
        ]]);

        AssetContainerModel::create([
            'handle' => 'other',
            'title' => 'Other',
            'disk' => 'other',
            'settings' => [],
        ]);

        Storage::disk('other')->put('missing/child/keep.png', 'fake image data');

        AssetModel::create([
            'container' => 'test',
            'folder' => 'missing',
            'basename' => 'gone.png',
            'filename' => 'gone',
            'extension' => 'png',
            'path' => 'missing/gone.png',
            'meta' => [],
        ]);

        AssetModel::create([
            'container' => 'other',
            'folder' => 'missing/child',
            'basename' => 'keep.png',
            'filename' => 'keep',
            'extension' => 'png',
            'path' => 'missing/child/keep.png',
            'meta' => [],
        ]);

        // Only sync the one container, otherwise syncing the other would recreate the asset and hide its deletion.
        $this->artisan('statamic:eloquent:sync-assets', ['--container' => 'test'])->assertExitCode(0);

        $this->assertDatabaseMissing('assets_meta', [
            'container' => 'test',
            'path' => 'missing/gone.png',
        ]);

        $this->assertDatabaseHas('assets_meta', [
            'container' => 'other',
            'path' => 'missing/child/keep.png',
        ]);
    }

    #[Test]
    public function it_keeps_assets_and_warns_when_the_storage_check_fails()
    {
        $asset = AssetModel::create([
            'container' => 'test',
            'folder' => 'img',
            'basename' => 'hero.webp',
            'filename' => 'hero',
            'extension' => 'webp',
            'path' => 'img/hero.webp',
            'meta' => [],
        ]);

        $filesystem = Mockery::mock(FilesystemOperator::class);
        $filesystem->shouldReceive('listContents')
            ->andReturn(new DirectoryListing([]));
        $filesystem->shouldReceive('fileExists')
            ->with($asset->path)
            ->andThrow(new \RuntimeException('Storage unavailable'));

        $disk = Mockery::mock();
        $disk->shouldReceive('filesystem')->andReturn($filesystem);
        $disk->shouldReceive('getFolders')->andReturn(collect());

        File::shouldReceive('disk')->andReturn($disk);

        try {
            $this->artisan('statamic:eloquent:sync-assets')
                ->expectsOutputToContain('Could not check img/hero.webp, keeping its metadata: Storage unavailable')
                ->assertExitCode(0);

            $this->assertDatabaseHas('assets_meta', [
                'container' => 'test',
                'path' => $asset->path,
            ]);
        } finally {
            File::clearResolvedInstance(Manager::class);
        }
    }

    #[Test]
    public function it_deletes_every_stale_asset_when_there_are_multiple_chunks()
    {
        Storage::disk('test')->put('listed/current.png', 'fake image data');

        // One folder still exists and the other doesn't, as they are cleaned up by different queries.
        foreach (['listed', 'missing'] as $folder) {
            foreach (range(1, 250) as $i) {
                AssetModel::create([
                    'container' => 'test',
                    'folder' => $folder,
                    'basename' => "stale-{$i}.png",
                    'filename' => "stale-{$i}",
                    'extension' => 'png',
                    'path' => "{$folder}/stale-{$i}.png",
                    'meta' => [],
                ]);
            }
        }

        $this->artisan('statamic:eloquent:sync-assets')->assertExitCode(0);

        $this->assertSame(['listed/current.png'], AssetModel::pluck('path')->all());
    }
}
