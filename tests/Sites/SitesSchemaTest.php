<?php

namespace Tests\Sites;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Eloquent\Sites\SiteModel;
use Statamic\Facades\Site;
use Statamic\Sites\Sites;
use Tests\TestCase;

class SitesSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind('statamic.eloquent.sites.model', fn () => SiteModel::class);
        $this->app->singleton(Sites::class, \Statamic\Eloquent\Sites\Sites::class);

        Facade::clearResolvedInstance(Sites::class);
    }

    protected function tearDown(): void
    {
        // These tests change the schema outside of a transaction, so the next test needs a fresh database.
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    /**
     * A failed query aborts the surrounding transaction on PostgreSQL, and there isn't one when the app boots.
     */
    protected function connectionsToTransact()
    {
        return [];
    }

    #[Test]
    public function it_loads_sites_before_the_order_column_has_been_migrated()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'fr' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => 'http://fr.test.com/'],
        ]);

        Site::save();

        Schema::table('sites', function ($table) {
            $table->dropIndex(['order']);
            $table->dropColumn('order');
        });

        Site::setSites();

        $this->assertEqualsCanonicalizing(['en', 'fr'], Site::all()->keys()->all());
    }

    #[Test]
    public function it_uses_the_fallback_config_before_the_sites_table_has_been_migrated()
    {
        Schema::drop('sites');

        Site::setSites();

        $this->assertCount(1, Site::all());
    }

    #[Test]
    public function it_does_not_hide_other_query_errors()
    {
        Site::all();

        $this->app->bind('statamic.eloquent.sites.model', fn () => SiteModelWithFailingQuery::class);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('missing_column');

        Site::setSites();
    }
}

class SiteModelWithFailingQuery extends SiteModel
{
    protected static function booted()
    {
        static::addGlobalScope(fn ($query) => $query->where('sites.missing_column', 1));
    }
}
