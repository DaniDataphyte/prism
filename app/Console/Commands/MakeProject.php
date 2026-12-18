<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

class MakeProject extends Command
{
    protected $signature = 'prism:make-project {slug} {name} {starts-on}';

    protected $description = 'Create a version-controlled project definition template; it does not create runtime content';

    public function handle(): int
    {
        $data = ['slug' => $this->argument('slug'), 'name' => $this->argument('name'), 'starts_on' => $this->argument('starts-on')];
        $validation = Validator::make($data, ['slug' => 'required|regex:/^[a-z][a-z0-9-]{1,99}$/', 'name' => 'required|string|max:255', 'starts_on' => 'required|date_format:Y-m-d']);
        if ($validation->fails()) {
            $this->error($validation->errors()->first());

            return self::FAILURE;
        }
        $path = base_path('projects/'.$data['slug'].'.json');
        if (File::exists($path)) {
            $this->error('A definition with that slug already exists.');

            return self::FAILURE;
        }
        $definition = $data + ['schema_version' => 1, 'description' => 'Define the collection scope and editorial direction here.', 'topics' => [],
            'fields' => [
                ['key' => 'title', 'label' => 'Title', 'type' => 'text', 'collect' => true, 'required' => true, 'required_on_draft' => true, 'max_length' => 255],
                ['key' => 'published_at', 'label' => 'Publication date', 'type' => 'datetime', 'collect' => true, 'required' => true, 'required_on_draft' => true],
                ['key' => 'summary', 'label' => 'Summary', 'type' => 'textarea', 'collect' => true, 'required' => true, 'max_length' => 10000],
                ['key' => 'body', 'label' => 'Captured text', 'type' => 'textarea', 'collect' => true, 'editable' => false, 'export' => false, 'max_length' => 500000],
            ], 'keywords' => [], 'sources' => []];
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        $this->info('Created '.$path.'. Define its fields, topics and sources, then run prism:sync-projects.');

        return self::SUCCESS;
    }
}
