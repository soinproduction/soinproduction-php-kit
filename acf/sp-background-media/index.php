<?php
	declare(strict_types=1);

	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}

	/**
	 * Clamp a numeric background option to a safe range.
	 */
	function sp_background_media_number( mixed $value, float $minimum, float $maximum, float $fallback ): float {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}

		return max( $minimum, min( $maximum, (float) $value ) );
	}

	/**
	 * Return a safe six-digit hex color.
	 */
	function sp_background_media_color( mixed $value, string $fallback ): string {
		$color = sanitize_hex_color( is_string( $value ) ? $value : '' );

		return is_string( $color ) ? $color : $fallback;
	}

	/**
	 * Theme breakpoint helpers define defaults; explicit per-render numeric
	 * boundaries take precedence without changing the saved responsive variants.
	 */
	function sp_background_media_breakpoint_config( array $overrides = [] ): array {
		$breakpoints = apply_filters( 'sp_background_media_breakpoints', [
			'mobile' => 576.0,
			'tablet' => 1024.0,
		] );
		$breakpoints = is_array( $breakpoints ) ? $breakpoints : [];
		$mobile = function_exists( 'sp_theme_breakpoint' )
			? sp_theme_breakpoint( 'mobile' )
			: sp_background_media_number( $breakpoints['mobile'] ?? 576, 1, 9998, 576 );
		$tablet = function_exists( 'sp_theme_breakpoint' )
			? sp_theme_breakpoint( 'tablet' )
			: sp_background_media_number( $breakpoints['tablet'] ?? 1024, $mobile + 0.02, 9999, 1024 );
		if ( [] !== $overrides ) {
			$mobile = sp_background_media_number( $overrides['mobile'] ?? $mobile, 1, 9998, (float) $mobile );
			$tablet = sp_background_media_number(
				$overrides['tablet'] ?? $tablet,
				$mobile + 0.02,
				9999,
				max( (float) $tablet, $mobile + 0.02 )
			);
		}

		return [
			'desktop' => [
				'min' => $tablet,
				'max' => null,
			],
			'tablet' => [
				'min' => $mobile,
				'max' => $tablet - 0.02,
			],
			'mobile' => [
				'min' => null,
				'max' => $mobile - 0.02,
			],
		];
	}

	/** Named boundaries supplied by the host theme, shared by field settings and rendering. */
	function sp_background_media_breakpoint_options(): array {
		return (array) apply_filters( 'sp_background_media_breakpoint_options', [
			'mobile' => 576,
			'tablet' => 1024,
		] );
	}

	function sp_background_media_field_breakpoints( array $field ): array {
		$options = sp_background_media_breakpoint_options();
		$result = [];
		foreach ( [ 'tablet', 'mobile' ] as $boundary ) {
			$name = $field[ 'breakpoint_' . $boundary ] ?? '';
			if ( is_string( $name ) && isset( $options[ $name ] ) && is_numeric( $options[ $name ] ) ) {
				$result[ $boundary ] = (float) $options[ $name ];
			}
		}
		return $result;
	}

	/** Defaults keep the historic storage keys and the host's existing boundaries. */
	function sp_background_media_default_variants( array $field = [] ): array {
		$config = sp_background_media_breakpoint_config( sp_background_media_field_breakpoints( $field ) );
		return [
			[ 'key' => 'tablet', 'label' => 'Tablet', 'below' => $config['desktop']['min'] ],
			[ 'key' => 'mobile', 'label' => 'Mobile', 'below' => $config['tablet']['min'] ],
		];
	}

	/** A stable key identifies saved media independently of its editable tab label. */
	function sp_background_media_variant_definitions( mixed $rows ): array {
		if ( is_string( $rows ) ) {
			$rows = json_decode( $rows, true );
		}
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$result = [];
		$widths = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$key = is_string( $row['key'] ?? null ) ? sanitize_key( $row['key'] ) : '';
			$label = is_string( $row['label'] ?? null ) ? trim( strip_tags( $row['label'] ) ) : '';
			$below = $row['below'] ?? null;
			if ( '' === $key || 'desktop' === $key || 'overlay' === $key || str_starts_with( $key, '__' ) || '' === $label || ! is_numeric( $below ) ) { continue; }
			$below = round( (float) $below, 2 );
			if ( $below < 1 || $below > 9999 || isset( $result[ $key ] ) || isset( $widths[ (string) $below ] ) ) { continue; }
			$result[ $key ] = [ 'key' => $key, 'label' => $label, 'below' => $below ];
			$widths[ (string) $below ] = true;
		}
		usort( $result, static fn( array $a, array $b ): int => $b['below'] <=> $a['below'] );
		return $result;
	}

	function sp_background_media_field_variants( array $field ): array {
		if ( array_key_exists( 'responsive', $field ) && empty( $field['responsive'] ) ) { return []; }
		return array_key_exists( 'responsive_breakpoints', $field )
			? sp_background_media_variant_definitions( $field['responsive_breakpoints'] )
			: sp_background_media_default_variants( $field );
	}

	function sp_background_media_dynamic_config( array $rows, array $overrides = [] ): array {
		foreach ( $rows as &$row ) {
			if ( isset( $overrides[ $row['key'] ] ) && is_numeric( $overrides[ $row['key'] ] ) ) { $row['below'] = $overrides[ $row['key'] ]; }
		}
		unset( $row );
		$rows = sp_background_media_variant_definitions( $rows );
		$config = [ 'desktop' => [ 'min' => $rows[0]['below'] ?? 0, 'max' => null ] ];
		foreach ( $rows as $i => $row ) {
			$config[ $row['key'] ] = [ 'min' => $rows[ $i + 1 ]['below'] ?? null, 'max' => $row['below'] - 0.02 ];
		}
		return $config;
	}

	/**
	 * Scope responsive layers and focal points to one render configuration.
	 * Values come only from the validated numeric breakpoint configuration.
	 */
	function sp_background_media_breakpoint_styles( array $config, string $scope ): string {
		$selector = '.' . sanitize_html_class( $scope );
		$format = static fn( float $value ): string => rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );
		$layer = static fn( string $variant ): string => $selector . '>.sp-background-media__variant--' . $variant;
		$picture = static function ( string $variant ) use ( $selector ): string {
			return $selector . '>.sp-background-media__picture{'
				. '--sp-background-fit:var(--sp-background-' . $variant . '-fit);'
				. '--sp-background-x:var(--sp-background-' . $variant . '-x);'
				. '--sp-background-y:var(--sp-background-' . $variant . '-y)}';
		};

		$css = $selector . '>.sp-background-media__variant{display:none}'
			. $layer( 'desktop' ) . '{display:block}' . $picture( 'desktop' );
		$previous = 'desktop';
		foreach ( $config as $key => $range ) {
			if ( 'desktop' === $key ) { continue; }
			$css .= '@media(max-width:' . $format( (float) $range['max'] ) . 'px){'
				. $layer( 'desktop' ) . '{display:none}'
				. ( 'desktop' !== $previous ? $layer( $previous ) . '{display:none}' : '' )
				. $layer( $key ) . '{display:block}' . $picture( $key ) . '}';
			$previous = $key;
		}
		return $css;
	}

	/**
	 * Sanitize repeatable gradient stops and migrate the former two-stop shape.
	 */
	function sp_background_media_gradient_stops( array $overlay ): array {
		$raw_stops = is_array( $overlay['stops'] ?? null ) ? $overlay['stops'] : [];

		if ( [] === $raw_stops ) {
			$raw_stops = [
				[
					'color'    => $overlay['start_color'] ?? '#000000',
					'opacity'  => $overlay['start_opacity'] ?? 70,
					'position' => $overlay['start_position'] ?? 0,
				],
				[
					'color'    => $overlay['end_color'] ?? '#000000',
					'opacity'  => $overlay['end_opacity'] ?? 0,
					'position' => $overlay['end_position'] ?? 100,
				],
			];
		}

		$stops = [];
		foreach ( array_slice( $raw_stops, 0, 8 ) as $stop ) {
			if ( ! is_array( $stop ) ) {
				continue;
			}

			$stops[] = [
				'color'    => sp_background_media_color( $stop['color'] ?? '', '#000000' ),
				'opacity'  => sp_background_media_number( $stop['opacity'] ?? 100, 0, 100, 100 ),
				'position' => sp_background_media_number( $stop['position'] ?? 50, 0, 100, 50 ),
			];
		}

		while ( count( $stops ) < 2 ) {
			$stops[] = 0 === count( $stops )
				? [ 'color' => '#000000', 'opacity' => 70.0, 'position' => 0.0 ]
				: [ 'color' => '#000000', 'opacity' => 0.0, 'position' => 100.0 ];
		}

		usort( $stops, static fn( array $left, array $right ): int => $left['position'] <=> $right['position'] );

		return array_values( $stops );
	}

	/**
	 * Resolve the active image/video IDs and transparently migrate the former
	 * single attachment_id shape.
	 */
	function sp_background_media_variant_source_ids( mixed $value ): array {
		$value         = is_array( $value ) ? $value : [];
		$attachment_id = absint( $value['attachment_id'] ?? 0 );
		$legacy_mime   = $attachment_id ? (string) get_post_mime_type( $attachment_id ) : '';
		$explicit_type = sanitize_key( (string) ( $value['media_type'] ?? '' ) );
		$media_type    = in_array( $explicit_type, [ 'image', 'video' ], true )
			? $explicit_type
			: ( str_starts_with( $legacy_mime, 'video/' ) ? 'video' : 'image' );
		$image_id = absint( $value['image_id'] ?? 0 );
		$mp4_id   = absint( $value['mp4_id'] ?? 0 );
		$webm_id  = absint( $value['webm_id'] ?? 0 );

		if ( ! $image_id && str_starts_with( $legacy_mime, 'image/' ) ) {
			$image_id = $attachment_id;
		}
		if ( ! $mp4_id && 'video/mp4' === $legacy_mime ) {
			$mp4_id = $attachment_id;
		}
		if ( ! $webm_id && 'video/webm' === $legacy_mime ) {
			$webm_id = $attachment_id;
		}

		return [
			'media_type'   => $media_type,
			'image_id'     => $image_id,
			'mp4_id'       => $mp4_id,
			'webm_id'      => $webm_id,
			'poster_id'    => absint( $value['poster_id'] ?? 0 ),
			'attachment_id' => 'video' === $media_type ? ( $mp4_id ?: $webm_id ) : $image_id,
		];
	}

	/**
	 * Normalize one responsive background variant, inheriting missing media.
	 */
	function sp_background_media_normalize_variant( mixed $value, array $fallback = [] ): array {
		$value     = is_array( $value ) ? $value : [];
		$sources   = sp_background_media_variant_source_ids( $value );
		$inherited = false;

		if ( ! $sources['attachment_id'] && [] !== $fallback ) {
			$sources   = sp_background_media_variant_source_ids( $fallback );
			$inherited = ! empty( $sources['attachment_id'] );
		}

		if ( ! $sources['attachment_id'] ) {
			return [];
		}

		$type = $sources['media_type'];
		if ( 'image' === $type && 'image/' !== substr( (string) get_post_mime_type( $sources['image_id'] ), 0, 6 ) ) {
			return [];
		}
		if ( 'video' === $type && ! $sources['mp4_id'] && ! $sources['webm_id'] ) {
			return [];
		}

		$fit = sanitize_key( (string) ( $value['fit'] ?? ( $fallback['fit'] ?? 'cover' ) ) );
		$fit = in_array( $fit, [ 'cover', 'contain' ], true ) ? $fit : 'cover';

		$position_x = sp_background_media_number(
			$value['position_x'] ?? ( $fallback['position_x'] ?? 50 ),
			0,
			100,
			50
		);
		$position_y = sp_background_media_number(
			$value['position_y'] ?? ( $fallback['position_y'] ?? 50 ),
			0,
			100,
			50
		);

		$poster_id = absint( $sources['poster_id'] );
		$poster_url = $poster_id && str_starts_with( (string) get_post_mime_type( $poster_id ), 'image/' )
			? wp_get_attachment_image_url( $poster_id, 'full' )
			: '';
		$video_sources = [];
		foreach ( [ 'webm_id' => 'video/webm', 'mp4_id' => 'video/mp4' ] as $id_key => $expected_mime ) {
			$source_id = absint( $sources[ $id_key ] );
			if ( ! $source_id || $expected_mime !== (string) get_post_mime_type( $source_id ) ) {
				continue;
			}
			$source_url = wp_get_attachment_url( $source_id );
			if ( $source_url ) {
				$video_sources[] = [
					'attachment_id' => $source_id,
					'url'           => $source_url,
					'mime_type'     => $expected_mime,
				];
			}
		}
		if ( 'video' === $type && [] === $video_sources ) {
			return [];
		}

		$attachment_id = absint( $sources['attachment_id'] );
		$url = 'image' === $type
			? wp_get_attachment_url( $sources['image_id'] )
			: ( $video_sources[0]['url'] ?? '' );
		$mime = 'image' === $type
			? (string) get_post_mime_type( $sources['image_id'] )
			: ( $video_sources[0]['mime_type'] ?? '' );

		return [
			'attachment_id' => $attachment_id,
			'image_id'      => absint( $sources['image_id'] ),
			'mp4_id'        => absint( $sources['mp4_id'] ),
			'webm_id'       => absint( $sources['webm_id'] ),
			'poster_id'     => $poster_id,
			'poster_url'    => is_string( $poster_url ) ? $poster_url : '',
			'url'           => $url,
			'mime_type'     => $mime,
			'video_sources' => $video_sources,
			'media_type'    => $type,
			'fit'           => $fit,
			'position_x'    => $position_x,
			'position_y'    => $position_y,
			'inherited'     => $inherited,
		];
	}

	/**
	 * Normalize the custom ACF background value for templates and APIs.
	 */
	function sp_get_background_media( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$overlay_value = is_array( $value['overlay'] ?? null ) ? $value['overlay'] : [];
		$overlay_type  = sanitize_key( (string) ( $overlay_value['type'] ?? 'solid' ) );
		$overlay_type  = in_array( $overlay_type, [ 'solid', 'gradient' ], true ) ? $overlay_type : 'solid';
		$gradient_stops = sp_background_media_gradient_stops( $overlay_value );
		$overlay = [
			'enabled' => ! empty( $overlay_value['enabled'] ),
			'type'    => $overlay_type,
			'color'   => sp_background_media_color( $overlay_value['color'] ?? '', '#000000' ),
			'opacity' => sp_background_media_number( $overlay_value['opacity'] ?? 40, 0, 100, 40 ),
			'angle'   => sp_background_media_number( $overlay_value['angle'] ?? 180, 0, 360, 180 ),
			'stops'   => $gradient_stops,
		];

		$desktop = sp_background_media_normalize_variant( $value['desktop'] ?? [] );
		if ( [] === $desktop && empty( $overlay['enabled'] ) ) { return []; }
		$keys = array_key_exists( '__variants', $value )
			? array_column( sp_background_media_variant_definitions( $value['__variants'] ), 'key' )
			: [ 'tablet', 'mobile' ];
		$result = [ 'desktop' => $desktop ];
		$previous = $desktop;
		foreach ( $keys as $key ) {
			$variant = [] !== $desktop ? sp_background_media_normalize_variant( $value[ $key ] ?? [], $previous ) : [];
			$result[ $key ] = $variant ?: $previous;
			$previous = $result[ $key ];
		}
		$result['overlay'] = $overlay;
		return $result;
	}

	/**
	 * Convert a hex color and percent opacity to rgba().
	 */
	function sp_background_media_rgba( string $color, float $opacity ): string {
		$hex = ltrim( $color, '#' );
		$red = hexdec( substr( $hex, 0, 2 ) );
		$green = hexdec( substr( $hex, 2, 2 ) );
		$blue = hexdec( substr( $hex, 4, 2 ) );

		return sprintf( 'rgba(%d, %d, %d, %.3F)', $red, $green, $blue, $opacity / 100 );
	}

	/**
	 * Build the sanitized CSS background for an overlay.
	 */
	function sp_background_media_overlay_css( array $overlay ): string {
		if ( empty( $overlay['enabled'] ) ) {
			return '';
		}

		if ( 'gradient' === ( $overlay['type'] ?? 'solid' ) ) {
			$stops = sp_background_media_gradient_stops( $overlay );
			$css_stops = array_map(
				static function ( array $stop ): string {
					$position = rtrim( rtrim( number_format( (float) $stop['position'], 2, '.', '' ), '0' ), '.' );

					return sp_background_media_rgba( (string) $stop['color'], (float) $stop['opacity'] ) . ' ' . $position . '%';
				},
				$stops
			);

			return sprintf(
				'linear-gradient(%sdeg, %s)',
				rtrim( rtrim( number_format( (float) $overlay['angle'], 2, '.', '' ), '0' ), '.' ),
				implode( ', ', $css_stops )
			);
		}

		return sp_background_media_rgba( (string) $overlay['color'], (float) $overlay['opacity'] );
	}

	/**
	 * Return a representative overlay HEX color for text-theme decisions.
	 *
	 * Solid overlays return their configured color. Gradient overlays return the
	 * interpolated color at the requested 0–100% position (50% by default).
	 * Opacity and underlying media are intentionally not included.
	 */
	function sp_background_media_overlay_color( mixed $value, float $position = 50 ): string {
		$value   = is_array( $value ) ? $value : [];
		$overlay = is_array( $value['overlay'] ?? null ) ? $value['overlay'] : $value;

		if ( empty( $overlay['enabled'] ) ) {
			return '';
		}

		$type = sanitize_key( (string) ( $overlay['type'] ?? 'solid' ) );
		if ( 'gradient' !== $type ) {
			return sp_background_media_color( $overlay['color'] ?? '', '#000000' );
		}

		$position = sp_background_media_number( $position, 0, 100, 50 );
		$stops    = sp_background_media_gradient_stops( $overlay );
		$left     = $stops[0];
		$right    = $stops[ count( $stops ) - 1 ];

		foreach ( $stops as $index => $stop ) {
			if ( (float) $stop['position'] >= $position ) {
				$right = $stop;
				$left  = 0 === $index ? $stop : $stops[ $index - 1 ];
				break;
			}
		}

		$left_position  = (float) $left['position'];
		$right_position = (float) $right['position'];
		$ratio = $right_position > $left_position
			? ( $position - $left_position ) / ( $right_position - $left_position )
			: 0;
		$left_hex  = ltrim( (string) $left['color'], '#' );
		$right_hex = ltrim( (string) $right['color'], '#' );
		$channels  = [];

		for ( $offset = 0; $offset <= 4; $offset += 2 ) {
			$left_channel  = hexdec( substr( $left_hex, $offset, 2 ) );
			$right_channel = hexdec( substr( $right_hex, $offset, 2 ) );
			$channels[] = (int) round( $left_channel + ( ( $right_channel - $left_channel ) * $ratio ) );
		}

		return sprintf( '#%02X%02X%02X', $channels[0], $channels[1], $channels[2] );
	}

	/**
	 * Render the responsive background as a decorative absolute layer.
	 *
	 * Place it as the first child of a positioned container. Content above it
	 * should have a positive stacking context when the default z-index is used.
	 */
	function display_background_media( mixed $value, array $args = [] ): void {
		$background = sp_get_background_media( $value );

		if ( [] === $background ) {
			return;
		}

		$args = wp_parse_args( $args, [
			'class'                  => '',
			'loading'                => 'lazy',
			'z_index'                => 0,
			'respect_reduced_motion' => true,
			'breakpoints'            => [],
		] );
		$classes = \SoinProduction\Kit\Html::classNames( $args['class'] );
		$class   = trim( 'sp-background-media ' . $classes );
		$loading = 'eager' === $args['loading'] ? 'eager' : 'lazy';
		$breakpoint_overrides = array_merge(
			is_array( $value['__breakpoints'] ?? null ) ? $value['__breakpoints'] : [],
			is_array( $args['breakpoints'] ) ? $args['breakpoints'] : []
		);
		$dynamic_variants = is_array( $value ) && array_key_exists( '__variants', $value );
		$breakpoint_config = $dynamic_variants
			? sp_background_media_dynamic_config( sp_background_media_variant_definitions( $value['__variants'] ), $breakpoint_overrides )
			: sp_background_media_breakpoint_config( $breakpoint_overrides );
		$style = '--sp-background-z-index:' . (int) $args['z_index'] . ';';
		$image_breakpoints = array_keys( $breakpoint_config );
		$all_images = [] !== $background['desktop'];
		$format_number = static fn( float $number ): string => rtrim( rtrim( number_format( $number, 2, '.', '' ), '0' ), '.' );

		foreach ( $image_breakpoints as $breakpoint ) {
			$variant = $background[ $breakpoint ];
			$all_images = $all_images && 'image' === ( $variant['media_type'] ?? '' );

			if ( $all_images || 'image' === ( $variant['media_type'] ?? '' ) ) {
				$style .= '--sp-background-' . $breakpoint . '-fit:' . $variant['fit'] . ';'
					. '--sp-background-' . $breakpoint . '-x:' . $format_number( (float) $variant['position_x'] ) . '%;'
					. '--sp-background-' . $breakpoint . '-y:' . $format_number( (float) $variant['position_y'] ) . '%;';
			}
		}

		if ( $dynamic_variants || [] !== $breakpoint_overrides ) {
			$scope = 'sp-background-media--bp-' . substr( md5( serialize( $breakpoint_config ) ), 0, 12 );
			$class .= ' ' . $scope;
			echo '<style>' . sp_background_media_breakpoint_styles( $breakpoint_config, $scope ) . '</style>';
		}

		$class .= $args['respect_reduced_motion'] ? ' sp-background-media--respect-reduced-motion' : '';
		echo '<div class="' . esc_attr( $class ) . '" data-sp-background-media'
			. ' style="' . esc_attr( $style ) . '" aria-hidden="true">';

		if ( $all_images ) {
			echo '<picture class="sp-background-media__picture">';

			foreach ( array_reverse( array_slice( $image_breakpoints, 1 ) ) as $breakpoint ) {
				$variant = $background[ $breakpoint ];
				$srcset = wp_get_attachment_image_srcset( $variant['attachment_id'], 'full' );
				$srcset = $srcset ?: wp_get_attachment_image_url( $variant['attachment_id'], 'full' );
				$sizes = wp_get_attachment_image_sizes( $variant['attachment_id'], 'full' );

				if ( ! $srcset ) {
					continue;
				}

				echo '<source media="(max-width: ' . esc_attr( $format_number( (float) $breakpoint_config[ $breakpoint ]['max'] ) ) . 'px)"'
					. ' srcset="' . esc_attr( $srcset ) . '"'
					. ( $sizes ? ' sizes="' . esc_attr( $sizes ) . '"' : '' ) . '>';
			}

			echo wp_get_attachment_image( $background['desktop']['attachment_id'], 'full', false, [
				'alt'         => '',
				'aria-hidden' => 'true',
				'class'       => 'sp-background-media__asset sp-background-media__image',
				'loading'     => $loading,
			] );
			echo '</picture>';
		} else {
			foreach ( $image_breakpoints as $breakpoint ) {
				$variant = $background[ $breakpoint ];

				if ( [] === $variant ) {
					continue;
				}

				$variant_style = sprintf(
					'--sp-background-fit:%s;--sp-background-x:%s%%;--sp-background-y:%s%%;',
					$variant['fit'],
					rtrim( rtrim( number_format( (float) $variant['position_x'], 2, '.', '' ), '0' ), '.' ),
					rtrim( rtrim( number_format( (float) $variant['position_y'], 2, '.', '' ), '0' ), '.' )
				);

				echo '<div class="sp-background-media__variant sp-background-media__variant--' . esc_attr( $breakpoint ) . '"'
					. ' data-sp-background-variant="' . esc_attr( $breakpoint ) . '" style="' . esc_attr( $variant_style ) . '">';

				if ( 'image' === $variant['media_type'] ) {
					$image_url = wp_get_attachment_image_url( $variant['attachment_id'], 'full' );
					$srcset    = wp_get_attachment_image_srcset( $variant['attachment_id'], 'full' );
					$sizes     = wp_get_attachment_image_sizes( $variant['attachment_id'], 'full' );

					if ( $image_url ) {
						echo '<img class="sp-background-media__asset sp-background-media__image"'
							. ' src="' . esc_url( $image_url ) . '"'
							. ( $srcset ? ' srcset="' . esc_attr( $srcset ) . '"' : '' )
							. ( $sizes ? ' sizes="' . esc_attr( $sizes ) . '"' : '' )
							. ' alt="" aria-hidden="true" loading="' . esc_attr( $loading ) . '">';
					}
				} else {
					echo '<video class="sp-background-media__asset sp-background-media__video" data-sp-background-video'
						. ( $variant['poster_url'] ? ' poster="' . esc_url( $variant['poster_url'] ) . '"' : '' )
						. ' autoplay muted loop playsinline preload="metadata">';
					foreach ( $variant['video_sources'] as $source ) {
						echo '<source src="' . esc_url( $source['url'] ) . '" type="' . esc_attr( $source['mime_type'] ) . '">';
					}
					echo '</video>';

					if ( $variant['poster_id'] ) {
						echo wp_get_attachment_image( $variant['poster_id'], 'full', false, [
							'alt'         => '',
							'aria-hidden' => 'true',
							'class'       => 'sp-background-media__asset sp-background-media__reduced-motion-poster',
							'loading'     => $loading,
						] );
					}
				}

				echo '</div>';
			}
		}

		$overlay_css = sp_background_media_overlay_css( $background['overlay'] );
		if ( '' !== $overlay_css ) {
			echo '<span class="sp-background-media__overlay" style="background:' . esc_attr( $overlay_css ) . '"></span>';
		}

		echo '</div>';
	}

	/**
	 * Load the standalone frontend styles and keep media queries in sync
	 * with the theme breakpoint configuration.
	 */
	function sp_background_media_enqueue_frontend_assets(): void {
		$base_path = __DIR__ . '/assets/';
		$base_uri  = class_exists( \SoinProduction\Kit\Bootstrapper::class )
			? \SoinProduction\Kit\Bootstrapper::pathToUrl( $base_path )
			: '';

		if ( '' === $base_uri ) {
			return;
		}

		$css_path  = $base_path . 'background-media.css';

		wp_enqueue_style(
			'sp-background-media',
			$base_uri . 'background-media.css',
			[],
			is_readable( $css_path ) ? (string) filemtime( $css_path ) : null
		);

		$breakpoint_config = sp_background_media_breakpoint_config();
		$mobile = (float) $breakpoint_config['tablet']['min'];
		$tablet = (float) $breakpoint_config['desktop']['min'];
		wp_add_inline_style(
			'sp-background-media',
			'@media (max-width:' . number_format( $tablet - 0.02, 2, '.', '' ) . 'px){'
			. '.sp-background-media__variant--desktop{display:none}.sp-background-media__variant--tablet{display:block}'
			. '.sp-background-media__picture{--sp-background-fit:var(--sp-background-tablet-fit);--sp-background-x:var(--sp-background-tablet-x);--sp-background-y:var(--sp-background-tablet-y)}'
			. '}@media (max-width:' . number_format( $mobile - 0.02, 2, '.', '' ) . 'px){'
			. '.sp-background-media__variant--tablet{display:none}.sp-background-media__variant--mobile{display:block}'
			. '.sp-background-media__picture{--sp-background-fit:var(--sp-background-mobile-fit);--sp-background-x:var(--sp-background-mobile-x);--sp-background-y:var(--sp-background-mobile-y)}'
			. '}'
		);

	}
	add_action( 'wp_enqueue_scripts', 'sp_background_media_enqueue_frontend_assets', 20 );

	/**
	 * Register the ACF field through the current acf_field API.
	 */
	function sp_register_background_media_field_type(): void {
		static $registered = false;

		if ( $registered || ! class_exists( 'acf_field' ) || ! function_exists( 'acf_register_field_type' ) ) {
			return;
		}

		require_once __DIR__ . '/includes/class-sp-acf-field-background-media.php';
		acf_register_field_type( 'SP_ACF_Field_Background_Media' );
		$registered = true;
	}

	add_action( 'acf/include_field_types', 'sp_register_background_media_field_type', 20 );

	if ( class_exists( 'acf_field' ) ) {
		sp_register_background_media_field_type();
	}
