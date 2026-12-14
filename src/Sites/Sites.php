<?php

namespace Statamic\Eloquent\Sites;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Statamic\Support\Str;

class Sites extends \Statamic\Sites\Sites
{
    protected function getSavedSites()
    {
        $model = app('statamic.eloquent.sites.model');

        // This runs on every boot, so rather than checking the schema each time we only look at it when the query fails.
        try {
            $sites = $model::query()->orderBy('order')->get();
        } catch (QueryException $e) {
            $table = (new $model)->getTable();

            if (! Schema::hasTable($table)) {
                return $this->getFallbackConfig();
            }

            if (Schema::hasColumn($table, 'order')) {
                throw $e;
            }

            // The migration adding `order` hasn't been run yet. The app still needs to boot so that it can be.
            $sites = $model::query()->get();
        }

        return $sites->isEmpty() ? $this->getFallbackConfig() : $sites->mapWithKeys(function ($model) {
            return [
                $model->handle => [
                    'name' => $model->name,
                    'lang' => $model->lang,
                    'locale' => $model->locale,
                    'url' => $model->url,
                    'attributes' => $model->attributes ?? [],
                ],
            ];
        });
    }

    protected function saveToStore()
    {
        $count = 0;
        foreach ($this->config() as $handle => $config) {
            $lang = $config['lang'] ?? Str::before($config['locale'] ?? '', '_') ?? 'en';

            app('statamic.eloquent.sites.model')::firstOrNew(['handle' => $handle])
                ->fill([
                    'name' => $config['name'] ?? '',
                    'lang' => $lang,
                    'locale' => $config['locale'] ?? '',
                    'url' => $config['url'] ?? '',
                    'attributes' => $config['attributes'] ?? [],
                    'order' => ++$count,
                ])
                ->save();
        }

        app('statamic.eloquent.sites.model')::whereNotIn('handle', array_keys($this->config()))->get()->each->delete();
    }
}
