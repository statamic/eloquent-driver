<?php

namespace Tests\Commands;

use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Contracts\Entries\CollectionRepository as CollectionRepositoryContract;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Contracts\Entries\EntryRepository as EntryRepositoryContract;
use Statamic\Contracts\Structures\CollectionTree as CollectionTreeContract;
use Statamic\Contracts\Structures\CollectionTreeRepository as CollectionTreeRepositoryContract;
use Statamic\Eloquent\Collections\CollectionModel;
use Statamic\Eloquent\Structures\TreeModel;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Stache\Repositories\CollectionRepository;
use Statamic\Stache\Repositories\CollectionTreeRepository;
use Statamic\Stache\Repositories\EntryRepository;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\CollectionTree;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

class ImportCollectionsTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        $this->shouldUseStringEntryIds = true;

        parent::setUp();

        Facade::clearResolvedInstance(CollectionRepositoryContract::class);
        Facade::clearResolvedInstance(CollectionTreeRepositoryContract::class);

        app()->bind(CollectionContract::class, \Statamic\Entries\Collection::class);
        app()->bind(CollectionTreeContract::class, CollectionTree::class);
        app()->bind(CollectionRepositoryContract::class, CollectionRepository::class);
        app()->bind(CollectionTreeRepositoryContract::class, CollectionTreeRepository::class);

        app()->bind(EntryRepositoryContract::class, EntryRepository::class);
        app()->bind(EntryContract::class, \Statamic\Entries\Entry::class);
    }

    #[Test]
    public function it_imports_collections_and_collection_trees()
    {
        $collection = tap(Collection::make('pages')->title('Pages'))->save();
        $collection->structure(new CollectionStructure)->save();

        $entryA = tap(Entry::make()->collection($collection)->slug('foo'))->save();
        $entryB = tap(Entry::make()->collection($collection)->slug('foo'))->save();

        $collection->structure()->in('en')->tree([
            ['entry' => $entryA->id()],
            ['entry' => $entryB->id()],
        ])->save();

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->artisan('statamic:eloquent:import-collections')
            ->expectsQuestion('Do you want to import collections?', true)
            ->expectsQuestion('Do you want to import collections trees?', true)
            ->expectsOutputToContain('Collections imported successfully.')
            ->assertExitCode(0);

        $this->assertCount(1, CollectionModel::all());
        $this->assertCount(1, TreeModel::all());

        $this->assertDatabaseHas('collections', ['handle' => 'pages', 'title' => 'Pages']);
        $this->assertDatabaseHas('trees', ['handle' => 'pages', 'type' => 'collection']);
    }

    #[Test]
    public function it_imports_the_autosave_setting()
    {
        Collection::make('pages')->autosaveInterval(true)->save();
        Collection::make('news')->autosaveInterval(2000)->save();
        Collection::make('events')->save();

        $this->artisan('statamic:eloquent:import-collections', ['--only-collections' => true])
            ->assertExitCode(0);

        $this->assertTrue(CollectionModel::whereHandle('pages')->first()->settings['autosave']);
        $this->assertSame(2000, CollectionModel::whereHandle('news')->first()->settings['autosave']);
        $this->assertNull(CollectionModel::whereHandle('events')->first()->settings['autosave']);
    }

    #[Test]
    public function it_imports_collections_and_collection_trees_with_force_argument()
    {
        $collection = tap(Collection::make('pages')->title('Pages'))->save();
        $collection->structure(new CollectionStructure)->save();

        Entry::make()->collection($collection)->id('d0d0d0d0-1111-2222-3333-444444444444')->save();
        Entry::make()->collection($collection)->id('e0e0e0e0-5555-6666-7777-888888888888')->save();

        $collection->structure()->in('en')->tree([
            ['entry' => 'd0d0d0d0-1111-2222-3333-444444444444'],
            ['entry' => 'e0e0e0e0-5555-6666-7777-888888888888'],
        ])->save();

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->artisan('statamic:eloquent:import-collections', ['--force' => true])
            ->expectsOutputToContain('Collections imported successfully.')
            ->assertExitCode(0);

        $this->assertCount(1, CollectionModel::all());
        $this->assertCount(1, TreeModel::all());

        $this->assertDatabaseHas('collections', ['handle' => 'pages', 'title' => 'Pages']);
        $this->assertDatabaseHas('trees', ['handle' => 'pages', 'type' => 'collection']);
    }

    #[Test]
    public function it_imports_collections_with_console_question()
    {
        $collection = tap(Collection::make('pages')->title('Pages'))->save();
        $collection->structure(new CollectionStructure)->save();

        Entry::make()->collection($collection)->id('d0d0d0d0-1111-2222-3333-444444444444')->save();
        Entry::make()->collection($collection)->id('e0e0e0e0-5555-6666-7777-888888888888')->save();

        $collection->structure()->in('en')->tree([
            ['entry' => 'd0d0d0d0-1111-2222-3333-444444444444'],
            ['entry' => 'e0e0e0e0-5555-6666-7777-888888888888'],
        ])->save();

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->artisan('statamic:eloquent:import-collections')
            ->expectsQuestion('Do you want to import collections?', true)
            ->expectsQuestion('Do you want to import collections trees?', false)
            ->expectsOutputToContain('Collections imported successfully.')
            ->assertExitCode(0);

        $this->assertCount(1, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->assertDatabaseHas('collections', ['handle' => 'pages', 'title' => 'Pages']);
        $this->assertDatabaseMissing('trees', ['handle' => 'pages', 'type' => 'collection']);
    }

    #[Test]
    public function it_imports_collections_with_only_collections_argument()
    {
        $collection = tap(Collection::make('pages')->title('Pages'))->save();
        $collection->structure(new CollectionStructure)->save();

        Entry::make()->collection($collection)->id('d0d0d0d0-1111-2222-3333-444444444444')->save();
        Entry::make()->collection($collection)->id('e0e0e0e0-5555-6666-7777-888888888888')->save();

        $collection->structure()->in('en')->tree([
            ['entry' => 'd0d0d0d0-1111-2222-3333-444444444444'],
            ['entry' => 'e0e0e0e0-5555-6666-7777-888888888888'],
        ])->save();

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->artisan('statamic:eloquent:import-collections', ['--only-collections' => true])
            ->expectsOutputToContain('Collections imported successfully.')
            ->assertExitCode(0);

        $this->assertCount(1, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->assertDatabaseHas('collections', ['handle' => 'pages', 'title' => 'Pages']);
        $this->assertDatabaseMissing('trees', ['handle' => 'pages', 'type' => 'collection']);
    }

    #[Test]
    public function it_imports_collection_trees_with_console_question()
    {
        $collection = tap(Collection::make('pages')->title('Pages'))->save();
        $collection->structure(new CollectionStructure)->save();

        Entry::make()->collection($collection)->id('d0d0d0d0-1111-2222-3333-444444444444')->save();
        Entry::make()->collection($collection)->id('e0e0e0e0-5555-6666-7777-888888888888')->save();

        $collection->structure()->in('en')->tree([
            ['entry' => 'd0d0d0d0-1111-2222-3333-444444444444'],
            ['entry' => 'e0e0e0e0-5555-6666-7777-888888888888'],
        ])->save();

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->artisan('statamic:eloquent:import-collections')
            ->expectsQuestion('Do you want to import collections?', false)
            ->expectsQuestion('Do you want to import collections trees?', true)
            ->expectsOutputToContain('Collections imported successfully.')
            ->assertExitCode(0);

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(1, TreeModel::all());

        $this->assertDatabaseMissing('collections', ['handle' => 'pages', 'title' => 'Pages']);
        $this->assertDatabaseHas('trees', ['handle' => 'pages', 'type' => 'collection']);
    }

    #[Test]
    public function it_imports_collection_trees_with_only_collections_argument()
    {
        $collection = tap(Collection::make('pages')->title('Pages'))->save();
        $collection->structure(new CollectionStructure)->save();

        Entry::make()->collection($collection)->id('d0d0d0d0-1111-2222-3333-444444444444')->save();
        Entry::make()->collection($collection)->id('e0e0e0e0-5555-6666-7777-888888888888')->save();

        $collection->structure()->in('en')->tree([
            ['entry' => 'd0d0d0d0-1111-2222-3333-444444444444'],
            ['entry' => 'e0e0e0e0-5555-6666-7777-888888888888'],
        ])->save();

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(0, TreeModel::all());

        $this->artisan('statamic:eloquent:import-collections', ['--only-collection-trees' => true])
            ->expectsOutputToContain('Collections imported successfully.')
            ->assertExitCode(0);

        $this->assertCount(0, CollectionModel::all());
        $this->assertCount(1, TreeModel::all());

        $this->assertDatabaseMissing('collections', ['handle' => 'pages', 'title' => 'Pages']);
        $this->assertDatabaseHas('trees', ['handle' => 'pages', 'type' => 'collection']);
    }
}
