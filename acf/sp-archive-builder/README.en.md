# SP Archive Builder

`archive_builder` and `taxonomy_archive_builder` are ACF field types for configurable post and taxonomy-term archives. Both use the same editor UI and frontend archive runtime, including filters, sorting, per-page controls, AJAX pagination, load more / infinite scroll, empty states, confirm/reset buttons, and reusable granular render helpers.

The active field implementation lives in:

```text
acf/sp-archive-builder/index.php
acf/sp-archive-builder/taxonomy.php
```

PHP Kit loads this entrypoint when `archive-builder` is enabled in the `acf` configuration.

The taxonomy implementation is required by the main entrypoint, so both builders are distributed as one module.

## Field Config

Use the field in section `fields.php`:

```php
->addFields( archive_builder( 'archive', [
    'label'           => __( 'Archive Settings', 'ACF' ),
    'post_type'       => 'case_study',
    'source_mode'     => 'all', // `all` or `manual`.
    'filters_enabled' => 1,
    'confirm'         => 1,
    'reset'           => 1,
    'disable_empty'   => 1,
    'term_scope'      => [
        'case_study_industry' => [ 'healthcare', 'finance' ],
    ],

    'filters' => [
        'case_study_industry' => [ 'enabled' => 1, 'ui' => 'buttons', 'terms_mode' => 'children' ],
        'case_study_service'  => [ 'enabled' => 1, 'ui' => 'buttons' ],
        'case_study_location' => [ 'enabled' => 1, 'ui' => 'select' ],
    ],

    'per_page'        => 9,
    'per_page_choices' => [ 6, 9, 12, 'all' ],
    'load_more_label' => 'Show more',
    'all_label'       => 'All',
    'group_on_all'    => 0,
    'pagination_type' => 'pagination',
    'order_mode'      => 'newest',

    'page_arg'        => 'page',
    'url_page_arg'    => 'page',
    'sort_arg'        => 'case_sort',
    'per_page_arg'    => 'case_per_page',
] ) )
```

In Manual mode, editors select and drag posts into the required order with Smart Relationship. Pagination and filters stay limited to that selection. Public and editor sorting controls are disabled because the manual order is authoritative.

## Relationship filters for post archives

Use `relationship_filters` to filter archive posts through existing reverse
relationships. This is a developer-defined field/setup option, not a new ACF
settings panel. It works alongside the existing taxonomy `filters`.

```php
sp_archive_setup($archive, 'php/cards/testimonial-card', [
    'url_page_arg' => 'testimonials-page',
    'sort_arg' => 'testimonials-sort',
    'relationship_filters' => [
        'testimonial_industry' => [
            'post_type' => 'markets',
            'reverse_field' => 'linked_testimonials',
            'alt_title' => 'short_title',
            'all_label' => 'Industries',
            'ui' => 'select',
        ],
        'testimonial_service' => [
            'post_type' => 'services',
            'reverse_field' => 'linked_testimonials',
            'alt_title' => 'short_title',
            'all_label' => 'Service',
            'ui' => 'select',
        ],
    ],
]);
```

Enable `filters_enabled` in the archive field/config. The same definitions can
be supplied as `relationship_filters` to `archive_builder()` or an ACF field
definition; ACF `format_value()` merges them into the returned archive config.
Setup options override field-level relationship definitions for that instance.
Use `sp_archive_filters()` to render the controls and `sp_archive_sort()` for
sorting. Keep the usual cards, pagination and JSON config wrappers.
For a Reset button, call `sp_archive_reset()` in the section template and enable
`reset` in the ACF field. The ACF toggle allows rendering; it does not insert
markup into a custom template automatically.

- The key is the control name. Optional `name` overrides it; optional `query_arg`
  sets a different public URL parameter. Use unique names that do not collide
  with taxonomy controls, pagination, sort, per-page or AJAX payload fields.
  Setup skips conflicting definitions.
- `post_type` supplies published source posts, ordered by title. The current
  archive language also applies to the source options.
- `reverse_field` names post metadata **on the source post** containing an array
  of archive post IDs. For example, a Service's `linked_testimonials` contains
  testimonial IDs. `sp-post-relationships` already maintains these reverse
  fields; other integrations must maintain their own reverse arrays.
- `ui` accepts `select`, `multiselect`, `buttons`, `radio` and `checkbox`.
  Optional `label` is the control title; `all_label` is its empty-choice label.
- `alt_title` sets the post metadata field used for option labels independently
  for each filter (default: `short_title`). Missing, blank or non-scalar values
  fall back to `get_the_title()`. Set `alt_title` to an empty string to always
  use the regular post title.
- Values in controls, AJAX and URLs are source post slugs
  (`post_name`), for example `?testimonial_service=energy-audits-for-buildings`.
  Existing numeric-ID links remain accepted and are normalized to slugs in
  the archive state; a real numeric slug takes precedence over a legacy ID.
  The slug `all` is reserved for the empty choice.
- Multiple choices in one filter use OR; separate
  filters use AND. Manual selection, taxonomy filters and `term_scope` further
  restrict that intersection. Manual order remains authoritative.
- No selection means no relationship restriction. Empty matches return zero
  results; draft, deleted, wrong-type and malformed source IDs cannot broaden
  the query. Draft target posts are excluded by the normal published-post query.
- Relationship constraints run before SQL pagination and sorting. Load more,
  infinite scroll, confirm/reset and `disable_empty` use the same constraints.
  `group_on_all` remains a taxonomy-only feature.
- Definitions are stored in the server-side archive token. AJAX only supplies
  selected slugs; client-provided source types and metadata keys are ignored.

**Frontend compatibility:** the frontend controller lives in the consuming
theme. A controller that previously admitted only taxonomy filters must accept
the new `type: "relationship"` discriminator, then be rebuilt:

```js
this.filters = (this.cfg.filters || parseJson(section.dataset.filters || "", []))
    .filter(({name, taxonomy, type}) => name && (taxonomy || type === "relationship"));
```

The existing name-based control handling, AJAX payload and URL/history logic
remain shared. Do not invent a taxonomy name for a relationship filter.

Regression checks: `php tests/archive-builder.php`,
`php tests/archive-relationships.php` and `php tests/taxonomy-archive-builder.php`. On a disposable local WordPress site
with ACF, this package and compatible theme UI templates loaded, run
`wp eval-file tests/integration/archive-relationships-wp.php`. The integration test creates
temporary private post types and template fixtures under `php/cards/`, exercises
queries/setup/AJAX, and removes its records, files and transients in `finally`.

## Taxonomy Archive Field

```php
->addFields( taxonomy_archive_builder( 'industries', [
    'label'             => __( 'Industry Archive Settings', 'ACF' ),
    'taxonomy'          => 'case_study_industry',
    'source_mode'       => 'all', // `all` or `manual`.
    'hide_empty'        => 1,
    'top_level_only'    => 0,
    'filters_enabled'   => 1,
    'filter_ui'         => 'select',
    'per_page'          => 9,
    'pagination_type'   => 'infinity_scroll',
    'order_mode'        => 'az',
] ) )
```

Manual taxonomy mode uses Smart Taxonomy for selection and drag ordering. Pagination and filtering operate only inside the selected term IDs.

## Config Options

`post_type`:
Target post type for the query.

`filters_enabled`:
Enables or disables taxonomy filters globally.

`confirm`:
When enabled, `sp_archive_confirm()` can render a confirm/apply button. In JS, filter/sort/per-page changes do not auto-query while confirm mode is active. The query runs after clicking the confirm button.

`reset`:
When enabled, `sp_archive_reset()` can render a reset button. It clears filters, restores default sorting, restores default per-page value, and queries page 1.

`disable_empty`:
When enabled, filter options that would return zero posts are disabled. Availability is calculated server-side for the current filter combination and refreshed after each AJAX request.

`filters`:
Taxonomy filter definitions. Supported `ui` values:

```php
'buttons'
'select'
'multiselect'
'radio'
'checkbox'
```

Each filter also supports `terms_mode`: `selected`, `children`, or `parent`. `term_scope` limits the query and visible filter terms to configured taxonomy slugs.

`per_page`:
Default number of posts per page. Use `-1` or `all` to render every matching post without pagination.

`per_page_choices`:
Optional field-level list shown to editors. Values may be positive integers plus `-1` or `all`.

`load_more_label`, `all_label`:
Project-specific labels saved with the field configuration.

`group_on_all`:
Groups the unfiltered result by the first configured taxonomy filter while preserving pagination/load-more behavior.

`favorite_first`:
Optional runtime/field flag that puts posts with `_sp_favorite_post` first.

`pagination_type`:

```php
'pagination'
'load_more'
'infinity_scroll'
```

`order_mode`:
Default sort mode:

```php
'newest'
'oldest'
'az'
'za'
'menu_order'
```

`page_arg`:
Internal AJAX page argument.

`url_page_arg`:
Public URL page argument.

`sort_arg`:
URL/control argument used by `sp_archive_sort()`.

`per_page_arg`:
URL/control argument used by `sp_archive_per_page()`.

## Section Template Example

```php
<?php
    $section_id = get_sub_field( 'section_id' );
    $section_bg = get_sub_field( 'section_bg' );
    $archive    = get_sub_field( 'archive' );

    sp_archive_setup( $archive, 'template_parts/section-archive-cases/card' );
?>

<section class="section-archive-cases" style="--section-bg: <?= esc_attr( $section_bg ); ?>" <?php if ( $section_id ) : ?>id="<?= esc_attr( $section_id ); ?>"<?php endif; ?> <?= sp_archive_attr(); ?>>
    <div class="container">
        <div class="grid-cols-12 small-tablet-grid-cols-1">
            <div class="full-row d-[flex] f-dir-[column] gap-[10px]">
                <div class="d-[flex] gap-[20px] jc-[center]">
                    <?php sp_archive_filters( 'All', '234' ); ?>
                    <?php sp_archive_sort( [], 'Sort', '234' ); ?>
                    <?php sp_archive_per_page( [ 6 => '6', 9 => '9', 12 => '12' ], 'Show', '234' ); ?>
                </div>

                <div class="d-[flex] gap-[20px] jc-[center]">
                    <?php sp_archive_confirm( 'Застосувати фільтри', 'main-button main-button--small' ); ?>
                    <?php sp_archive_reset( 'Видалити фільтри', 'main-button main-button--small' ); ?>
                </div>
            </div>

            <?php sp_archive_cards( 'grid-cols-3 full-row gap-5 laptop-grid-cols-2' ); ?>
            <?php sp_archive_pagination( 'full-row' ); ?>
        </div>
    </div>

    <?php sp_archive_config(); ?>
</section>
```

## Required Template Flow

Call these in order:

```php
sp_archive_setup( $archive, 'template_parts/my-section/card' );
```

Then inside the `<section>`:

```php
<?= sp_archive_attr(); ?>
sp_archive_filters();
sp_archive_sort();
sp_archive_per_page();
sp_archive_confirm();
sp_archive_reset();
sp_archive_cards();
sp_archive_pagination();
sp_archive_config();
```

`sp_archive_config()` must be inside the element with `sp_archive_attr()` because JS reads the JSON config from the section.

## Granular Render Helpers

`sp_archive_attr(): string`
Returns `data-sp-archive`.

`sp_archive_config(): void`
Outputs hidden JSON config for JS.

`sp_archive_filters(string $all_label = '', string $class = ''): void`
Renders configured taxonomy filters. `$class` is passed into each child filter control.

`sp_archive_sort(array $options = [], string $title = '', string $class = ''): void`
Renders a sort select. Requires `sort_arg` in config or setup options.

Default options:

```php
newest      Newest first
oldest      Oldest first
az          A-Z
za          Z-A
menu_order  Featured
```

Custom example:

```php
sp_archive_sort(
    [
        [ 'value' => 'newest', 'label' => 'Newest' ],
        [ 'value' => 'oldest', 'label' => 'Oldest' ],
        [ 'value' => 'az',     'label' => 'A-Z' ],
        [ 'value' => 'za',     'label' => 'Z-A' ],
    ],
    'Sort',
    '234'
);
```

`sp_archive_per_page(array $options = [], string $title = '', string $class = ''): void`
Renders a posts-per-page select. Uses `per_page_arg`.

Example:

```php
sp_archive_per_page(
    [ 6 => '6', 9 => '9', 12 => '12', -1 => 'All' ],
    'Show',
    '234'
);
```

Pass card and empty-state templates as readable theme-relative paths, without `.php`. WordPress resolves child and parent themes; `THEME_DIR` is not required. UI components check common folders only as optional fallbacks: none of these folders is mandatory. Set `sp_archive_component_template` or `sp_archive_pagination_template` to any readable theme-relative template path. The standalone sanitizer retains its legacy prefix allow-list; extend it with `sp_archive_template_prefixes` if needed.

## Multilingual behavior

The active Polylang or WPML language is stored in the server-side archive token and passed to every normal and AJAX query. AJAX requests switch the multilingual context before rendering cards, so translated labels and templates use the same language as the archive page.

The AJAX nonce action defaults to `ajax_global`. A project using another dedicated nonce can configure the single accepted action:

```php
add_filter('sp_archive_nonce_action', static fn(): string => 'sp_ajax_nonce');
```

`sp_archive_confirm(string $label = '', string $class = ''): void`
Renders a confirm/apply button only when `confirm => 1`.

`sp_archive_reset(string $label = '', string $class = ''): void`
Renders a reset button only when `reset => 1`.

`sp_archive_cards(string $class = ''): void`
Renders the card list wrapper with `data-sp-archive-list`.

`sp_archive_pagination(string $class = ''): void`
Renders the pagination wrapper with `data-sp-archive-pagination`. If there is no pagination HTML, the wrapper is rendered empty without whitespace so CSS `:empty { display: none; }` works.

## Confirm And Reset Button Behavior

Confirm button:

- Renders disabled by default.
- Becomes enabled when filters, sort, or per-page differ from currently applied state.
- Runs AJAX query for page 1.
- In confirm mode, changing controls does not query automatically.

Reset button:

- Disabled when filters, sort, and per-page are default/empty.
- Clears all filters.
- Resets sort to `order_mode`.
- Resets per-page to `per_page`.
- Runs AJAX query for page 1.

## AJAX Behavior

The JS module reads:

```html
<script type="application/json" data-sp-archive-config>...</script>
```

AJAX sends:

```text
archive_token
paged
sort
per_page
taxonomy filter values
```

Server-side sensitive config comes from the transient token:

```php
post_type
filters
card_template
empty_template
pagination_type
order_mode
page_arg
url_page_arg
sort_arg
per_page_arg
```

AJAX response includes:

```text
html
pagination
found
max_pages
current_page
has_next
filter_availability
```

## Empty State

By default, `sp_archive_setup()` looks for an empty template next to the card template:

```text
template_parts/my-section/card.php
template_parts/my-section/empty.php
```

For case studies:

```text
template_parts/section-archive-cases/empty.php
```

You can override it:

```php
sp_archive_setup(
    $archive,
    'template_parts/section-archive-cases/card',
    [ 'empty_template' => 'template_parts/section-archive-cases/empty' ]
);
```

## Pagination Scroll

When a numbered pagination link is clicked, JS updates the list by AJAX and scrolls to `[data-sp-archive-list]`.

The scroll offset accounts for:

```text
#wpadminbar
#header
.header.fixed-block
.fixed-block.sticky
```

and subtracts an additional `20px`.

## URL State

The URL can store:

```text
page
taxonomy filter args
sort_arg
per_page_arg
```

On browser back/forward, JS restores filters, sort, per-page and queries the correct page.

## Disable Empty Options

Enable it in the field config:

```php
'disable_empty' => 1,
```

The server calculates an availability map for each taxonomy filter:

```php
[
    'case_study_industry' => [
        'all'     => true,
        'roofing' => true,
        'hvac'    => false,
    ],
]
```

The front-end applies this map to every supported UI mode:

```php
'buttons'
'select'
'multiselect'
'radio'
'checkbox'
```

Options with `false` are disabled because selecting them together with the current active filters would render the empty card. Currently selected options stay enabled so the visitor can remove or reset them.

## Notes

- Use `sp_archive_filters()` for taxonomy controls.
- Use `sp_archive_sort()` for sorting controls.
- Use `sp_archive_per_page()` for posts-per-page controls.
- Use `sp_archive_confirm()` if changes should wait for an explicit apply action.
- Use `sp_archive_reset()` to clear every archive control.
- Keep `sp_archive_config()` inside the archive section.
- Keep `sp_archive_cards()` wrapper present; JS depends on `data-sp-archive-list`.
- Keep `sp_archive_pagination()` wrapper present; JS depends on `data-sp-archive-pagination`.

## Page-level archive configuration (opt-in)

Set `editor_config => 1` on an `archive_builder` field to let page editors choose the post type, taxonomy restrictions, ordered visitor filters (source, label and UI), and search visibility. `allowed_post_types` limits their choices; an empty list allows the existing post-type choice list. With the flag disabled or absent, the existing field/editor behavior and saved value format are unchanged.

```php
'editor_config' => 1,
'allowed_post_types' => ['case_study', 'article'],
'editor_relationships' => [
    'case_study' => [
        'service' => ['post_type' => 'service', 'reverse_field' => 'linked_case_studies', 'label' => 'Services'],
    ],
],
```

Taxonomy sources come from the selected post type. Relationship sources registered by `sp-post-relationships` are discovered through ACF field metadata. Custom sources and stable aliases may also be supplied per post type through `editor_relationships` in server-side field configuration (or an application's `acf/load_field` filter). Explicit definitions take precedence and duplicate pairs are omitted. No generated field keys or project paths are required. Editors choose a source ID; metadata keys and target types submitted in the browser are ignored. Taxonomy and relationship filters can be interleaved. `filter_order` preserves this order in the runtime, while `label` overrides a taxonomy filter's displayed title.

Saved values retain the existing pagination/manual fields and add `editor_configured`, `post_type`, `term_scope`, `editor_filters` and `search_enabled`. Each editor filter stores `source` (`taxonomy:slug` or `relationship:name`), `enabled`, `label`, `ui` and `terms_mode`. Legacy rows without `enabled` remain enabled. Switching a row off preserves its display preferences but removes it from runtime filters. Saving zero filters is explicit and does not restore defaults. The manual picker follows the selected post type and drops IDs of other types. `format_value()` resolves these choices against server configuration and returns the standard archive runtime configuration.

To enable **Related** for specific owner and target post types, set `$field['editor_related_fields'][$owner_type][$target_type] = $relationship_name` on the server. Use the ACF Relationship field name on the owner. The editor keeps manual picks separately. The formatted field reads the current relationship in order and passes it to the standard ordered query and pagination. An empty or unavailable relationship yields no posts.

The read-only Relations list mirrors the selected ACF field in the current form, including unsaved changes and drag order. It counts linked posts before archive filters and pagination, excluding taxonomy targets. The list adds no form inputs. If the picker is unavailable, the editor reports this instead of showing a misleading count.

Content restrictions (`term_scope`) always constrain the query, even if no corresponding visitor filter is shown. Visitor choices further narrow that scope. Templates must use the formatted field value, respect each filter's `ui` and `label`, and pass an empty `search_arg` when `search_enabled` is false. Templates must not overwrite `filters` or `relationship_filters` after reading the field. Use distinct URL arguments for multiple sections. Old saved values without `editor_configured` inherit field defaults until saved in the new editor; applications may hydrate legacy section values through `acf/load_value` without renaming their keys or changing stored relationships.

Field Groups defines **Available content types** and **Available filters**; page editors see a toggle list with display controls, reorder arrows and expandable row settings. The source allow-list is stored as `editor_filter_sources[post_type]` (source IDs), with `editor_sources_configured => 1` to distinguish an explicit empty list from legacy defaults. Without this flag, all discovered sources remain available. Fixed `term_scope` restrictions remain independent of that visitor-filter allow-list. Technical request parameters are under the closed Advanced disclosure.

The page editor uses the full available field width, with general settings, fixed content restrictions and visitor filters stacked in that order. Display types use compact single-choice buttons. Disabled filters keep their controls visible and retain their preferences. Filter settings expand in place; reorder controls and disclosures support the keyboard, and motion respects `prefers-reduced-motion`. Manual mode displays the selection order while preserving the automatic sort preference. These styles and behaviors are scoped to `editor_config`; existing non-editor builders retain their UI.

### Application-defined filter sources

Register trusted computed sources with `sp_archive_custom_filter_sources` (arguments: sources, archive post type). Each source is keyed by a stable URL-safe name and provides `label` and an `items` callback returning `slug => [label => string, ids => int[]]`. An optional `match(selectedSlugs, allFilterValues, matchedIds)` callback can narrow results for dependent facets; it cannot add IDs outside the selected items.

Enable a source through `custom_filters` (`name`, `post_type`, `ui`, optional `label` / `query_arg`) or the page-level editor (`custom:source-name`). Providers are resolved server-side on each request; callbacks and item lists are never accepted from stored/browser configuration. Custom facets use the existing rendering, AJAX, counts, reset, pagination and manual-selection intersection. Unknown or malformed non-empty selections remain restrictive.

`editor_scope_taxonomies[post_type]` may limit the taxonomy lists shown under permanent block scope. Existing selected taxonomy scopes remain visible even if omitted from that list, preserving their editability. Without this setting the editor keeps its previous behavior.

The `sp_archive_query_args` filter receives the final WordPress query arguments and archive context. Applications may use it to select an alternate date field for sorting; the default query is unchanged.


## Category pages in relationship facets

A server-defined relationship filter may opt into `taxonomies => ['topic']` and `related_post_type => 'portfolio'`. These taxonomies must belong to the source `post_type`. Category options use distinct `term:<taxonomy>:<id>` URL values and resolve direct native object/term assignments, narrowed to `related_post_type` when configured. Existing post slugs and legacy numeric post IDs keep their meaning; category IDs are never interpreted as post IDs. OR/AND facet behavior, manual ordering, SQL paging and unknown-value restrictions are unchanged. Pair metadata from the mixed Post Relationships editor carries these options into editor discovery; applications using explicit aliases should include them in their server-side definitions.

### Optional slider

Set `allow_slider` to `1` on an `editor_config` field when the theme provides a slider template. Grid remains the default. When `($archive['display_mode'] ?? 'grid') === 'slider'`, use `new WP_Query(sp_archive_slider_query_args($archive))` with the **formatted** field value. Render the results in the theme carousel and skip archive setup, filters and pagination. Manual and Related include the full published selection in order. All posts uses Number of posts as the total limit. Term scope applies in both modes. Switching back to Grid restores the grid controls.
