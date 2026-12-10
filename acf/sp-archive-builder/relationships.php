<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Relationship filters are server-defined. Each option is a published source
 * post whose reverse_field contains an array of IDs belonging to the archive.
 */
function sp_archive_normalize_relationship_filters($filters): array
{
    $output = [];
    foreach (sp_archive_decode_json_array($filters) as $key => $filter) {
        if (! is_array($filter) || (isset($filter['enabled']) && ! $filter['enabled'])) {
            continue;
        }
        $name = sanitize_key((string) ($filter['name'] ?? (is_string($key) ? $key : '')));
        $post_type = sanitize_key((string) ($filter['post_type'] ?? ''));
        $reverse_field = sanitize_key((string) ($filter['reverse_field'] ?? ''));
        if ($name === '' || $reverse_field === '' || ! post_type_exists($post_type)) {
            continue;
        }
        $ui = sanitize_key((string) ($filter['ui'] ?? 'select'));
        $output[$name] = [
            'type'          => 'relationship',
            'name'          => $name,
            'query_arg'     => sanitize_key((string) ($filter['query_arg'] ?? $name)) ?: $name,
            'post_type'     => $post_type,
            'reverse_field' => $reverse_field,
            'alt_title'     => sanitize_key((string) ($filter['alt_title'] ?? 'short_title')),
            'ui'            => in_array($ui, ['select', 'multiselect', 'buttons', 'radio', 'checkbox'], true) ? $ui : 'select',
            'label'         => sanitize_text_field((string) ($filter['label'] ?? '')),
            'all_label'     => sanitize_text_field((string) ($filter['all_label'] ?? '')),
            'lang'          => sanitize_key((string) ($filter['lang'] ?? '')),
        ];
        $taxonomies = array_values(array_unique(array_filter((array) ($filter['taxonomies'] ?? []), static fn($name) => is_string($name) && taxonomy_exists($name) && is_object_in_taxonomy($post_type, $name))));
        if ($taxonomies) {
            $output[$name]['taxonomies'] = $taxonomies;
            $related_type = (string) ($filter['related_post_type'] ?? '');
            $output[$name]['related_post_type'] = post_type_exists($related_type) ? $related_type : '';
        }
    }
    return array_values($output);
}

/** Published source posts only; shared by rendering, validation and availability. */
function sp_archive_relationship_sources(array $filter): array
{
    static $cache = [];
    $post_type = $filter['post_type'];
    $language = $filter['lang'] ?? '';
    $alt_title = sanitize_key((string) ($filter['alt_title'] ?? 'short_title'));
    $key = $post_type . ':' . $language . ':' . $alt_title . ':' . md5(serialize([$filter['taxonomies'] ?? [], $filter['related_post_type'] ?? '']));
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $args = [
        'post_type'        => $post_type,
        'post_status'      => 'publish',
        'posts_per_page'   => -1,
        'orderby'         => ['title' => 'ASC', 'ID' => 'ASC'],
        'suppress_filters' => false,
    ];
    if ($language !== '') {
        $args['lang'] = $language;
    }
    $options = [];
    foreach (get_posts($args) as $post) {
        $slug = (string) $post->post_name;
        if ($slug === '' || $slug === 'all') { continue; }
        $alternate_title = $alt_title !== '' ? get_post_meta((int) $post->ID, $alt_title, true) : '';
        $alternate_title = is_scalar($alternate_title) ? trim((string) $alternate_title) : '';
        $options[$slug] = [
            'id' => (int) $post->ID,
            'label' => $alternate_title !== '' ? $alternate_title : get_the_title($post),
        ];
    }
    $taxonomies = (array) ($filter['taxonomies'] ?? []);
    if ($taxonomies) {
        $term_args = ['taxonomy'=>$taxonomies, 'hide_empty'=>false, 'orderby'=>'name'];
        if ($language !== '') { $term_args['lang'] = $language; }
        $terms = get_terms($term_args);
        if (!is_wp_error($terms)) {
            foreach ($terms as $term) {
                $options['term:'.$term->taxonomy.':'.$term->term_id] = ['id'=>(int) $term->term_id, 'label'=>$term->name, 'kind'=>'term', 'taxonomy'=>$term->taxonomy];
            }
        }
    }
    return $cache[$key] = $options;
}

function sp_archive_relationship_options(array $filter): array
{
    return array_map(static fn(array $source): string => $source['label'], sp_archive_relationship_sources($filter));
}

/** Keep malformed non-empty input restrictive instead of turning it into All. */
function sp_archive_relationship_values($value, ?array $filter = null): array
{
    $values = is_array($value) ? $value : (is_string($value) ? explode('|', $value) : [$value]);
    $output = [];
    $sources = $filter !== null ? sp_archive_relationship_sources($filter) : [];
    $legacy_ids = [];
    foreach ($sources as $slug => $source) {
        if (($source['kind'] ?? '') !== 'term') { $legacy_ids[(string) $source['id']] = (string) $slug; }
    }
    foreach ($values as $item) {
        if ($item === null || $item === '' || $item === 'all') { continue; }
        $item = is_string($item) || is_int($item) ? trim((string) $item) : '__invalid__';
        if ($item === '' || $item === 'all') { continue; }
        $term_reference = preg_match('/^term:[a-z0-9_\-]+:[1-9][0-9]*$/D', $item) && isset($sources[$item]) && ($sources[$item]['kind'] ?? '') === 'term';
        if ($item === '__invalid__' || (!$term_reference && sanitize_title($item) !== $item)) {
            $output[] = '__invalid__';
            continue;
        }
        // Preserve existing ID-based links, but prefer an actual numeric slug.
        $output[] = array_key_exists($item, $sources) ? $item : ($legacy_ids[$item] ?? $item);
    }
    return array_values(array_unique($output));
}

/** OR within a filter, AND between filters and an optional manual selection. */
function sp_archive_relationship_post_ids(array $filters, array $values, ?array $post_ids = null): ?array
{
    foreach ($filters as $filter) {
        if (($filter['type'] ?? '') !== 'relationship') {
            continue;
        }
        $selected = sp_archive_relationship_values($values[$filter['name']] ?? '', $filter);
        if (! $selected) {
            continue;
        }
        $sources = sp_archive_relationship_sources($filter);
        $matched = [];
        foreach ($selected as $slug) {
            if (! array_key_exists($slug, $sources)) {
                continue;
            }
            $source = $sources[$slug];
            if (($source['kind'] ?? '') === 'term') {
                $related = get_objects_in_term($source['id'], $source['taxonomy']);
                if (is_wp_error($related)) { $related = []; }
                if (!empty($filter['related_post_type'])) {
                    $related = array_filter($related, static fn($id) => get_post_type((int) $id) === $filter['related_post_type']);
                }
            } else {
                $related = get_post_meta($source['id'], $filter['reverse_field'], true);
            }
            if (is_array($related)) {
                $matched = array_merge($matched, array_filter(array_map('absint', $related)));
            }
        }
        $matched = array_values(array_unique($matched));
        $post_ids = $post_ids === null ? $matched : array_values(array_intersect($post_ids, $matched));
    }
    return $post_ids;
}
