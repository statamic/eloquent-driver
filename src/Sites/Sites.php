<?php

namespace Statamic\Eloquent\Sites;

use Illuminate\Support\Facades\Schema;
use Statamic\Support\Str;

class Sites extends \Statamic\Sites\Sites
{
    protected function getSavedSites()
    {
        $class = app('statamic.eloquent.sites.model');
        $table = (new $class)->getTable();

        if (! Schema::hasTable($table)) {
            return $this->getFallbackConfig();
        }

        $sites = app('statamic.eloquent.sites.model')::query()->get();

        // Sorted here rather than in the query, so apps that haven't run the migration adding `order` don't need a
        // column listing on every boot to find out.
        if (array_key_exists('order', $sites->first()?->getAttributes() ?? [])) {
            $sites = $sites->sortBy('order');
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
