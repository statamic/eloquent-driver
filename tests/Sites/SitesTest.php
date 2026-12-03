<?php

namespace Tests\Sites;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Eloquent\Sites\SiteModel;
use Statamic\Facades\Site;
use Statamic\Sites\Sites;
use Tests\TestCase;

class SitesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind('statamic.eloquent.sites.model', function () {
            return SiteModel::class;
        });

        $this->app->singleton(
            'Statamic\Sites\Sites',
            'Statamic\Eloquent\Sites\Sites'
        );

        Facade::clearResolvedInstance(Sites::class);
    }

    #[Test]
    public function it_saves_sites()
    {
        $this->assertCount(0, SiteModel::all());

        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'fr' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => 'http://fr.test.com/'],
            'es' => ['name' => 'Spanish', 'locale' => 'es_ES', 'url' => 'http://test.com/es/'],
            'de' => ['name' => 'German', 'locale' => 'de_DE', 'url' => 'http://test.com/de/'],
        ]);

        Site::save();

        $this->assertCount(4, Site::all());
        $this->assertCount(4, SiteModel::all());
    }

    #[Test]
    public function it_deletes_sites()
    {
        $this->assertCount(0, SiteModel::all());

        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'fr' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => 'http://fr.test.com/'],
            'es' => ['name' => 'Spanish', 'locale' => 'es_ES', 'url' => 'http://test.com/es/'],
            'de' => ['name' => 'German', 'locale' => 'de_DE', 'url' => 'http://test.com/de/'],
        ]);

        Site::save();

        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'fr' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => 'http://fr.test.com/'],
            'es' => ['name' => 'Spanish', 'locale' => 'es_ES', 'url' => 'http://test.com/es/'],
        ]);

        Site::save();

        $this->assertCount(3, Site::all());
        $this->assertCount(3, SiteModel::all());
        $this->assertSame(['en', 'fr', 'es'], SiteModel::all()->pluck('handle')->all());
    }

    #[Test]
    public function it_honours_order_when_saving_sites()
    {
        $this->assertCount(0, SiteModel::all());

        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'fr' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => 'http://fr.test.com/'],
            'es' => ['name' => 'Spanish', 'locale' => 'es_ES', 'url' => 'http://test.com/es/'],
            'de' => ['name' => 'German', 'locale' => 'de_DE', 'url' => 'http://test.com/de/'],
        ]);

        Site::save();

        $this->assertSame([1, 2, 3, 4], SiteModel::all()->pluck('order')->all());

        SiteModel::all()->reverse()->each(fn ($site) => $site->update(['order' => 5 - $site->order]));

        Site::setSites();

        $this->assertSame(['de', 'es', 'fr', 'en'], Site::all()->pluck('handle')->all());
    }

    #[Test]
    public function it_does_not_list_the_sites_table_columns_when_loading_sites()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://test.com/'],
            'fr' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => 'http://fr.test.com/'],
        ]);

        Site::save();

        DB::enableQueryLog();
        DB::flushQueryLog();

        Site::setSites();

        $this->assertSame(['en', 'fr'], Site::all()->keys()->all());
        $this->assertCount(2, DB::getQueryLog(), 'One query to check the table exists, one to load the sites');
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
}
