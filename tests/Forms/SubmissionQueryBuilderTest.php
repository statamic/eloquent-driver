<?php

namespace Forms;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Form;
use Statamic\Facades\FormSubmission;
use Statamic\Facades\Site;
use Statamic\Http\Middleware\DeleteTemporaryFileUploads;
use Statamic\Jobs\DeletePartialFormSubmissions;
use Statamic\Jobs\DeleteSpamFormSubmissions;
use Tests\TestCase;

class SubmissionQueryBuilderTest extends TestCase
{
    #[Test]
    public function it_gets_submissions()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['a' => true])->save();
        FormSubmission::make()->form($form)->data(['b' => true])->save();
        FormSubmission::make()->form($form)->data(['c' => true])->save();

        $submissions = FormSubmission::whereForm('test');
        $this->assertInstanceOf(Collection::class, $submissions);
        $this->assertEveryItemIsInstanceOf(Submission::class, $submissions);
    }

    #[Test]
    public function it_only_selects_one_row_when_getting_the_first_submission()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'foo'])->save();

        DB::enableQueryLog();

        $submission = FormSubmission::query()->where('test', 'foo')->orderBy('id', 'desc')->first();

        $this->assertInstanceOf(Submission::class, $submission);
        $query = collect(DB::getQueryLog())->pluck('query')->first(fn ($query) => str_contains($query, 'form_submissions'));
        $this->assertStringContainsString('limit 1', $query);
    }

    #[Test]
    public function it_filters_using_wheres()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'bar'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 'foo'])->save();

        $submissions = FormSubmission::query()->where('test', 'foo')->get();
        $this->assertEquals(['a', 'c'], $submissions->map->get('id')->sort()->values()->all());
    }

    #[Test]
    public function it_filters_using_or_wheres()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'bar'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 'baz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'test' => 'raz'])->save();

        $submissions = FormSubmission::query()->where('test', 'foo')->orWhere('test', 'bar')->get();
        $this->assertEquals(['a', 'b', 'd'], $submissions->map->get('id')->values()->all());
    }

    #[Test]
    public function it_filters_using_or_where_ins()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'bar'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 'baz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'test' => 'raz'])->save();

        $submissions = FormSubmission::query()->whereIn('test', ['foo', 'bar'])->orWhereIn('test', ['foo', 'raz'])->get();

        $this->assertEquals(['a', 'b', 'd', 'e'], $submissions->map->get('id')->values()->all());
    }

    #[Test]
    public function it_filters_using_or_where_not_ins()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'bar'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 'baz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'test' => 'raz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'f', 'test' => 'taz'])->save();

        $submissions = FormSubmission::query()->whereNotIn('test', ['foo', 'bar'])->orWhereNotIn('test', ['foo', 'bar', 'raz'])->get();

        $this->assertEquals(['c', 'e', 'f'], $submissions->map->get('id')->values()->all());
    }

    #[Test]
    public function it_filters_using_nested_wheres()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'bar'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 'baz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'test' => 'raz'])->save();

        $submissions = FormSubmission::query()
            ->where(function ($query) {
                $query->where('test', 'foo');
            })
            ->orWhere(function ($query) {
                $query->where('test', 'baz');
            })
            ->orWhere('test', 'raz')
            ->get();

        $this->assertCount(4, $submissions);
        $this->assertEquals(['a', 'c', 'd', 'e'], $submissions->map->get('id')->sort()->values()->all());
    }

    #[Test]
    public function it_filters_using_nested_where_ins()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'bar'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 'baz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'test' => 'raz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'f', 'test' => 'chaz'])->save();

        $submissions = FormSubmission::query()
            ->where(function ($query) {
                $query->where('test', 'foo');
            })
            ->orWhere(function ($query) {
                $query->whereIn('test', ['baz', 'raz']);
            })
            ->orWhere('test', 'chaz')
            ->get();

        $this->assertCount(5, $submissions);
        $this->assertEquals(['a', 'c', 'd', 'e', 'f'], $submissions->map->get('id')->sort()->values()->all());
    }

    #[Test]
    public function it_filters_using_nested_where_not_ins()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 'bar'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 'baz'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'test' => 'foo'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'test' => 'raz'])->save();

        $submissions = FormSubmission::query()
            ->where('test', 'foo')
            ->orWhere(function ($query) {
                $query->whereNotIn('test', ['baz', 'raz']);
            })
            ->get();

        $this->assertCount(3, $submissions);
        $this->assertEquals(['a', 'b', 'd'], $submissions->map->get('id')->sort()->values()->all());
    }

    #[Test]
    public function it_sorts()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'test' => 4])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'test' => 2])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'test' => 1])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'test' => 5])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'test' => 3])->save();

        $submissions = FormSubmission::query()->orderBy('test')->get();
        $this->assertEquals(['c', 'b', 'e', 'a', 'd'], $submissions->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_where_column()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a', 'title' => 'Post 1', 'other_title' => 'Not Post 1'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b', 'title' => 'Post 2', 'other_title' => 'Not Post 2'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c', 'title' => 'Post 3', 'other_title' => 'Post 3'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'd', 'title' => 'Post 4', 'other_title' => 'Post 4'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'e', 'title' => 'Post 5', 'other_title' => 'Not Post 5'])->save();

        $submissions = FormSubmission::query()->whereColumn('title', 'other_title')->get();

        $this->assertCount(2, $submissions);
        $this->assertEquals(['c', 'd'], $submissions->map->get('id')->all());

        $submissions = FormSubmission::query()->whereColumn('title', '!=', 'other_title')->get();

        $this->assertCount(3, $submissions);
        $this->assertEquals(['a', 'b', 'e'], $submissions->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_where_date()
    {
        $this->createWhereDateTestTerms();

        $entries = FormSubmission::query()->whereDate('date', '2021-11-15')->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['Post 1', 'Post 3'], $entries->map->title->sort()->values()->all());

        $entries = FormSubmission::query()->whereDate('date', 1637000264)->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['Post 1', 'Post 3'], $entries->map->title->sort()->values()->all());

        $entries = FormSubmission::query()->whereDate('date', '>=', '2021-11-15')->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['Post 1', 'Post 3'], $entries->map->title->sort()->values()->all());
    }

    #[Test]
    public function submissions_are_found_using_where_date_like()
    {
        $this->createWhereDateTestTerms();

        $entries = FormSubmission::query()->where('date', 'like', '%2021-11-15%')->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['Post 1', 'Post 3'], $entries->map->title->sort()->values()->all());
    }

    #[Test]
    public function submissions_are_found_using_where_month()
    {
        $this->createWhereDateTestTerms();

        $entries = FormSubmission::query()->whereMonth('date', 11)->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['Post 1', 'Post 2', 'Post 3'], $entries->map->title->sort()->values()->all());

        $entries = FormSubmission::query()->whereMonth('date', '<', 11)->get();

        $this->assertCount(1, $entries);
        $this->assertEquals(['Post 4'], $entries->map->title->sort()->values()->all());
    }

    #[Test]
    public function submissions_are_found_using_where_day()
    {
        $this->createWhereDateTestTerms();

        $entries = FormSubmission::query()->whereDay('date', 15)->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['Post 1', 'Post 3'], $entries->map->title->sort()->values()->all());

        $entries = FormSubmission::query()->whereDay('date', '<', 15)->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['Post 2', 'Post 4'], $entries->map->title->sort()->values()->all());
    }

    #[Test]
    public function submissions_are_found_using_where_year()
    {
        $this->createWhereDateTestTerms();

        $entries = FormSubmission::query()->whereYear('date', 2021)->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['Post 1', 'Post 2', 'Post 3'], $entries->map->title->sort()->values()->all());

        $entries = FormSubmission::query()->whereYear('date', '<', 2021)->get();

        $this->assertCount(1, $entries);
        $this->assertEquals(['Post 4'], $entries->map->title->sort()->values()->all());
    }

    #[Test]
    public function submissions_are_found_using_where_time()
    {
        $this->createWhereDateTestTerms();

        $entries = FormSubmission::query()->whereTime('date', '09:00:00')->get();

        $this->assertCount(1, $entries);
        $this->assertEquals(['Post 2'], $entries->map->title->sort()->values()->all());

        $entries = FormSubmission::query()->whereTime('date', '>', '09:00:00')->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['Post 1', 'Post 4'], $entries->map->title->sort()->values()->all());
    }

    private function createWhereDateTestTerms()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['title' => 'Post 1'])->date(1637008264)->save();
        FormSubmission::make()->form($form)->data(['title' => 'Post 2'])->date(1636621200)->save();
        FormSubmission::make()->form($form)->data(['title' => 'Post 3'])->date(1636934400)->save();
        FormSubmission::make()->form($form)->data(['title' => 'Post 4'])->date(1600008264)->save();
    }

    #[Test]
    public function submissions_are_found_using_where_json_contains()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonContains('test_taxonomy', ['taxonomy-1', 'taxonomy-3'])->get();

        $this->assertCount(1, $entries);
        $this->assertEquals(['3'], $entries->map->get('id')->all());

        $entries = FormSubmission::query()->whereJsonContains('test_taxonomy', 'taxonomy-1')->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['1', '3'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_where_json_doesnt_contain()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonDoesntContain('test_taxonomy', ['taxonomy-1'])->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['2', '4', '5'], $entries->map->get('id')->all());

        $entries = FormSubmission::query()->whereJsonDoesntContain('test_taxonomy', 'taxonomy-1')->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['2', '4', '5'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_or_where_json_contains()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonContains('test_taxonomy', ['taxonomy-1'])->orWhereJsonContains('test_taxonomy', ['taxonomy-5'])->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['1', '3', '5'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_or_where_json_doesnt_contain()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonContains('test_taxonomy', ['taxonomy-1'])->orWhereJsonDoesntContain('test_taxonomy', ['taxonomy-5'])->get();

        $this->assertCount(4, $entries);
        $this->assertEquals(['1', '2', '3', '4'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_where_json_overlaps()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        if ($this->isUsingPostgres()) {
            $this->markTestSkipped('Laravel doesn\'t support JSON overlaps queries on Postgres');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonOverlaps('test_taxonomy', ['taxonomy-1', 'taxonomy-5'])->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['1', '3', '5'], $entries->map->get('id')->all());

        $entries = FormSubmission::query()->whereJsonOverlaps('test_taxonomy', 'taxonomy-1')->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['1', '3'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_where_json_doesnt_overlap()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        if ($this->isUsingPostgres()) {
            $this->markTestSkipped('Laravel doesn\'t support JSON overlaps queries on Postgres');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonDoesntOverlap('test_taxonomy', ['taxonomy-1'])->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['2', '4', '5'], $entries->map->get('id')->all());

        $entries = FormSubmission::query()->whereJsonDoesntOverlap('test_taxonomy', 'taxonomy-1')->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['2', '4', '5'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_or_where_json_overlaps()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        if ($this->isUsingPostgres()) {
            $this->markTestSkipped('Laravel doesn\'t support JSON overlaps queries on Postgres');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonOverlaps('test_taxonomy', ['taxonomy-1'])->orWhereJsonOverlaps('test_taxonomy', ['taxonomy-5'])->get();

        $this->assertCount(3, $entries);
        $this->assertEquals(['1', '3', '5'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_or_where_json_doesnt_overlap()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }

        if ($this->isUsingPostgres()) {
            $this->markTestSkipped('Laravel doesn\'t support JSON overlaps queries on Postgres');
        }

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonOverlaps('test_taxonomy', ['taxonomy-1'])->orWhereJsonDoesntOverlap('test_taxonomy', ['taxonomy-5'])->get();

        $this->assertCount(4, $entries);
        $this->assertEquals(['1', '2', '3', '4'], $entries->map->get('id')->sort()->values()->all());
    }

    #[Test]
    public function submissions_are_found_using_where_json_length()
    {
        if ($this->isUsingSqlite()) {
            $this->markTestSkipped('SQLite doesn\'t support JSON contains queries');
        }
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => '1', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-2']])->save();
        FormSubmission::make()->form($form)->data(['id' => '2', 'test_taxonomy' => ['taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '3', 'test_taxonomy' => ['taxonomy-1', 'taxonomy-3']])->save();
        FormSubmission::make()->form($form)->data(['id' => '4', 'test_taxonomy' => ['taxonomy-3', 'taxonomy-4']])->save();
        FormSubmission::make()->form($form)->data(['id' => '5', 'test_taxonomy' => ['taxonomy-5']])->save();

        $entries = FormSubmission::query()->whereJsonLength('test_taxonomy', 1)->get();

        $this->assertCount(2, $entries);
        $this->assertEquals(['2', '5'], $entries->map->get('id')->all());
    }

    #[Test]
    public function submissions_are_found_using_offset()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'b'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'c'])->save();

        $submissions = FormSubmission::query()->get();
        $this->assertEquals(['a', 'b', 'c'], $submissions->map->get('id')->all());

        $submissions = FormSubmission::query()->limit(10)->offset(1)->get();
        $this->assertEquals(['b', 'c'], $submissions->map->get('id')->all());
    }

    #[Test]
    #[DataProvider('filterByStatusProvider')]
    public function it_filters_by_status(string $status, array $expected)
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'finalized'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'partial'])->asPartial()->save();
        FormSubmission::make()->form($form)->data(['id' => 'spam'])->markAsSpam()->save();
        FormSubmission::make()->form($form)->data(['id' => 'spam-partial'])->asPartial()->markAsSpam()->save();

        $submissions = FormSubmission::query()->whereStatus($status)->get();

        $this->assertEquals($expected, $submissions->map->get('id')->sort()->values()->all());
    }

    public static function filterByStatusProvider(): array
    {
        return [
            'any' => ['any', ['finalized', 'partial', 'spam', 'spam-partial']],
            'finalized' => ['finalized', ['finalized']],
            'partial' => ['partial', ['partial']],
            'spam' => ['spam', ['spam', 'spam-partial']],
        ];
    }

    #[Test]
    public function the_delete_spam_submissions_job_only_deletes_old_spam()
    {
        config(['statamic.forms.delete_spam_submissions_after' => 30]);

        $form = tap(Form::make('test'))->save();

        Carbon::setTestNow(now()->subDays(31));
        FormSubmission::make()->form($form)->data(['id' => 'old-spam'])->markAsSpam()->save();
        Carbon::setTestNow(now()->addSecond());
        FormSubmission::make()->form($form)->data(['id' => 'old-finalized'])->save();
        Carbon::setTestNow(now()->addDays(30));
        FormSubmission::make()->form($form)->data(['id' => 'new-spam'])->markAsSpam()->save();
        Carbon::setTestNow(now()->addDay());

        (new DeleteSpamFormSubmissions)->handle();

        $this->assertEquals(['new-spam', 'old-finalized'], FormSubmission::query()->get()->map->get('id')->sort()->values()->all());
    }

    #[Test]
    public function the_delete_partial_submissions_job_only_deletes_old_partials()
    {
        config(['statamic.forms.delete_partial_submissions_after' => 7]);

        $form = tap(Form::make('test'))->save();

        Carbon::setTestNow(now()->subDays(8));
        FormSubmission::make()->form($form)->data(['id' => 'old-partial'])->asPartial()->save();
        Carbon::setTestNow(now()->addSecond());
        FormSubmission::make()->form($form)->data(['id' => 'old-finalized'])->save();
        Carbon::setTestNow(now()->addDays(7));
        FormSubmission::make()->form($form)->data(['id' => 'new-partial'])->asPartial()->save();
        Carbon::setTestNow(now()->addDay());

        (new DeletePartialFormSubmissions)->handle();

        $this->assertEquals(['new-partial', 'old-finalized'], FormSubmission::query()->get()->map->get('id')->sort()->values()->all());
    }

    #[Test]
    public function it_filters_by_site()
    {
        $this->setSites([
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://localhost/'],
            'fr' => ['name' => 'French', 'locale' => 'fr_FR', 'url' => 'http://localhost/fr/'],
        ]);

        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'legacy'])->save();
        FormSubmission::make()->form($form)->data(['id' => 'en'])->site('en')->save();
        FormSubmission::make()->form($form)->data(['id' => 'fr'])->site('fr')->save();
        FormSubmission::make()->form($form)->data(['id' => 'fr-spam'])->site('fr')->markAsSpam()->save();

        $ids = fn ($query) => $query->get()->map->get('id')->sort()->values()->all();

        $this->assertEquals(['en', 'legacy'], $ids(FormSubmission::query()->where('site', 'en')));
        $this->assertEquals(['en', 'legacy'], $ids(FormSubmission::query()->where('site', Site::get('en'))));
        $this->assertEquals(['fr', 'fr-spam'], $ids(FormSubmission::query()->where('site', '=', 'fr')));
        $this->assertEquals(['fr'], $ids(FormSubmission::query()->where('site', Site::get('fr'))->whereStatus('finalized')));
        $this->assertEquals(['en', 'fr', 'fr-spam', 'legacy'], $ids(FormSubmission::query()->where('site', 'fr')->orWhere('site', 'en')));
        $this->assertEquals(['fr', 'fr-spam', 'legacy'], $ids(FormSubmission::query()->whereIn('site', ['fr', 'en'])->where('data->id', '!=', 'en')));
        $this->assertEquals(['fr', 'fr-spam'], $ids(FormSubmission::query()->whereIn('site', ['fr'])));
        $this->assertSame(2, $form->querySubmissions()->where('site', Site::get('en'))->whereStatus('finalized')->count());
    }

    #[Test]
    public function non_numeric_ids_are_ignored_when_filtering_by_ids()
    {
        $form = tap(Form::make('test'))->save();
        $submission = tap(FormSubmission::make()->form($form)->data(['id' => 'a']))->save();

        DB::enableQueryLog();

        $this->assertEquals(['a'], FormSubmission::query()->whereIn('id', [$submission->id(), 'orphan'])->get()->map->get('id')->all());
        $this->assertCount(0, FormSubmission::query()->whereIn('id', ['orphan'])->get());

        $this->assertNotContains('orphan', collect(DB::getQueryLog())->flatMap->bindings->all());
    }

    #[Test]
    public function ids_can_be_filtered_by_a_subquery()
    {
        $form = tap(Form::make('test'))->save();
        FormSubmission::make()->form($form)->data(['id' => 'a'])->save();

        $submissions = FormSubmission::query()->whereIn('id', fn ($query) => $query->select('id')->from('form_submissions'))->get();

        $this->assertEquals(['a'], $submissions->map->get('id')->all());
    }

    #[Test]
    public function the_upload_sweep_ignores_non_numeric_upload_folders()
    {
        $disk = Storage::fake('local');

        $form = tap(Form::make('test'))->save();
        $spam = tap(FormSubmission::make()->form($form)->markAsSpam())->save();

        $paths = collect([$spam->id(), 'orphan'])->map(fn ($id) => "statamic/form-uploads/{$id}/document/file.txt");

        $paths->each(function ($path) use ($disk) {
            $disk->put($path, 'content');
            touch($disk->path($path), now()->subWeeks(2)->timestamp);
        });

        (new \ReflectionMethod(DeleteTemporaryFileUploads::class, 'deleteFormUploadsOverAWeekOld'))->invoke(new DeleteTemporaryFileUploads);

        $disk->assertExists($paths[0]);
        $disk->assertMissing($paths[1]);
    }

    #[Test]
    public function filtering_by_unexpected_status_throws_exception()
    {
        $this->expectExceptionMessage('Invalid status [foo]');

        FormSubmission::query()->whereStatus('foo')->get();
    }

    #[Test]
    public function submissions_are_found_using_like_on_the_date_or_a_field()
    {
        $this->createWhereDateTestTerms();

        $submissions = FormSubmission::query()
            ->where('form', 'test')
            ->where(fn ($query) => $query->where('date', 'like', '%POST 2%')->orWhere('title', 'like', '%POST 2%'))
            ->get();

        $this->assertEquals(['Post 2'], $submissions->map->title->all());
    }
}
