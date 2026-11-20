<?php
if (!defined('ABSPATH')) { exit; }

/** Trusted providers are registered by the application, never by a saved archive value. */
function sp_archive_custom_sources(string $post_type): array
{
    $sources = (array) apply_filters('sp_archive_custom_filter_sources', [], $post_type);
    return array_filter($sources, static fn($source): bool => is_array($source) && is_callable($source['items'] ?? null));
}

function sp_archive_normalize_custom_filters($filters, string $post_type = ''): array
{
    $output = [];
    foreach (sp_archive_decode_json_array($filters) as $filter) {
        if (!is_array($filter)) { continue; }
        $name = sanitize_key((string) ($filter['name'] ?? ''));
        $type = sanitize_key((string) ($filter['post_type'] ?? $post_type));
        if ($name === '' || !isset(sp_archive_custom_sources($type)[$name])) { continue; }
        $ui = sanitize_key((string) ($filter['ui'] ?? 'select'));
        $output[$name] = ['type' => 'custom', 'name' => $name, 'post_type' => $type,
            'query_arg' => sanitize_key((string) ($filter['query_arg'] ?? $name)) ?: $name,
            'ui' => in_array($ui, ['select', 'multiselect', 'radio', 'buttons', 'checkbox'], true) ? $ui : 'select',
            'label' => sanitize_text_field((string) ($filter['label'] ?? ''))];
    }
    return array_values($output);
}

function sp_archive_custom_items(array $filter): array
{
    static $cache = [];
    $key = $filter['post_type'] . ':' . $filter['name'];
    if (isset($cache[$key])) { return $cache[$key]; }
    $source = sp_archive_custom_sources($filter['post_type'])[$filter['name']] ?? null;
    $items = [];
    if ($source) {
        foreach ((array) call_user_func($source['items']) as $slug => $item) {
            $slug = (string) $slug;
            if ($slug === '' || $slug === 'all' || sanitize_title($slug) !== $slug || !is_array($item)) { continue; }
            $items[$slug] = ['label' => sanitize_text_field((string) ($item['label'] ?? $slug)),
                'ids' => array_values(array_unique(array_filter(array_map('absint', (array) ($item['ids'] ?? [])))))];
        }
    }
    return $cache[$key] = $items;
}

function sp_archive_custom_options(array $filter): array
{
    return array_map(static fn($item): string => $item['label'], sp_archive_custom_items($filter));
}

function sp_archive_custom_post_ids(array $filters, array $values, ?array $ids = null): ?array
{
    foreach ($filters as $filter) {
        if (($filter['type'] ?? '') !== 'custom') { continue; }
        // Keep malformed non-empty input restrictive, consistent with relationship sources.
        $selected = sp_archive_relationship_values($values[$filter['name']] ?? '');
        if (!$selected) { continue; }
        $items = sp_archive_custom_items($filter); $matched = [];
        foreach ($selected as $slug) { $matched = array_merge($matched, $items[$slug]['ids'] ?? []); }
        $matched = array_values(array_unique($matched));
        $source = sp_archive_custom_sources($filter['post_type'])[$filter['name']] ?? [];
        if (is_callable($source['match'] ?? null)) {
            $narrowed = (array) call_user_func($source['match'], $selected, $values, $matched);
            $matched = array_values(array_intersect($matched, array_map('absint', $narrowed)));
        }
        $ids = $ids === null ? $matched : array_values(array_intersect($ids, $matched));
    }
    return $ids;
}
