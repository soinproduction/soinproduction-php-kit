<?php
declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

require dirname( __DIR__ ) . '/src/Html.php';

$GLOBALS['background_attachments'] = [
	11 => [ 'mime' => 'image/jpeg', 'url' => 'https://example.test/original.jpg', 'full' => 'https://example.test/full.jpg' ],
	12 => [ 'mime' => 'image/jpeg', 'url' => 'https://example.test/tablet.jpg' ],
	13 => [ 'mime' => 'image/jpeg', 'url' => 'https://example.test/mobile.jpg' ],
	21 => [ 'mime' => 'video/mp4', 'url' => 'https://example.test/background.mp4' ],
	22 => [ 'mime' => 'video/webm', 'url' => 'https://example.test/background.webm' ],
	23 => [ 'mime' => 'image/png', 'url' => 'https://example.test/poster-original.png', 'full' => 'https://example.test/poster-full.png' ],
	24 => [ 'mime' => 'application/pdf', 'url' => 'https://example.test/not-video.pdf' ],
];

function add_action( ...$args ): void {}
function apply_filters( string $hook, $value ) { return $value; }
function absint( $value ): int { return abs( (int) $value ); }
function sanitize_key( string $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) ?? ''; }
function sanitize_hex_color( string $value ) { return preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? strtoupper( $value ) : null; }
function sanitize_html_class( string $value ): string { return preg_replace( '/[^a-z0-9_-]/i', '', $value ) ?? ''; }
function esc_attr( string $value ): string { return htmlspecialchars( $value, ENT_QUOTES ); }
function esc_url( string $value ): string { return $value; }
function wp_parse_args( $args, array $defaults = [] ): array { return array_merge( $defaults, is_array( $args ) ? $args : [] ); }
function get_post_mime_type( int $attachment_id ): string { return $GLOBALS['background_attachments'][ $attachment_id ]['mime'] ?? ''; }
function wp_get_attachment_url( int $attachment_id ) { return $GLOBALS['background_attachments'][ $attachment_id ]['url'] ?? false; }
function wp_get_attachment_image_url( int $attachment_id, string $size = 'thumbnail' ) {
	$attachment = $GLOBALS['background_attachments'][ $attachment_id ] ?? [];
	return $attachment[ $size ] ?? $attachment['url'] ?? false;
}
function wp_get_attachment_image_srcset(): bool { return false; }
function wp_get_attachment_image_sizes(): bool { return false; }
function wp_get_attachment_image( int $attachment_id, string $size, bool $icon, array $attributes ): string {
	return '<img src="' . esc_url( (string) wp_get_attachment_image_url( $attachment_id, $size ) ) . '" class="' . esc_attr( (string) ( $attributes['class'] ?? '' ) ) . '">';
}

require dirname( __DIR__ ) . '/acf/sp-background-media/index.php';

$video = sp_background_media_normalize_variant( [
	'media_type' => 'video',
	'mp4_id'     => 21,
	'webm_id'    => 22,
	'poster_id'  => 23,
	'position_x' => 40,
] );
$legacy_video = sp_background_media_normalize_variant( [
	'attachment_id' => 21,
	'poster_id'     => 23,
] );
$image = sp_background_media_normalize_variant( [
	'attachment_id' => 11,
] );
$inherited = sp_background_media_normalize_variant( [
	'position_x' => 25,
], $video );
$invalid = sp_background_media_normalize_variant( [
	'media_type' => 'video',
	'mp4_id'     => 24,
] );

ob_start();
display_background_media( [
	'desktop' => [
		'media_type' => 'video',
		'mp4_id'     => 21,
		'webm_id'    => 22,
		'poster_id'  => 23,
	],
] );
$html = (string) ob_get_clean();

$webm_position = strpos( $html, 'background.webm' );
$mp4_position  = strpos( $html, 'background.mp4' );
$checks = [
	'video variant keeps both source IDs'       => $video['mp4_id'] === 21 && $video['webm_id'] === 22,
	'WEBM is preferred before MP4 fallback'     => $video['video_sources'][0]['mime_type'] === 'video/webm' && $video['video_sources'][1]['mime_type'] === 'video/mp4',
	'poster uses its full-size URL'              => $video['poster_url'] === 'https://example.test/poster-full.png',
	'legacy single MP4 migrates automatically'  => $legacy_video['media_type'] === 'video' && $legacy_video['mp4_id'] === 21,
	'legacy image migrates automatically'       => $image['media_type'] === 'image' && $image['image_id'] === 11,
	'inherited video keeps both formats'         => $inherited['inherited'] === true && $inherited['mp4_id'] === 21 && $inherited['webm_id'] === 22,
	'inherited variant keeps local focal point' => (float) $inherited['position_x'] === 25.0,
	'invalid video source is rejected'           => $invalid === [],
	'frontend renders full poster'               => str_contains( $html, 'poster="https://example.test/poster-full.png"' ),
	'frontend renders WEBM before MP4'           => false !== $webm_position && false !== $mp4_position && $webm_position < $mp4_position,
	'frontend uses native autoplay'              => str_contains( $html, 'autoplay muted loop playsinline preload="metadata"' ),
	'frontend uses real source URLs'              => str_contains( $html, '<source src="https://example.test/background.webm"' ) && ! str_contains( $html, 'data-src=' ),
	'reduced motion poster is rendered for CSS'  => str_contains( $html, 'sp-background-media__reduced-motion-poster' ),
];

$default_breakpoints = sp_background_media_breakpoint_config();
$custom_breakpoints = sp_background_media_breakpoint_config( [ 'mobile' => 480, 'tablet' => 800 ] );
$partial_breakpoints = sp_background_media_breakpoint_config( [ 'tablet' => 800 ] );
$invalid_breakpoints = sp_background_media_breakpoint_config( [ 'mobile' => 'invalid', 'tablet' => [] ] );
$ordered_breakpoints = sp_background_media_breakpoint_config( [ 'mobile' => 900, 'tablet' => 700 ] );
$image_value = [
	'desktop' => [ 'image_id' => 11 ],
	'tablet'  => [ 'image_id' => 12, 'position_x' => 35 ],
	'mobile'  => [ 'image_id' => 13, 'position_x' => 70 ],
];
$render = static function ( array $value, array $args = [] ): string {
	ob_start();
	display_background_media( $value, $args );
	return (string) ob_get_clean();
};
$default_html = $render( $image_value );
$custom_html = $render( $image_value, [ 'breakpoints' => [ 'mobile' => 480, 'tablet' => 800 ] ] );
$other_html = $render( $image_value, [ 'breakpoints' => [ 'tablet' => 900 ] ] );
$after_html = $render( $image_value );
$invalid_html = $render( $image_value, [ 'breakpoints' => 'invalid' ] );
$mixed_html = $render( [ 'desktop' => [ 'media_type' => 'video', 'mp4_id' => 21 ], 'tablet' => [ 'image_id' => 12 ] ], [ 'breakpoints' => [ 'tablet' => 800 ] ] );
preg_match( '/sp-background-media--bp-[a-f0-9]{12}/', $custom_html, $custom_scope );
preg_match( '/sp-background-media--bp-[a-f0-9]{12}/', $other_html, $other_scope );
$scope = $custom_scope[0] ?? '';
$checks += [
	'portable defaults remain unchanged' => $default_breakpoints['desktop']['min'] === 1024.0 && $default_breakpoints['mobile']['max'] === 575.98,
	'explicit per-render limits resolve' => $custom_breakpoints['desktop']['min'] === 800.0 && $custom_breakpoints['tablet']['min'] === 480.0,
	'partial overrides preserve other boundary' => $partial_breakpoints['tablet']['min'] === 576.0,
	'invalid override values use defaults' => $invalid_breakpoints === $default_breakpoints,
	'crossed limits remain ordered' => $ordered_breakpoints['desktop']['min'] > $ordered_breakpoints['tablet']['min'],
	'default image source queries stay unchanged' => str_contains( $default_html, 'media="(max-width: 1023.98px)"' ) && str_contains( $default_html, 'media="(max-width: 575.98px)"' ),
	'custom picture uses both local limits' => str_contains( $custom_html, 'media="(max-width: 799.98px)"' ) && str_contains( $custom_html, 'media="(max-width: 479.98px)"' ),
	'custom render preserves selected attachments' => str_contains( $custom_html, 'tablet.jpg' ) && str_contains( $custom_html, 'mobile.jpg' ) && str_contains( $custom_html, 'full.jpg' ),
	'local focal point queries use local limits' => str_contains( $custom_html, '@media(max-width:799.98px)' ) && str_contains( $custom_html, '@media(max-width:479.98px)' ) && str_contains( $custom_html, '--sp-background-x:var(--sp-background-tablet-x)' ),
	'custom rules reset larger-screen layer selection' => $scope !== '' && str_contains( $custom_html, '.' . $scope . '>.sp-background-media__variant{display:none}' ) && str_contains( $custom_html, '.' . $scope . '>.sp-background-media__variant--desktop{display:block}' ),
	'different configurations have separate scopes' => $scope !== '' && $scope !== ( $other_scope[0] ?? '' ),
	'custom override does not leak to later renders' => $default_html === $after_html,
	'default render needs no scoped stylesheet' => ! str_contains( $default_html, '<style>' ),
	'invalid breakpoint argument preserves default output' => $default_html === $invalid_html,
	'mixed video/image render gets local layer rules' => str_contains( $mixed_html, '@media(max-width:799.98px)' ) && str_contains( $mixed_html, 'data-sp-background-variant="desktop"' ) && str_contains( $mixed_html, 'data-sp-background-variant="tablet"' ),
];

// An application-provided resolver still owns defaults; explicit local values win.
if ( ! function_exists( 'sp_theme_breakpoint' ) ) {
	function sp_theme_breakpoint( string $name ): float {
		return [ 'mobile' => 500.0, 'tablet' => 1100.0 ][ $name ];
	}
}
$theme_breakpoints = sp_background_media_breakpoint_config();
$theme_override = sp_background_media_breakpoint_config( [ 'tablet' => 800 ] );
$checks += [
	'application-defined defaults are preserved' => $theme_breakpoints['tablet']['min'] === 500.0 && $theme_breakpoints['desktop']['min'] === 1100.0,
	'explicit override wins over application default' => $theme_override['desktop']['min'] === 800.0 && $theme_override['tablet']['min'] === 500.0,
];

$failed = array_keys( array_filter( $checks, static fn( bool $passed ): bool => ! $passed ) );
if ( $failed ) {
	fwrite( STDERR, "Background Media checks failed:\n- " . implode( "\n- ", $failed ) . "\n" );
	exit( 1 );
}

echo 'Background Media: ' . count( $checks ) . " checks passed.\n";
