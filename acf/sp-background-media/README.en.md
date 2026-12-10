# Responsive Background ACF field

`sp_background_media` is a reusable PHP Kit ACF field for image/video backgrounds with
responsive variants, per-breakpoint positioning, and solid or gradient overlays. Video
mode accepts separate MP4 and WEBM sources plus a full-resolution poster image.

## Field declaration

```php
->addField( 'background', 'sp_background_media', [
	'label'         => __( 'Background', 'acf' ),
	'required'      => 0,
	'responsive'    => 1,
	'allow_video'   => 1,
	'allow_overlay' => 1,
] )
```

The field may contain media, an overlay, or both. When media is used, the
Desktop attachment is its base; Tablet and Mobile attachments are optional and
inherit from the preceding larger breakpoint. Sizing and X/Y position remain
independently configurable for every breakpoint. An enabled solid/gradient
overlay is saved and rendered even when every media attachment is empty.

When the theme exposes `sp_theme_breakpoint()`, breakpoints come from its configuration. Other projects can use the `sp_background_media_breakpoints` filter; portable defaults are `576px` and `1024px`.

- Desktop: `>= tablet`
- Tablet: `>= mobile` and `< tablet`
- Mobile: `< mobile`

## Per-render breakpoints

Pass numeric pixel boundaries through `breakpoints` when one component needs
its own responsive media ranges:

```php
display_background_media( $background, [
	'breakpoints' => [
		'mobile' => 480,
		'tablet' => 800,
	],
] );
```

`tablet` is the Desktop/Tablet boundary; `mobile` is the Tablet/Mobile boundary.
Omitted keys keep the existing theme/filter defaults. Explicit values take
precedence over `sp_theme_breakpoint()` for this render only. Values are
validated and kept in ascending order. Resolve named theme breakpoints to
numbers in application code before passing them to the renderer.

The override applies to `<picture>` source queries, focal points, sizing and
image/video layer visibility together. The renderer emits a scoped stylesheet
for custom configurations so multiple configurations can coexist. Calls without
this option keep their existing markup and behavior. ACF tabs, saved media,
inheritance and the global breakpoint configuration are unchanged.

## Saved value

```php
[
	'desktop' => [
		'media_type'    => 'video',
		'attachment_id' => 123, // Active compatibility ID.
		'image_id'      => 0,
		'mp4_id'        => 123,
		'webm_id'       => 124,
		'poster_id'     => 456,
		'fit'           => 'cover',
		'position_x'    => 50,
		'position_y'    => 50,
	],
	'tablet' => [
		'attachment_id' => 0,
		'poster_id'     => 0,
		'fit'           => 'cover',
		'position_x'    => 40,
		'position_y'    => 50,
	],
	'mobile' => [
		'attachment_id' => 789,
		'poster_id'     => 0,
		'fit'           => 'cover',
		'position_x'    => 65,
		'position_y'    => 50,
	],
	'overlay' => [
		'enabled' => 1,
		'type'    => 'gradient',
		'color'   => '#000000',
		'opacity' => 40,
		'angle'   => 180,
		'stops'   => [
			[ 'color' => '#111111', 'opacity' => 80, 'position' => 0 ],
			[ 'color' => '#6F3547', 'opacity' => 55, 'position' => 45 ],
			[ 'color' => '#FFFFFF', 'opacity' => 0, 'position' => 100 ],
		],
	],
]
```

Gradient stops are repeatable (2–8 rows). Existing values saved with the former
`start_*` / `end_*` keys are migrated transparently when the field is loaded and
saved. Color controls use compact swatches from `color_palette_config()`, a
native color input and a custom HEX input. The editor synchronizes the complete
composite value into one hidden JSON state before ACF validation/submission, so
dynamic gradient rows remain stable inside repeaters and flexible content.

## Frontend

Place the rendered background as the first child of a positioned container:

```php
<section class="hero">
	<?php
		display_background_media( get_sub_field( 'background' ), [
			'class'   => 'hero__background',
			'loading' => 'eager',
			'z_index' => 0,
		] );
	?>
	<div class="hero__content">...</div>
</section>
```

```scss
.hero {
	isolation: isolate;
	position: relative;
}

.hero__content {
	position: relative;
	z-index: 1;
}
```

Use `sp_get_background_media( $value )` when normalized structured data is
needed without HTML. When all variants are images, the browser selects them
natively from one `<picture>` with breakpoint-specific `<source media>` and
WordPress `srcset` data. Video and mixed variants are rendered as separate
breakpoint layers and switched by CSS media queries; no frontend JavaScript is
loaded by this field. Videos use native muted autoplay and looping. WEBM is
listed first and MP4 is used as the compatibility fallback. Existing values
that stored one video in `attachment_id` are migrated automatically. By default
CSS replaces videos with their poster when the visitor requests reduced motion;
pass `respect_reduced_motion => false` to override.

For a text-theme class, `sp_background_media_overlay_color()` returns the solid
overlay color or the interpolated gradient color at a requested position:

```php
$background  = get_sub_field( 'background' );
$section_bg  = sp_background_media_overlay_color( $background, 50 );
$color_theme = $section_bg && is_color_dark( $section_bg )
	? 'light-text'
	: 'dark-text';
```

The position is `0–100%` along the configured gradient and defaults to `50`.
The helper intentionally evaluates the overlay color itself; opacity and the
brightness of an underlying image cannot be represented by one deterministic
HEX value.

## ACF field breakpoint settings

The field editor exposes `Tablet starts below` (`breakpoint_tablet`) and
`Mobile starts below` (`breakpoint_mobile`). Theme default preserves existing
behavior. Register named choices with `sp_background_media_breakpoint_options`,
returning a map such as `['mobile' => 480, 'small-tablet' => 800, 'tablet' => 1100]`.
The selected field definition is resolved when ACF formats its value, so ordinary
`display_background_media(get_field('background'))` calls honor it automatically.
Raw/unformatted ACF values require passing the resolved `breakpoints` explicitly.
Explicit render arguments take precedence. Stored media values and field keys
remain unchanged.
