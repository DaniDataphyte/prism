<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DefinitionValidator
{
    public function validate(array $definition): array
    {
        Validator::make($definition, [
            'schema_version' => 'required|integer|in:1',
            'slug' => 'required|string|regex:/^[a-z][a-z0-9-]{1,99}$/',
            'name' => 'required|string|max:255', 'description' => 'required|string|max:10000', 'starts_on' => 'required|date_format:Y-m-d',
            'topics' => 'present|array', 'topics.*' => 'required|string|max:255',
            'reporting' => 'sometimes|array', 'reporting.unit' => 'required_with:reporting|in:article,incident,issue', 'reporting.origins' => 'sometimes|boolean', 'reporting.compare' => 'sometimes|array', 'reporting.compare.*' => ['string', 'distinct', Rule::in(array_column(array_filter($definition['fields'] ?? [], fn ($f) => is_array($f) && ($f['export'] ?? true) && ($f['api'] ?? true)), 'key'))],
            'fields' => 'required|array|min:2', 'fields.*' => 'required|array',
            'fields.*.key' => 'required|string|regex:/^[a-z][a-z0-9_]{0,63}$/|distinct',
            'fields.*.label' => 'required|string|max:255', 'fields.*.type' => ['required', Rule::in(ProjectFields::TYPES)],
            'fields.*.required' => 'sometimes|boolean', 'fields.*.required_on_draft' => 'sometimes|boolean',
            'fields.*.editable' => 'sometimes|boolean', 'fields.*.collect' => 'sometimes|boolean', 'fields.*.export' => 'sometimes|boolean',
            'fields.*.max_length' => 'sometimes|integer|min:1|max:500000', 'fields.*.integer' => 'sometimes|boolean', 'fields.*.min' => 'sometimes|numeric', 'fields.*.max' => 'sometimes|numeric',
            'fields.*.meaning' => 'nullable|string|max:1000', 'fields.*.unit' => 'nullable|string|max:100',
            'fields.*.map_from' => 'sometimes|in:title,author,body,summary,published_at,source_url',
            'fields.*.options' => 'sometimes|array', 'fields.*.options.*' => 'required|string|max:255',
            'fields.*.options_from' => ['sometimes', Rule::in(['topics'])],
            'keywords' => 'present|array', 'keywords.*' => 'required|string|max:200',
            'sources' => 'present|array', 'sources.*.slug' => 'required|string|regex:/^[a-z][a-z0-9-]{0,99}$/|distinct',
            'sources.*.name' => 'required|string|max:255', 'sources.*.url' => 'required|url:https|max:2048',
            'sources.*.feed_url' => 'nullable|url:https|max:2048',
            'sources.*.adapter' => ['sometimes', Rule::in(['rss', 'feed_content', 'html', 'browser'])],
            'sources.*.fallbacks' => 'sometimes|array|max:3',
            'sources.*.fallbacks.*' => ['string', Rule::in(['rss', 'feed_content', 'html', 'browser'])],
            'sources.*.archive_days' => 'sometimes|array|max:5000',
            'sources.*.archive_days.*' => 'required|array:pages,exhaustive',
            'sources.*.archive_days.*.pages' => 'required|list|min:1|max:1000',
            'sources.*.archive_days.*.pages.*' => 'required|url:https|max:2048',
            'sources.*.archive_days.*.exhaustive' => 'sometimes|boolean',
            'sources.*.archive_urls' => 'sometimes|list|max:1000',
            'sources.*.archive_urls.*' => 'required|url:https|max:2048',
            'sources.*.listing_urls' => 'sometimes|array|max:3',
            'sources.*.listing_urls.*' => 'required|url:https|max:2048',
            'sources.*.archive_link_selector' => 'sometimes|string|max:500',
            'sources.*.link_selector' => 'sometimes|string|max:500',
            'sources.*.article_url_pattern' => 'sometimes|string|max:500',
            'sources.*.min_feed_body_chars' => 'sometimes|integer|min:100|max:10000',
            'sources.*.asset_hosts' => 'sometimes|array|max:20',
            'sources.*.asset_hosts.*' => 'required|string|regex:/^[a-z0-9.-]+$/',
            'sources.*.field_selectors' => 'sometimes|array',
            'sources.*.field_selectors.*.selector' => 'required|string|max:500',
            'sources.*.field_selectors.*.attribute' => 'sometimes|string|max:100',
            'sources.*.field_selectors.*.multiple' => 'sometimes|boolean',
            'sources.*.field_selectors.*.transform' => ['sometimes', Rule::in(['number', 'boolean', 'datetime'])],
            'sources.*.body_selectors' => 'sometimes|array', 'sources.*.body_selectors.*' => 'required|string|max:500',
        ])->validate();
        $fields = collect($definition['fields'])->keyBy('key');
        foreach (['title' => 'text', 'published_at' => 'datetime'] as $key => $type) {
            if (($fields[$key]['type'] ?? null) !== $type || ! ($fields[$key]['collect'] ?? false) || ! ($fields[$key]['required_on_draft'] ?? false)) {
                throw ValidationException::withMessages(['fields' => "The {$key} field must be a collected {$type} field required on draft."]);
            }
        }
        if (($fields['title']['max_length'] ?? 255) > 255) {
            throw ValidationException::withMessages(['fields' => 'Title length cannot exceed 255.']);
        }
        foreach ($definition['fields'] as $field) {
            if (in_array($field['key'], ['id', 'source_url', 'outlet', 'approved_at', 'review_status', 'publication_status', 'record_id', 'report_count', 'outlet_count', 'identified_origin_count', 'field_decisions', 'source_reports'], true)) {
                throw ValidationException::withMessages(['fields' => 'Reserved envelope field: '.$field['key']]);
            }
            if (in_array($field['type'], ['select', 'multiselect'], true) && ! isset($field['options']) && ! isset($field['options_from'])) {
                throw ValidationException::withMessages(['fields' => 'Choice fields must declare options or options_from.']);
            }
        }
        foreach ($definition['sources'] as $source) {
            foreach (array_keys($source['archive_days'] ?? []) as $day) {
                Validator::make(['day' => $day], ['day' => 'required|date_format:Y-m-d'])->validate();
            }
            $methods = array_merge([$source['adapter'] ?? 'rss'], $source['fallbacks'] ?? []);
            if (array_intersect($methods, ['rss', 'feed_content']) && empty($source['feed_url'])) {
                throw ValidationException::withMessages(['sources' => 'Feed methods require a feed URL: '.$source['slug']]);
            }
            foreach ($source['field_selectors'] ?? [] as $key => $selector) {
                if (! isset($fields[$key]) || ! ($fields[$key]['collect'] ?? false)) {
                    throw ValidationException::withMessages(['sources' => 'Extraction selectors must reference collected project fields: '.$key]);
                }
                if (in_array($key, ['title', 'published_at', 'summary', 'body', 'author'], true)) {
                    throw ValidationException::withMessages(['sources' => 'Additional field selectors cannot override core article fields: '.$key]);
                }
            }
        }

        return $definition;
    }
}
