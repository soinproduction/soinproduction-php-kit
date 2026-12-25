<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('ABSPATH', __DIR__ . '/');
define('THEME_DIR', dirname(__DIR__));
define('THEME_SLUG', 'php-kit-test');

function add_action(...$args): void {}
function add_filter(...$args): void {}
function sanitize_key(string $value): string { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)) ?? ''; }
function sanitize_title(string $value): string { return sanitize_key($value); }
function absint($value): int { return abs((int) $value); }
function wp_unslash($value) { return $value; }
function post_type_exists(string $postType): bool { return in_array($postType, ['post', 'case_study'], true); }
function wp_parse_args($args, array $defaults = []): array { return array_merge($defaults, is_array($args) ? $args : []); }
function apply_filters(string $hook, $value, ...$args) {
    if ($hook === 'sp_archive_custom_filter_sources' && ($args[0] ?? '') === 'case_study') {
        return ['stage' => ['label' => 'Stage', 'items' => static fn() => ['active' => ['label' => 'Active', 'ids' => [12, 34]], 'closed' => ['label' => 'Closed', 'ids' => [56]]]],
            'region' => ['items' => static fn() => ['north' => ['label' => 'North', 'ids' => [34, 56]]], 'match' => static fn() => [34, 9999]]];
    }
    return $hook === 'wpml_current_language' ? 'uk' : $value;
}
function sanitize_text_field(string $value): string { return strip_tags($value); }

require dirname(__DIR__) . '/acf/sp-archive-builder/index.php';

$query = sp_archive_query_args([
    'post_type'     => 'case_study',
    'per_page'      => 'all',
    'favorite_first' => true,
    'lang'          => 'uk',
]);

$manualQuery = sp_archive_query_args([
    'post_type' => 'case_study',
    'per_page'  => 3,
    'post__in'  => [12, '34', 12, 0],
    'sort'      => 'manual',
]);

$emptyManualQuery = sp_archive_query_args([
    'post_type' => 'case_study',
    'post__in'  => [],
]);

$custom = sp_archive_normalize_custom_filters([['name' => 'stage', 'type' => 'custom', 'post_type' => 'case_study'], ['name' => 'region', 'post_type' => 'case_study']]);
$customArgs = static fn(array $values, ?array $ids = null) => sp_archive_query_args(['post_type' => 'case_study', 'filters' => $custom, 'filter_values' => $values, 'post__in' => $ids]);
function get_object_taxonomies(...$args): array { return []; }
function sp_acf_smart_relationship_post_type_choices(): array { return ['post' => 'Posts', 'case_study' => 'Case studies']; }
function get_post_type($id): string { return in_array($id, [12, 34, 56], true) ? 'case_study' : 'post'; }
function get_field($name, $id, $format) {
    return $id === 7 && $name === 'examples' && !$format ? ['34', 12, 34, 99, 0] : [];
}

$field = ['editor_config' => 1, 'editor_related_fields' => ['post' => ['case_study' => 'examples']]];
$selection = ['post_type' => 'case_study', 'source_mode' => 'related', 'manual_posts' => ['ids' => [56]],
    'per_page' => 1, 'pagination_type' => 'load_more', 'order_mode' => 'oldest'];
$stored = sp_archive_editor_stored_value(sp_archive_editor_config($selection, $field, 7));
$resolve = static fn($id, $settings) => sp_archive_editor_config($stored, $settings, $id, true);
$related = sp_archive_builder_query_args($resolve(7, $field), [], 2);
$sliderField = ['allow_slider' => 1] + $field;
$slideInput = ['display_mode' => 'slider'] + $selection;
$slides = sp_archive_editor_stored_value(sp_archive_editor_config($slideInput, $sliderField, 7));
$slideQuery = sp_archive_slider_query_args(sp_archive_editor_config($slides, $sliderField, 7, true));
$checks = [
    'slider requires field support' => sp_archive_editor_stored_value(sp_archive_editor_config($slideInput, $field, 7)) === $stored,
    'grid restores previous settings' => sp_archive_editor_stored_value(sp_archive_editor_config(['display_mode' => 'grid'] + $slides, $sliderField, 7)) === $stored,
    'slider preserves grid and manual settings' => ($slides['display_mode'] ?? '') === 'slider' && array_diff_key($slides, ['display_mode' => true]) === $stored,
    'invalid mode falls back to grid' => !isset(sp_archive_editor_config(['display_mode' => 'invalid'], $sliderField, 7)['display_mode']),
    'slider follows current language' => $slideQuery['lang'] === 'uk',
    'manual slider uses picker order' => sp_archive_slider_query_args(['source_mode' => 'manual', 'manual_posts' => ['ids' => [34, 12]]])['post__in'] === [34, 12],
    'slider uses live ordered selection' => $slideQuery['post__in'] === [34, 12] && $slideQuery['orderby'] === 'post__in',
    'slider includes all picks without paging' => $slideQuery['posts_per_page'] === -1 && $slideQuery['no_found_rows'],
    'raw related slider fails closed' => sp_archive_slider_query_args($slides)['post__in'] === [0],
    'empty slider stays empty' => sp_archive_slider_query_args($resolve(8, $field))['post__in'] === [0],
    'all posts slider respects limit' => sp_archive_slider_query_args(['per_page' => 3])['posts_per_page'] === 3,
    'unformatted related input stays empty' => sp_archive_builder_query_args($stored)['post__in'] === [0],
    'related retains manual picks on save' => $stored['source_mode'] === 'related' && $stored['manual_posts']['ids'] === [56],
    'related retains presentation settings' => $stored['pagination_type'] === 'load_more' && $stored['order_mode'] === 'oldest',
    'related uses typed unique IDs in field order' => $related['post__in'] === [34, 12] && $related['orderby'] === 'post__in',
    'related preserves paging' => $related['posts_per_page'] === 1 && $related['paged'] === 2,
    'empty relationship stays empty' => sp_archive_builder_query_args($resolve(8, $field))['post__in'] === [0],
    'unsupported owner stays empty' => sp_archive_builder_query_args($resolve(12, $field))['post__in'] === [0],
    'no mapping never uses the stored picks' => sp_archive_builder_query_args($resolve(7, []))['post__in'] === [0],
    'source mapping is server-only' => !isset($stored['editor_related_fields']),
    'manual stays independent' => sp_archive_editor_config(['source_mode' => 'manual'] + $stored, $field, 7, true)['manual_posts']['ids'] === [56],
    'all stays unrestricted' => sp_archive_editor_config(['source_mode' => 'all'] + $stored, $field, 7, true)['source_mode'] === 'all',
    'custom provider options retain slugs' => sp_archive_custom_options($custom[0]) === ['active' => 'Active', 'closed' => 'Closed'],
    'custom match callbacks cannot add unrelated IDs' => $customArgs(['region' => 'north'])['post__in'] === [34],
    'malformed URL values do not become All' => sp_archive_filter_values($custom, ['stage' => [['bad']]])['stage'] === '__invalid__',
    'custom values intersect across facets' => $customArgs(['stage' => 'active', 'region' => 'north'])['post__in'] === [34],
    'custom values use OR within a facet' => $customArgs(['stage' => ['active', 'closed']])['post__in'] === [12, 34, 56],
    'custom values preserve manual intersection order' => $customArgs(['stage' => 'active'], [34, 56, 12])['post__in'] === [34, 12],
    'unknown custom values return no posts' => $customArgs(['stage' => 'unknown'])['post__in'] === [0],
    'malformed custom values remain restrictive' => $customArgs(['stage' => [['bad']]])['post__in'] === [0],
    'All custom values do not constrain the query' => !isset($customArgs(['stage' => 'all'])['post__in']),
    'unregistered custom providers are rejected' => sp_archive_normalize_custom_filters([['name' => 'untrusted', 'post_type' => 'case_study', 'items' => 'phpinfo']]) === [],

    'all normalizes to unlimited'                => sp_archive_normalize_per_page('all') === -1,
    'minus one stays unlimited'                  => sp_archive_normalize_per_page(-1) === -1,
    'invalid per-page value uses fallback'       => sp_archive_normalize_per_page(0, 12) === 12,
    'WPML language is detected'                  => sp_archive_current_language() === 'uk',
    'query preserves unlimited posts'            => $query['posts_per_page'] === -1,
    'query forwards multilingual language'       => $query['lang'] === 'uk',
    'favorite ordering uses named meta clause'   => isset($query['orderby']['sp_favorite_first']),
    'favorite metadata query remains optional'   => isset($query['meta_query']['sp_favorite_first']),
    'manual selection limits the WordPress query' => $manualQuery['post__in'] === [12, 34],
    'manual selection keeps configured page size' => $manualQuery['posts_per_page'] === 3,
    'manual selection preserves editor order'      => $manualQuery['orderby'] === 'post__in',
    'empty manual selection returns no posts'      => $emptyManualQuery['post__in'] === [0],
];

$failed = array_keys(array_filter($checks, static fn(bool $passed): bool => ! $passed));
if ($failed !== []) {
    fwrite(STDERR, 'Archive Builder failures: ' . implode(', ', $failed) . PHP_EOL);
    exit(1);
}

echo 'Archive Builder: ' . count($checks) . " checks passed.\n";
