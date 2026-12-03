# SP Media

`sp_universal_media` is an ACF content field for choosing a media source and display mode in one value. It supports Media Library image/video, YouTube, Vimeo, inline rendering, Fancybox triggers, and background media.

The field implementation lives in:

```text
acf/sp-media/index.php
```

## Field Config

Use a raw ACF field:

```php
->addField( 'media', 'sp_universal_media', [
    'label'    => __( 'Media', 'ACF' ),
    'required' => 0,
    'sources'  => [ 'library', 'youtube', 'vimeo' ],
    'displays' => [ 'inline', 'fancybox', 'background' ],
    'responsive' => 1,
] )
```

Restrict sources or display modes:

```php
->addField( 'video', 'sp_universal_media', [
    'label'    => __( 'Video', 'ACF' ),
    'sources'  => [ 'youtube', 'vimeo' ],
    'displays' => [ 'fancybox' ],
] )
```

## Config Options

`sources`:
Allowed media sources:

```php
'library'
'youtube'
'vimeo'
```

`displays`:
Allowed display modes:

```php
'inline'
'fancybox'
'background'
```

`responsive` defaults to `0`. It adds Desktop, Tablet, and Mobile tabs, matching
SP Background Media. Empty Tablet/Mobile values inherit the closest wider
media. All-image values use native `<picture><source media="…">` markup;
video, embed, and mixed values use scoped CSS media queries without extra JS.

```php
add_filter( 'sp_universal_media_breakpoints', static fn() => [
    'mobile'  => 576,
    'tablet'  => 1024,
] );
```

## Saved Value

Responsive fields use the same three-key shape as SP Background Media:

```php
[
    'desktop' => [ /* required fallback image value */ ],
    'tablet'  => [ /* optional image override */ ],
    'mobile'  => [ /* optional image override */ ],
]
```

Legacy single values remain valid and are moved into `desktop` when a field is
switched to responsive mode and saved.

Media Library image/video:

```php
[
    'source'        => 'library',
    'attachment_id' => 123,
    'display'       => 'inline',
    'poster_id'     => 456,
    'autoplay'      => 0,
    'muted'         => 0,
    'loop'          => 0,
    'controls'      => 1,
    'playsinline'   => 1,
    'custom_play'   => 1,
]
```

Remote video:

```php
[
    'source'      => 'youtube',
    'url'         => 'https://www.youtube.com/watch?v=...',
    'display'     => 'fancybox',
    'poster_id'   => 456,
    'autoplay'    => 0,
    'muted'       => 0,
    'loop'        => 0,
    'controls'    => 1,
    'playsinline' => 1,
    'custom_play' => 1,
]
```

## Normalized Value

Use `sp_get_universal_media()` when you need structured media data without rendering:

```php
$media = sp_get_universal_media( get_field( 'media' ) );
```

For Media Library values it returns:

```php
[
    'source'        => 'library',
    'attachment_id' => 123,
    'url'           => 'https://...',
    'mime_type'     => 'image/jpeg',
    'media_type'    => 'image',
    'alt'           => '',
    'title'         => 'Image title',
    'display'       => 'inline',
    'poster_id'     => 0,
    'playback'      => [ ... ],
]
```

For YouTube/Vimeo values it returns:

```php
[
    'source'     => 'youtube',
    'url'        => 'https://...',
    'embed_url'  => 'https://www.youtube-nocookie.com/embed/...',
    'media_type' => 'embed',
    'display'    => 'inline',
    'poster_id'  => 0,
    'playback'   => [ ... ],
]
```

## Frontend Render Helper

```php
display_universal_media( get_field( 'media' ), [
    'class'       => 'hero__media',
    'loading'     => 'eager',
    'button_text' => __( 'Play video', 'targetized' ),
] );
```

Render args can override playback:

```php
display_universal_media( get_field( 'media' ), [
    'autoplay'  => true,
    'muted'     => true,
    'loop'      => true,
    'controls'  => false,
] );
```

## Display Modes

`inline`:
Renders an image, `<video>`, or embedded iframe in place. Uploaded videos can use the custom play button when `custom_play` is enabled and autoplay is disabled.

`fancybox`:
Renders a clickable trigger. Images open directly; uploaded videos render an inline hidden popup; YouTube/Vimeo open as iframe.

`background`:
Renders a background media wrapper for image, video, or embed.

## Validation

Uploaded library media must be image or video. Uploaded videos require a poster/cover image. Remote URLs must match the selected provider and produce a valid embed URL.


## Optional aspect ratios and positioning

These controls are opt-in. Existing field settings, values, normalized values and
rendering remain unchanged when the new options are absent.

```php
->addField('media', 'sp_universal_media', [
    'allow_aspect_ratio' => 1,
    'aspect_ratios' => "1:1\n4:3\n3:2\n16:9\n3:4\n21:9 : Cinema",
    'default_aspect_ratio' => 'default',
    'allow_position' => 1,
])
```

The ACF field editor exposes Enable aspect ratios, Aspect ratios, Default aspect
ratio, and Enable positioning. The allowed list accepts one positive
`width:height` (or `width/height`) per line, optionally followed by ` : Label`.
Programmatic configuration also accepts an indexed list or an associative
`ratio => label` array. Default is always available. Generic defaults are Default,
1:1, 4:3, 3:2, 16:9 and 3:4. Section-dependent presets such as Half Height belong
in the consuming theme's field configuration as a concrete numeric ratio.

The page editor displays native radio buttons and a live cropped preview. Click
or drag the focal point on the rule-of-thirds grid; arrow keys move by 1%, Shift
by 10%, and Center resets to 50% / 50%. The same controls work with a video cover.
No separate breakpoint selector is added for presentation: existing responsive
media retain one shared presentation object on their root value.

```php
[
    // Existing source, attachment_id, display, poster_id and playback keys...
    'presentation' => [
        'aspect_ratio' => '16:9', // 'default' preserves the caller's geometry.
        'position_x' => 35,      // Clamped to 0–100.
        'position_y' => 70,
    ],
]
```

`sp_get_universal_media()` exposes the normalized presentation only when provided.
`display_universal_media()` applies it to inline images/videos/embeds, Fancybox
previews and backgrounds. The full-size popup source stays unchanged. Explicit
ratios add an opt-in frame; position alone contributes no layout box. Default
centered settings add no wrapper. The module enqueues its scoped frontend CSS
through the same Bootstrapper URL resolver as Background Media.

A configured non-Default field default is applied by ACF formatting without a
page save. Saving normalizes the new object; previously stored safe choices are
retained if the allowed list is later edited or controls are disabled. Reset a
stored ratio to Default before disabling controls when its effect should stop.


## Optional form gate

With the `sp-content-access` module enabled, set `allow_form_gate => 1` to add
Access → Public / Form required and a modal selector. The stored `access` property
is independent of playback and presentation settings; existing field keys and
defaults are unchanged. See `plugins/sp-content-access/README.md`.
