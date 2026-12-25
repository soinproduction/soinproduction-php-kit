<?php

	add_filter( 'fake_archive_supported_post_types', function () {
		return defined( 'ARCHIVE_POSTS' ) && is_array( ARCHIVE_POSTS ) ? ARCHIVE_POSTS : [];
	} );

	add_action( 'admin_menu', function () {
		add_options_page(
			'Post Type Archives',
			'<span style="display: flex;align-items: center;gap: 5px;">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 32 32">
                  <path fill="currentColor" d="M13 5.2 7.4 3.6a1 1 0 0 0-1.2.8L0 26.6q-.1.8.7 1.2l5.8 1.6q.8 0 1.2-.8l6-22.2a1 1 0 0 0-.7-1.2M7.9 24.9A3 3 0 1 1 2 23.4a3 3 0 0 1 5.8 1.5m1.1-4.2L3.1 19 6.2 7.5 12 9.1zM19 23a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3M11 9.8l-4-1-.2.9 3.9 1zm-.9 2.9.3-1-3.9-1-.2 1zm-4.7 10a1.5 1.5 0 1 0-.8 3 1.5 1.5 0 0 0 .8-3M29.9 9h-4v1h4zm0 4h-4v1h4zm0-2h-4v1h4zm-2 12a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3m3-19h-6a1 1 0 0 0-1 1v23q.1 1 1 1h6q1 0 1-1V5q0-1-1-1m-3 23.5a3 3 0 1 1 0-6 3 3 0 0 1 0 6m3-7.5h-6V8h6zM21 9h-4v1h4zm0 4h-4v1h4zm1-9h-6a1 1 0 0 0-1 1v23q.1 1 1 1h6q1 0 1-1V5q0-1-1-1m-3 23.4a3 3 0 1 1 0-6 3 3 0 0 1 0 6m3-7.4h-6V8h6zm-1-9h-4v1h4zM5.7 13.6l3.8 1 .3-1-3.9-1z"/>
                </svg> CPT Archives
            </span>',
			'manage_options',
			'fake_archives',
			'render_fake_archives_settings_page'
		);
	} );

	add_action( 'admin_enqueue_scripts', function ( string $hook ): void {
		if ( $hook !== 'settings_page_fake_archives' ) {
			return;
		}

		$style      = __DIR__ . '/assets/admin.css';
		$script     = __DIR__ . '/assets/admin.js';
		$module_url = \SoinProduction\Kit\Bootstrapper::pathToUrl( __DIR__ );
		if ( $module_url === '' ) {
			return;
		}

		wp_enqueue_style(
			'sp-archive-pages-admin',
			trailingslashit( $module_url ) . 'assets/admin.css',
			wp_style_is( 'sp-admin-ui', 'registered' ) ? [ 'sp-admin-ui' ] : [],
			is_file( $style ) ? (string) filemtime( $style ) : null
		);
		wp_enqueue_script(
			'sp-archive-pages-admin',
			trailingslashit( $module_url ) . 'assets/admin.js',
			[],
			(string) filemtime( $script ),
			true
		);
	} );

	function fa_current_lang(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language( 'slug' );
			if ( is_string( $lang ) && $lang !== '' ) {
				return sanitize_key( $lang );
			}
		}

		$lang = apply_filters( 'wpml_current_language', null );
		if ( is_string( $lang ) && $lang !== '' ) {
			return sanitize_key( $lang );
		}

		return 'default';
	}

	function fa_default_lang(): string {
		if ( function_exists( 'pll_default_language' ) ) {
			$lang = pll_default_language( 'slug' );
			if ( is_string( $lang ) && $lang !== '' ) {
				return sanitize_key( $lang );
			}
		}

		$lang = apply_filters( 'wpml_default_language', null );
		if ( is_string( $lang ) && $lang !== '' ) {
			return sanitize_key( $lang );
		}

		return 'default';
	}

	function fa_get_archive_map_for_language( string $lang ): array {
		$lang = sanitize_key( $lang );
		$lang = $lang !== '' ? $lang : 'default';

		$map     = get_option( 'custom_fake_archives_' . $lang, [] );
		$default = get_option( 'custom_fake_archives_default', [] );
		$legacy  = get_option( 'custom_fake_archives', [] );

		$map     = is_array( $map ) ? $map : [];
		$default = is_array( $default ) ? $default : [];
		$legacy  = is_array( $legacy ) ? $legacy : [];

		if ( $lang !== 'default' ) {
			$map += $default;
		}
		$map += $legacy;

		$out = [];
		foreach ( $map as $post_type => $page_id ) {
			$post_type = sanitize_key( (string) $post_type );
			$page_id   = (int) $page_id;
			if ( $post_type !== '' && $page_id > 0 ) {
				$out[ $post_type ] = $page_id;
			}
		}

		return $out;
	}

	function fa_get_fake_archive_page_for_language( string $post_type, string $lang ): ?WP_Post {
		$post_type = sanitize_key( $post_type );
		if ( $post_type === '' ) {
			return null;
		}

		$map     = fa_get_archive_map_for_language( $lang );
		$page_id = (int) ( $map[ $post_type ] ?? 0 );
		$post    = $page_id > 0 ? get_post( $page_id ) : null;

		return ( $post instanceof WP_Post && $post->post_status !== 'trash' ) ? $post : null;
	}

	function fa_get_post_type_rewrite_base( string $post_type ): string {
		$post_type = sanitize_key( $post_type );
		if ( $post_type === '' ) {
			return '';
		}

		$archive_page = fa_get_fake_archive_page_for_language( $post_type, fa_default_lang() );
		if ( ! ( $archive_page instanceof WP_Post ) ) {
			$archive_page = fa_get_fake_archive_page_for_language( $post_type, fa_current_lang() );
		}

		if ( $archive_page instanceof WP_Post ) {
			$base = trim( (string) get_page_uri( $archive_page->ID ), '/' );
			if ( $base !== '' ) {
				return $base;
			}
		}

		return $post_type;
	}

	function get_supported_fake_archive_post_types(): array {
		$list = apply_filters( 'fake_archive_supported_post_types', [] );

		return array_values( array_filter( is_array( $list ) ? $list : [] ) );
	}

	function fa_get_archive_post_type_for_taxonomy_objects( array $object_types ): string {
		$supported = array_map( 'sanitize_key', get_supported_fake_archive_post_types() );
		$matches   = [];

		foreach ( $object_types as $object_type ) {
			$post_type = sanitize_key( (string) $object_type );
			if ( $post_type === '' || ! in_array( $post_type, $supported, true ) ) {
				continue;
			}

			$archive_page = fa_get_fake_archive_page_for_language( $post_type, fa_default_lang() );
			if ( ! ( $archive_page instanceof WP_Post ) ) {
				$archive_page = fa_get_fake_archive_page_for_language( $post_type, fa_current_lang() );
			}
			if ( $archive_page instanceof WP_Post ) {
				$matches[] = $post_type;
			}
		}

		$matches = array_values( array_unique( $matches ) );

		// A shared taxonomy cannot have two different canonical archive bases.
		return count( $matches ) === 1 ? $matches[0] : '';
	}

	add_filter( 'register_taxonomy_args', function ( array $args, string $taxonomy, array $object_types ): array {
		if (
			empty( $args['public'] )
			|| ( array_key_exists( 'publicly_queryable', $args ) && $args['publicly_queryable'] === false )
			|| ( array_key_exists( 'rewrite', $args ) && $args['rewrite'] === false )
			|| ( array_key_exists( 'query_var', $args ) && $args['query_var'] === false )
		) {
			return $args;
		}

		$post_type = fa_get_archive_post_type_for_taxonomy_objects( $object_types );
		$base      = $post_type !== '' ? fa_get_post_type_rewrite_base( $post_type ) : '';
		if ( $base === '' ) {
			return $args;
		}

		$rewrite                 = is_array( $args['rewrite'] ?? null ) ? $args['rewrite'] : [];
		$rewrite['slug']         = $base;
		$rewrite['hierarchical'] = ! empty( $args['hierarchical'] );
		$args['rewrite']         = $rewrite;

		return $args;
	}, 20, 3 );

	function fa_individual_archive_option_name( ?string $lang = null ): string {
		$lang = sanitize_key( (string) ( $lang ?: fa_current_lang() ) );

		return 'custom_fake_archives_individual_' . ( $lang !== '' ? $lang : 'default' );
	}

	function fa_get_individual_archive_map_for_language( string $lang ): array {
		$lang = sanitize_key( $lang );
		$lang = $lang !== '' ? $lang : 'default';
		$map  = get_option( fa_individual_archive_option_name( $lang ), [] );
		$map  = is_array( $map ) ? $map : [];

		if ( $lang !== 'default' ) {
			$default = get_option( fa_individual_archive_option_name( 'default' ), [] );
			if ( is_array( $default ) ) {
				$map += $default;
			}
		}

		$out = [];
		foreach ( $map as $post_type => $enabled ) {
			$post_type = sanitize_key( (string) $post_type );
			if ( $post_type !== '' && ! empty( $enabled ) ) {
				$out[ $post_type ] = 1;
			}
		}

		return $out;
	}

	function fa_get_individual_archive_map_for_current_lang(): array {
		return fa_get_individual_archive_map_for_language( fa_current_lang() );
	}

	function fa_post_type_allows_individual_archive( string $post_type, string $lang = '' ): bool {
		$post_type = sanitize_key( $post_type );
		$lang      = sanitize_key( $lang );
		$map       = fa_get_individual_archive_map_for_language( $lang !== '' ? $lang : fa_current_lang() );

		return $post_type !== '' && ! empty( $map[ $post_type ] );
	}

	function fa_get_post_language( $post ): string {
		$post = get_post( $post );
		if ( ! ( $post instanceof WP_Post ) ) {
			return fa_current_lang();
		}

		if ( function_exists( 'pll_get_post_language' ) ) {
			$lang = pll_get_post_language( $post->ID, 'slug' );
			if ( is_string( $lang ) && $lang !== '' ) {
				return sanitize_key( $lang );
			}
		}

		$details = apply_filters( 'wpml_post_language_details', null, $post->ID );
		if ( is_array( $details ) && ! empty( $details['language_code'] ) ) {
			return sanitize_key( (string) $details['language_code'] );
		}

		return fa_current_lang();
	}


	/** A missing setting keeps automatic selection. ":none" cannot collide with a taxonomy key. */
	function fa_get_url_taxonomies_for_language( string $lang ): array {
		$map = get_option( 'custom_fake_archives_url_taxonomies_' . sanitize_key( $lang ), [] );

		return is_array( $map ) ? array_filter( $map, 'is_string' ) : [];
	}

	function fa_update_url_taxonomies( string $lang, array $input ): void {
		$map = fa_get_url_taxonomies_for_language( $lang );
		foreach ( get_supported_fake_archive_post_types() as $post_type ) {
			$choice = $input[ $post_type ] ?? null;
			if ( ! is_string( $choice ) ) {
				continue;
			}

			if ( $choice === '' ) {
				unset( $map[ $post_type ] );
			} elseif ( $choice === ':none' || isset( fa_get_public_archive_taxonomies( $post_type )[ $choice ] ) ) {
				$map[ $post_type ] = $choice;
			}
		}

		update_option( 'custom_fake_archives_url_taxonomies_' . sanitize_key( $lang ), $map );
	}

	function render_fake_archives_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$lang           = fa_current_lang();
		$settings_nonce = isset( $_POST['fake_archives_nonce'] ) && is_string( $_POST['fake_archives_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['fake_archives_nonce'] ) )
			: '';

		if ( $settings_nonce !== '' && wp_verify_nonce( $settings_nonce, 'save_fake_archives' ) ) {
			$raw = isset( $_POST['fake_archives'] ) && is_array( $_POST['fake_archives'] )
				? wp_unslash( $_POST['fake_archives'] )
				: [];
			$raw_individual = isset( $_POST['individual_archives'] ) && is_array( $_POST['individual_archives'] )
				? wp_unslash( $_POST['individual_archives'] )
				: [];
			$san        = [];
			$individual = [];

			foreach ( $raw as $pt => $page_id ) {
				$pt      = sanitize_key( (string) $pt );
				$page_id = is_scalar( $page_id ) ? absint( $page_id ) : 0;
				if ( $pt !== '' && $page_id > 0 ) {
					$san[ $pt ] = $page_id;
				}
			}

			foreach ( get_supported_fake_archive_post_types() as $post_type ) {
				$post_type = sanitize_key( (string) $post_type );
				if ( $post_type !== '' && ! empty( $raw_individual[ $post_type ] ) ) {
					$individual[ $post_type ] = 1;
				}
			}

			update_option( 'custom_fake_archives_' . $lang, $san );
			update_option( fa_individual_archive_option_name( $lang ), $individual );
			if ( isset( $_POST['url_taxonomies'] ) && is_array( $_POST['url_taxonomies'] ) ) {
				fa_update_url_taxonomies( $lang, wp_unslash( $_POST['url_taxonomies'] ) );
			}
			fa_schedule_rewrite_flush();
			echo '<div class="updated"><p>Saved successfully.</p></div>';
		}

		$fake_archives       = get_option( 'custom_fake_archives_' . $lang, [] );
		$fake_archives       = is_array( $fake_archives ) ? $fake_archives : [];
		$individual_archives = fa_get_individual_archive_map_for_current_lang();
		$url_taxonomies      = fa_get_url_taxonomies_for_language( $lang );

		$supported_types = get_supported_fake_archive_post_types();
		$post_types      = get_post_types( [], 'objects' );
		$pages           = get_pages( $lang !== 'default' ? [ 'lang' => $lang ] : [] );
		$page_paths = [];
		foreach ( $pages as $page ) {
			$page_paths[ $page->ID ] = fa_get_archive_route_base( $page->ID );
		}
		?>
		<div class="wrap sp-cpt-archives sp-admin-page">
			<header class="sp-admin-header">
				<div class="sp-admin-header__identity">
					<span class="sp-admin-header__icon dashicons dashicons-archive" aria-hidden="true"></span>
					<div class="sp-admin-header__copy">
						<h1>CPT Archive Pages<?= $lang !== 'default' ? ' [' . esc_html( $lang ) . ']' : ''; ?></h1>
						<p>Choose the archive page and URL structure for each post type.</p>
					</div>
				</div>
				<div class="sp-admin-header__actions">
					<button type="submit" class="button button-primary" form="sp-cpt-archives-settings">Save changes</button>
				</div>
			</header>
			<form id="sp-cpt-archives-settings" method="post" class="sp-admin-card">
				<?php wp_nonce_field( 'save_fake_archives', 'fake_archives_nonce' ); ?>
				<table class="sp-cpt-archives__table" aria-label="Archive assignments" data-suffix="<?= esc_attr( user_trailingslashit( 'post', 'single' ) === 'post/' ? '/' : '' ); ?>">
					<thead>
						<tr>
							<th scope="col">Post type</th>
							<th scope="col">Archive page</th>
							<th scope="col">URL taxonomy</th>
							<th scope="col" class="sp-cpt-archives__pattern">URL pattern</th>
							<th scope="col">Allow overrides</th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $supported_types as $pt_name ) :
						if ( ! isset( $post_types[ $pt_name ] ) ) {
							continue;
						}
						$pt         = $post_types[ $pt_name ];
						$taxonomies = fa_get_public_archive_taxonomies( $pt_name );
						$labels     = array_count_values( wp_list_pluck( $taxonomies, 'label' ) );
						$choice     = $url_taxonomies[ $pt_name ] ?? '';
						$options    = [ '' => 'Automatic', ':none' => 'No taxonomy' ];
						if ( ! isset( $options[ $choice ] ) && ! isset( $taxonomies[ $choice ] ) ) {
							$options[ $choice ] = 'Unavailable (' . $choice . ')';
						}
						foreach ( $taxonomies as $name => $taxonomy ) {
							$options[ $name ] = $labels[ $taxonomy->label ] > 1 ? $taxonomy->label . ' (' . $name . ')' : $taxonomy->label;
						}
						$toggle_id  = 'individual-archive-' . sanitize_html_class( (string) $pt_name );
						?>
						<tr>
							<th scope="row"><?= esc_html( $pt->label ); ?></th>
							<td>
								<label>
									<span class="sp-cpt-archives__label">Archive page</span>
									<select name="fake_archives[<?= esc_attr( $pt_name ); ?>]" aria-label="Archive page for <?= esc_attr( $pt->label ); ?>" data-archive-page>
										<option value="">— Not selected —</option>
										<?php foreach ( $pages as $page ) : ?>
											<option value="<?= esc_attr( $page->ID ); ?>" data-path="<?= esc_attr( $page_paths[ $page->ID ] ); ?>"
												<?= selected( (int) ( $fake_archives[ $pt_name ] ?? 0 ), (int) $page->ID, false ); ?>>
												<?= esc_html( $page->post_title ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
							</td>
							<td>
								<span class="sp-cpt-archives__label">URL taxonomy</span>
								<div class="sp-cpt-archives__segments" role="radiogroup" aria-label="URL taxonomy for <?= esc_attr( $pt->label ); ?>" data-url-taxonomy>
									<?php foreach ( $options as $name => $label ) :
										$has_term = $name === '' ? ! empty( $taxonomies ) : isset( $taxonomies[ $name ] );
										?>
										<label title="<?= esc_attr( $taxonomies[ $name ]->name ?? $label ); ?>">
											<input type="radio" name="url_taxonomies[<?= esc_attr( $pt_name ); ?>]"
												value="<?= esc_attr( $name ); ?>" <?= $has_term ? 'data-term' : ''; ?>
												<?= checked( $choice, $name, false ); ?>>
											<span><?= esc_html( $label ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</td>
							<td class="sp-cpt-archives__pattern">
								<output aria-label="URL pattern for <?= esc_attr( $pt->label ); ?>"></output>
							</td>
							<td>
								<label class="sp-cpt-archives__override" for="<?= esc_attr( $toggle_id ); ?>">
									<span class="sp-cpt-archives__label">Allow overrides</span>
									<span class="sp-favorite-ios-toggle">
										<input type="checkbox" id="<?= esc_attr( $toggle_id ); ?>"
											aria-label="Allow overrides for <?= esc_attr( $pt->label ); ?>"
											name="individual_archives[<?= esc_attr( $pt_name ); ?>]" value="1"
											<?= checked( ! empty( $individual_archives[ $pt_name ] ), true, false ); ?>>
										<span class="sp-favorite-ios-track"><span class="sp-favorite-ios-thumb"></span></span>
									</span>
								</label>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<details class="sp-cpt-archives__help">
					<summary>How do these settings affect URLs?</summary>
					<p><strong>Automatic</strong> uses the first public taxonomy with a term assigned to the post. Choose a specific taxonomy to use only its terms.</p>
					<p><strong>{term}</strong> includes parent terms. If the post has no matching term or you choose <strong>No taxonomy</strong>, the post slug follows the archive path directly.</p>
					<p><strong>Allow overrides</strong> lets editors choose a different archive page for individual posts. Changing archive settings can change existing URLs.</p>
				</details>
			</form>
		</div>
		<?php
	}


	function get_fake_archive_page( $post_type ): ?WP_Post {
		$post_type = sanitize_key( (string) $post_type );
		if ( $post_type === '' ) {
			return null;
		}

		return fa_get_fake_archive_page_for_language( $post_type, fa_current_lang() );
	}


	function prevent_deletion_of_fake_archive_pages( $post_id ) {
		if ( get_post_type( $post_id ) !== 'page' ) {
			return;
		}

		$is_global_archive = false;
		foreach ( fa_get_all_archive_assignments() as $assignment ) {
			if ( $assignment['page_id'] === (int) $post_id ) {
				$is_global_archive = true;
				break;
			}
		}
		$is_individual_archive = in_array( (int) $post_id, fa_get_individual_archive_page_ids(), true );

		if ( $is_global_archive || $is_individual_archive ) {
			wp_die(
				'This page is assigned as an archive. Remove the CPT assignment or the individual entry assignment first.',
				'Deletion Forbidden',
				[ 'response' => 403, 'back_link' => true ]
			);
		}
	}

	add_action( 'before_delete_post', 'prevent_deletion_of_fake_archive_pages' );
	add_action( 'wp_trash_post', 'prevent_deletion_of_fake_archive_pages' );


	add_filter( 'display_post_states', function ( $post_states, $post ) {
		if ( $post->post_type !== 'page' ) {
			return $post_states;
		}

		$lang = fa_get_post_language( $post );

		$fake_archives = fa_get_archive_map_for_language( $lang );

		$post_types = get_post_types( [], 'objects' );

		$labels = [];
		foreach ( $fake_archives as $cpt => $page_id ) {
			if ( (int) $page_id === (int) $post->ID && isset( $post_types[ $cpt ] ) ) {
				$labels[] = (string) $post_types[ $cpt ]->labels->name;
			}
		}

		if ( $labels ) {
			$post_states['fake_archive_pages'] = 'Archive Page, ' . implode( ', ', $labels );
		}

		if ( in_array( (int) $post->ID, fa_get_individual_archive_page_ids(), true ) ) {
			$post_states['individual_fake_archive_page'] = 'Individual Archive Page';
		}

		return $post_states;
	}, 10, 2 );


	function fa_get_archive_map_for_current_lang(): array {
		return fa_get_archive_map_for_language( fa_current_lang() );
	}

	function fa_get_known_languages(): array {
		$languages = [ 'default', fa_default_lang(), fa_current_lang() ];

		if ( function_exists( 'pll_languages_list' ) ) {
			$languages = array_merge(
				$languages,
				(array) pll_languages_list( [ 'fields' => 'slug' ] )
			);
		}

		$wpml_languages = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
		if ( is_array( $wpml_languages ) ) {
			$languages = array_merge( $languages, array_keys( $wpml_languages ) );
		}

		$languages = array_map( 'sanitize_key', $languages );

		return array_values( array_unique( array_filter( $languages ) ) );
	}

	function fa_get_all_archive_assignments(): array {
		$assignments = [];
		$seen        = [];

		foreach ( fa_get_known_languages() as $lang ) {
			foreach ( fa_get_archive_map_for_language( $lang ) as $post_type => $page_id ) {
				$key = $post_type . ':' . $page_id;
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}

				$seen[ $key ] = true;
				$assignments[] = [
					'lang'      => $lang,
					'post_type' => $post_type,
					'page_id'   => (int) $page_id,
				];
			}
		}

		return $assignments;
	}

	function fa_get_archive_route_base( int $page_id ): string {
		$permalink = get_permalink( $page_id );
		if ( ! is_string( $permalink ) || $permalink === '' ) {
			return '';
		}

		$path      = (string) wp_parse_url( $permalink, PHP_URL_PATH );
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path      = trim( $path, '/' );
		$home_path = trim( $home_path, '/' );

		if ( $home_path !== '' && ( $path === $home_path || str_starts_with( $path, $home_path . '/' ) ) ) {
			$path = ltrim( substr( $path, strlen( $home_path ) ), '/' );
		}

		return $path;
	}

	add_filter( 'pll_translated_slugs', function ( array $slugs, $language ): array {
		$lang = is_object( $language ) && isset( $language->slug )
			? sanitize_key( (string) $language->slug )
			: '';

		if ( $lang === '' ) {
			return $slugs;
		}

		foreach ( get_supported_fake_archive_post_types() as $post_type ) {
			$post_type   = sanitize_key( (string) $post_type );
			$archive_page = fa_get_fake_archive_page_for_language( $post_type, $lang );
			if ( ! ( $archive_page instanceof WP_Post ) ) {
				continue;
			}

			$base = trim( (string) get_page_uri( $archive_page->ID ), '/' );
			if ( $base === '' ) {
				continue;
			}

			$slugs[ $post_type ]['slug'] = fa_get_post_type_rewrite_base( $post_type );
			$slugs[ $post_type ]['translations'][ $lang ] = $base;
		}

		return $slugs;
	}, 20, 2 );

	add_filter( 'body_class', function ( array $classes ): array {
		if ( ! is_page() ) {
			return $classes;
		}

		$page_id = (int) get_queried_object_id();
		if ( $page_id <= 0 ) {
			return $classes;
		}

		$archive_post_types = [];

		foreach ( fa_get_archive_map_for_current_lang() as $post_type => $archive_page_id ) {
			if ( (int) $archive_page_id !== $page_id ) {
				continue;
			}

			$post_type = sanitize_key( (string) $post_type );
			if ( $post_type !== '' ) {
				$archive_post_types[] = $post_type;
			}
		}

		foreach ( fa_get_all_individual_archive_assignments() as $assignment ) {
			if ( $assignment['page_id'] === $page_id ) {
				$archive_post_types[] = $assignment['post_type'];
			}
		}

		$archive_post_types = array_values( array_unique( $archive_post_types ) );
		if ( ! $archive_post_types ) {
			return $classes;
		}

		$classes[] = 'archive';
		$classes[] = 'post-type-archive';
		$classes[] = 'fake-archive';

		foreach ( $archive_post_types as $post_type ) {
			$classes[] = 'post-type-archive-' . $post_type;
			$classes[] = 'fake-archive-' . $post_type;
		}

		return array_values( array_unique( array_filter( $classes ) ) );
	}, 20 );


	add_filter( 'wp_link_query', function ( array $results, array $q ) {
		$archive_map = fa_get_archive_map_for_current_lang();
		$archive_page_ids = array_merge(
			array_map( 'intval', array_values( $archive_map ) ),
			fa_get_individual_archive_page_ids()
		);
		$archive_page_ids = array_values( array_unique( $archive_page_ids ) );
		if ( ! $archive_page_ids ) {
			return $results;
		}

		foreach ( $results as &$r ) {
			$page_id = isset( $r['ID'] ) ? (int) $r['ID'] : 0;
			if ( $page_id <= 0 ) {
				continue;
			}

			$post = get_post( $page_id );
			if ( ! $post || $post->post_type !== 'page' ) {
				continue;
			}

			if ( in_array( $page_id, $archive_page_ids, true ) ) {
				if ( empty( $r['title'] ) ) {
					$r['title'] = get_the_title( $page_id );
				}
				if ( ! empty( $r['info'] ) ) {
					if ( strpos( $r['info'], 'ARCHIVE' ) === false ) {
						$r['info'] = 'ARCHIVE, ' . $r['info'];
					}
				} else {
					$r['info'] = 'ARCHIVE';
				}
			}
		}

		return $results;
	}, 10, 2 );


	function fa_get_single_base_from_fake_archive_if_has_parent( string $post_type ): string {
		// Backward-compatible name retained for integrations. Root-level archive
		// pages are valid single bases too.
		return fa_get_archive_base_for_post_type( $post_type );
	}

	function fa_get_archive_base_for_post_type( string $post_type ): string {
		$post_type = sanitize_key( $post_type );
		if ( $post_type === '' ) {
			return '';
		}

		$archive_page = get_fake_archive_page( $post_type );
		if ( ! ( $archive_page instanceof WP_Post ) ) {
			return '';
		}

		return trim( (string) get_page_uri( (int) $archive_page->ID ), '/' );
	}

	function fa_get_individual_archive_page_for_post( $post ): ?WP_Post {
		$post = get_post( $post );
		if ( ! ( $post instanceof WP_Post ) ) {
			return null;
		}

		$post_lang = fa_get_post_language( $post );
		if ( ! fa_post_type_allows_individual_archive( (string) $post->post_type, $post_lang ) ) {
			return null;
		}

		$page_id = (int) get_post_meta( (int) $post->ID, '_fa_archive_page_id', true );
		$page    = $page_id > 0 ? get_post( $page_id ) : null;
		if ( ! ( $page instanceof WP_Post ) || $page->post_type !== 'page' || $page->post_status !== 'publish' ) {
			return null;
		}

		$page_lang = fa_get_post_language( $page );
		if ( $post_lang !== 'default' && $page_lang !== 'default' && $post_lang !== $page_lang ) {
			return null;
		}

		return $page;
	}

	function fa_get_archive_page_for_post( $post ): ?WP_Post {
		$post = get_post( $post );
		if ( ! ( $post instanceof WP_Post ) ) {
			return null;
		}

		$individual_page = fa_get_individual_archive_page_for_post( $post );
		if ( $individual_page instanceof WP_Post ) {
			return $individual_page;
		}

		return fa_get_fake_archive_page_for_language(
			(string) $post->post_type,
			fa_get_post_language( $post )
		);
	}

	function fa_get_archive_base_for_post( $post ): string {
		$archive_page = fa_get_archive_page_for_post( $post );

		return $archive_page instanceof WP_Post
			? fa_get_archive_route_base( (int) $archive_page->ID )
			: '';
	}

	function fa_get_all_individual_archive_assignments(): array {
		static $cache = null;
		if ( is_array( $cache ) ) {
			return $cache;
		}

		$enabled_post_types = [];
		foreach ( fa_get_known_languages() as $lang ) {
			$enabled_post_types = array_merge(
				$enabled_post_types,
				array_keys( fa_get_individual_archive_map_for_language( $lang ) )
			);
		}
		$enabled_post_types = array_values( array_unique( array_filter( $enabled_post_types ) ) );
		if ( ! $enabled_post_types ) {
			$cache = [];
			return $cache;
		}

		$post_ids = get_posts( [
			'post_type'              => $enabled_post_types,
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'suppress_filters'       => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
			'meta_key'               => '_fa_archive_page_id',
		] );

		$assignments = [];
		$seen        = [];
		foreach ( $post_ids as $post_id ) {
			$post = get_post( (int) $post_id );
			$page = fa_get_individual_archive_page_for_post( $post );
			if ( ! ( $post instanceof WP_Post ) || ! ( $page instanceof WP_Post ) ) {
				continue;
			}

			$lang = fa_get_post_language( $post );
			$key  = $post->post_type . ':' . $page->ID . ':' . $lang;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$assignments[] = [
				'lang'       => $lang,
				'post_type'  => sanitize_key( (string) $post->post_type ),
				'page_id'    => (int) $page->ID,
				'individual' => true,
			];
		}

		$cache = $assignments;
		return $cache;
	}

	function fa_get_individual_archive_page_ids( string $post_type = '' ): array {
		$post_type = sanitize_key( $post_type );
		$page_ids  = [];

		foreach ( fa_get_all_individual_archive_assignments() as $assignment ) {
			if ( $post_type === '' || $assignment['post_type'] === $post_type ) {
				$page_ids[] = (int) $assignment['page_id'];
			}
		}

		return array_values( array_unique( $page_ids ) );
	}

	function fa_get_all_archive_route_assignments(): array {
		static $cache = null;
		if ( is_array( $cache ) ) {
			return $cache;
		}

		$assignments = array_merge(
			fa_get_all_archive_assignments(),
			fa_get_all_individual_archive_assignments()
		);
		$out  = [];
		$seen = [];

		foreach ( $assignments as $assignment ) {
			$key = $assignment['post_type'] . ':' . $assignment['page_id'] . ':' . $assignment['lang'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[] = $assignment;
		}

		$cache = $out;
		return $cache;
	}

	function fa_get_public_archive_taxonomies( string $post_type ): array {
		$post_type = sanitize_key( $post_type );
		if ( $post_type === '' ) {
			return [];
		}

		$taxonomies = get_object_taxonomies( $post_type, 'objects' );
		$out        = [];
		foreach ( is_array( $taxonomies ) ? $taxonomies : [] as $taxonomy ) {
			if (
				! is_object( $taxonomy )
				|| empty( $taxonomy->name )
				|| empty( $taxonomy->public )
				|| $taxonomy->publicly_queryable === false
				|| $taxonomy->rewrite === false
				|| $taxonomy->query_var === false
			) {
				continue;
			}

			$out[ sanitize_key( (string) $taxonomy->name ) ] = $taxonomy;
		}

		return $out;
	}

	function fa_get_taxonomy_term_route_path( $term, string $taxonomy ): string {
		if ( ! is_object( $term ) || empty( $term->slug ) ) {
			return '';
		}

		$segments = [];
		$ancestors = ! empty( $term->term_id ) && function_exists( 'get_ancestors' )
			? array_reverse( (array) get_ancestors( (int) $term->term_id, $taxonomy, 'taxonomy' ) )
			: [];

		foreach ( $ancestors as $ancestor_id ) {
			$ancestor = get_term( (int) $ancestor_id, $taxonomy );
			if ( is_object( $ancestor ) && ! is_wp_error( $ancestor ) && ! empty( $ancestor->slug ) ) {
				$segments[] = sanitize_title( (string) $ancestor->slug );
			}
		}
		$segments[] = sanitize_title( (string) $term->slug );

		return implode( '/', array_filter( $segments ) );
	}

	function fa_get_primary_archive_term_for_post( $post ): ?object {
		$post = get_post( $post );
		if ( ! ( $post instanceof WP_Post ) ) {
			return null;
		}

		$choice = fa_get_url_taxonomies_for_language( fa_get_post_language( $post ) )[ $post->post_type ] ?? '';
		if ( $choice === ':none' ) {
			return null;
		}

		foreach ( fa_get_public_archive_taxonomies( (string) $post->post_type ) as $taxonomy_name => $taxonomy ) {
			if ( $choice !== '' && $choice !== $taxonomy_name ) {
				continue;
			}
			$terms = get_the_terms( (int) $post->ID, $taxonomy_name );
			if ( ! is_array( $terms ) || ! $terms ) {
				continue;
			}

			$term = reset( $terms );
			$term = apply_filters( 'fa_archive_primary_term', $term, $post, $taxonomy_name );
			if ( is_object( $term ) && ! is_wp_error( $term ) && ! empty( $term->slug ) ) {
				return $term;
			}
		}

		return null;
	}

	function fa_get_primary_archive_term_path_for_post( $post ): string {
		$post = get_post( $post );
		$term = fa_get_primary_archive_term_for_post( $post );
		if ( ! ( $post instanceof WP_Post ) || ! is_object( $term ) || empty( $term->taxonomy ) ) {
			return '';
		}

		return fa_get_taxonomy_term_route_path( $term, sanitize_key( (string) $term->taxonomy ) );
	}

	function fa_get_archive_single_route_path( $post, bool $leavename = false ): string {
		$post = get_post( $post );
		if ( ! ( $post instanceof WP_Post ) ) {
			return '';
		}

		$base = fa_get_archive_base_for_post( $post );
		$slug = $leavename ? '%postname%' : trim( (string) $post->post_name, '/' );
		if ( $base === '' || $slug === '' ) {
			return '';
		}

		return implode( '/', array_filter( [
			trim( $base, '/' ),
			fa_get_primary_archive_term_path_for_post( $post ),
			$slug,
		] ) );
	}

	function fa_resolve_archive_taxonomy_route_from_path( string $path, string $post_type ): array {
		$requested = trim( rawurldecode( $path ), '/' );
		$post_type = sanitize_key( $post_type );
		if ( $requested === '' || $post_type === '' ) {
			return [];
		}

		foreach ( fa_get_all_archive_assignments() as $assignment ) {
			if ( $assignment['post_type'] !== $post_type ) {
				continue;
			}

			$base = fa_get_archive_route_base( $assignment['page_id'] );
			if ( $base === '' || ! str_starts_with( $requested, $base . '/' ) ) {
				continue;
			}

			$term_path = trim( substr( $requested, strlen( $base ) + 1 ), '/' );
			$parts     = array_values( array_filter( explode( '/', $term_path ) ) );
			$term_slug = sanitize_title( (string) end( $parts ) );
			if ( $term_slug === '' ) {
				continue;
			}

			foreach ( fa_get_public_archive_taxonomies( $post_type ) as $taxonomy_name => $taxonomy ) {
				$term = get_term_by( 'slug', $term_slug, $taxonomy_name );
				if ( ! is_object( $term ) || is_wp_error( $term ) ) {
					continue;
				}

				$canonical_path = ! empty( $taxonomy->hierarchical )
					? fa_get_taxonomy_term_route_path( $term, $taxonomy_name )
					: sanitize_title( (string) $term->slug );
				if ( $canonical_path !== $term_path ) {
					continue;
				}

				$query_var = is_string( $taxonomy->query_var ) && $taxonomy->query_var !== ''
					? sanitize_key( $taxonomy->query_var )
					: $taxonomy_name;

				return [
					'taxonomy'  => $taxonomy_name,
					'term'      => sanitize_title( (string) $term->slug ),
					'term_path' => $canonical_path,
					'query_var' => $query_var,
					'lang'      => sanitize_key( (string) $assignment['lang'] ),
				];
			}
		}

		return [];
	}

	function fa_get_archive_taxonomy_routes(): array {
		$routes = [];
		foreach ( fa_get_all_archive_assignments() as $assignment ) {
			$base = fa_get_archive_route_base( (int) $assignment['page_id'] );
			foreach ( fa_get_public_archive_taxonomies( (string) $assignment['post_type'] ) as $taxonomy_name => $taxonomy ) {
				$routes[] = [
					'lang'      => sanitize_key( (string) $assignment['lang'] ),
					'post_type' => sanitize_key( (string) $assignment['post_type'] ),
					'taxonomy'  => $taxonomy_name,
					'base'      => $base,
				];
			}
		}

		return $routes;
	}

	function fa_resolve_archive_single_post_id_from_path( string $path, string $post_type = '' ): int {
		$requested = trim( rawurldecode( $path ), '/' );
		$post_type = sanitize_key( $post_type );
		if ( $requested === '' || $post_type === '' ) {
			return 0;
		}

		foreach ( fa_get_all_archive_route_assignments() as $assignment ) {
			if ( $assignment['post_type'] !== $post_type ) {
				continue;
			}

			$base = fa_get_archive_route_base( $assignment['page_id'] );
			if ( $base === '' || ! str_starts_with( $requested, $base . '/' ) ) {
				continue;
			}

			$relative_path = trim( substr( $requested, strlen( $base ) + 1 ), '/' );
			$parts         = array_values( array_filter( explode( '/', $relative_path ) ) );
			$slug          = sanitize_title( (string) end( $parts ) );
			if ( $slug === '' ) {
				continue;
			}

			$candidates = get_posts( [
				'name'             => $slug,
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'suppress_filters' => true,
			] );

			foreach ( $candidates as $candidate ) {
				if (
					$candidate instanceof WP_Post
					&& trim( fa_get_archive_single_route_path( $candidate ), '/' ) === $requested
				) {
					return (int) $candidate->ID;
				}
			}
		}

		return 0;
	}

	add_action( 'add_meta_boxes', function ( string $post_type, $post ): void {
		$lang = $post instanceof WP_Post ? fa_get_post_language( $post ) : fa_current_lang();
		if ( ! fa_post_type_allows_individual_archive( $post_type, $lang ) ) {
			return;
		}

		add_meta_box(
			'fa-individual-archive-page',
			'Archive Page',
			'fa_render_individual_archive_metabox',
			$post_type,
			'side',
			'high'
		);
	}, 10, 2 );

	function fa_render_individual_archive_metabox( WP_Post $post ): void {
		$selected    = (int) get_post_meta( (int) $post->ID, '_fa_archive_page_id', true );
		$default     = fa_get_fake_archive_page_for_language( (string) $post->post_type, fa_get_post_language( $post ) );
		$default_txt = $default instanceof WP_Post ? get_the_title( $default ) : 'native CPT archive';
		$lang        = fa_get_post_language( $post );

		wp_nonce_field( 'fa_save_individual_archive_page', 'fa_individual_archive_nonce' );
		?>
		<p><label for="fa-individual-archive-page-id"><strong>URL archive page</strong></label></p>
		<?php
		wp_dropdown_pages( [
			'id'                => 'fa-individual-archive-page-id',
			'name'              => 'fa_individual_archive_page_id',
			'selected'          => $selected,
			'show_option_none'  => sprintf( 'Use default — %s', $default_txt ),
			'option_none_value' => '0',
			'post_status'       => 'publish',
			'echo'              => true,
			'class'             => 'widefat',
			'lang'              => $lang,
		] );
		?>
		<p class="description">The selected page and its parents become this entry’s URL base. Only a page in the entry language is accepted.</p>
		<?php
	}

	add_action( 'save_post', function ( int $post_id, WP_Post $post ): void {
		$nonce = isset( $_POST['fa_individual_archive_nonce'] ) && is_string( $_POST['fa_individual_archive_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['fa_individual_archive_nonce'] ) )
			: '';
		$post_lang = fa_get_post_language( $post );

		if (
			wp_is_post_revision( $post_id )
			|| wp_is_post_autosave( $post_id )
			|| ! fa_post_type_allows_individual_archive( (string) $post->post_type, $post_lang )
			|| $nonce === ''
			|| ! wp_verify_nonce( $nonce, 'fa_save_individual_archive_page' )
			|| ! current_user_can( 'edit_post', $post_id )
		) {
			return;
		}

		$old_page_id = (int) get_post_meta( $post_id, '_fa_archive_page_id', true );
		$new_page_id = isset( $_POST['fa_individual_archive_page_id'] ) && is_scalar( $_POST['fa_individual_archive_page_id'] )
			? absint( wp_unslash( $_POST['fa_individual_archive_page_id'] ) )
			: 0;
		$page        = $new_page_id > 0 ? get_post( $new_page_id ) : null;

		if (
			! ( $page instanceof WP_Post )
			|| $page->post_type !== 'page'
			|| $page->post_status !== 'publish'
			|| fa_get_post_language( $page ) !== $post_lang
		) {
			$new_page_id = 0;
		}

		if ( $new_page_id > 0 ) {
			update_post_meta( $post_id, '_fa_archive_page_id', $new_page_id );
		} else {
			delete_post_meta( $post_id, '_fa_archive_page_id' );
		}

		if ( $old_page_id !== $new_page_id ) {
			fa_schedule_rewrite_flush();
		}
	}, 30, 2 );

	add_filter( 'post_type_link', function ( string $permalink, WP_Post $post, bool $leavename ) {

		$pt = sanitize_key( (string) $post->post_type );
		if ( $pt === '' ) {
			return $permalink;
		}

		$archive_page = fa_get_archive_page_for_post( $post );

		if ( ! ( $archive_page instanceof WP_Post ) ) {
			return $permalink;
		}

		$route = fa_get_archive_single_route_path( $post, $leavename );
		if ( $route === '' ) {
			return $permalink;
		}

		return trailingslashit( home_url( '/' ) ) . user_trailingslashit( $route, 'single' );

	}, 20, 3 );

	add_action( 'parse_request', function ( WP $wp ): void {
		if ( is_admin() ) {
			return;
		}

		$post_type = $wp->query_vars['post_type'] ?? '';
		if ( is_array( $post_type ) ) {
			return;
		}

		$post_type = sanitize_key( (string) $post_type );
		if ( $post_type === '' || empty( $wp->query_vars['name'] ) ) {
			return;
		}

		$request_path = trim( (string) $wp->request, '/' );
		if ( $request_path === '' ) {
			return;
		}

		$matches_archive_route = false;
		foreach ( fa_get_all_archive_route_assignments() as $assignment ) {
			if ( $assignment['post_type'] !== $post_type ) {
				continue;
			}

			$archive_base = fa_get_archive_route_base( $assignment['page_id'] );
			if ( $archive_base !== '' && str_starts_with( $request_path . '/', $archive_base . '/' ) ) {
				$matches_archive_route = true;
				break;
			}
		}

		if ( ! $matches_archive_route ) {
			return;
		}

		$page = get_page_by_path( $request_path, OBJECT, 'page' );
		if ( $page instanceof WP_Post ) {
			$wp->query_vars = [
				'page_id'  => (string) $page->ID,
				'pagename' => $request_path,
			];
			return;
		}

		$post_id = fa_resolve_archive_single_post_id_from_path( $request_path, $post_type );
		if ( $post_id <= 0 ) {
			$term_route = fa_resolve_archive_taxonomy_route_from_path( $request_path, $post_type );
			if ( $term_route ) {
				$wp->query_vars = [
					'taxonomy'                  => $term_route['taxonomy'],
					'term'                      => $term_route['term'],
					$term_route['query_var']    => $term_route['term_path'],
				];
				if ( $term_route['lang'] !== '' && $term_route['lang'] !== 'default' ) {
					$wp->query_vars['lang'] = $term_route['lang'];
				}
				return;
			}

			$wp->query_vars = [ 'error' => '404' ];
			return;
		}

		$post_lang = fa_get_post_language( $post_id );
		$wp->query_vars = [
			'post_type' => $post_type,
			'p'         => (string) $post_id,
		];
		if ( $post_lang !== 'default' ) {
			$wp->query_vars['lang'] = $post_lang;
		}
	}, 8 );

	add_action( 'init', function () {
		foreach ( fa_get_all_archive_route_assignments() as $assignment ) {
			$pt   = $assignment['post_type'];
			$base = fa_get_archive_route_base( $assignment['page_id'] );
			if ( $base === '' ) {
				continue;
			}

			$query = 'index.php?post_type=' . $pt . '&name=$matches[1]';
			if ( $assignment['lang'] !== 'default' ) {
				$query .= '&lang=' . sanitize_key( $assignment['lang'] );
			}

			add_rewrite_rule(
				'^' . preg_quote( $base, '#' ) . '/(.+?)/?$',
				$query,
				'top'
			);
		}

	}, 30 );

	function fa_schedule_rewrite_flush(): void {
		update_option( 'sp_fake_archives_rewrite_flush_pending', '1', false );
	}

	function fa_get_rewrite_signature(): string {
		$routes = [];
		foreach ( fa_get_all_archive_route_assignments() as $assignment ) {
			$routes[] = [
				'lang'      => $assignment['lang'],
				'post_type' => $assignment['post_type'],
				'page_id'   => $assignment['page_id'],
				'base'      => fa_get_archive_route_base( $assignment['page_id'] ),
			];
		}

		usort( $routes, static function ( array $a, array $b ): int {
			return strcmp( wp_json_encode( $a ), wp_json_encode( $b ) );
		} );

		return hash( 'sha256', (string) wp_json_encode( [
			'version'             => 5,
			'permalink_structure' => get_option( 'permalink_structure' ),
			'routes'              => $routes,
			'taxonomy_routes'     => fa_get_archive_taxonomy_routes(),
		] ) );
	}

	add_action( 'wp_loaded', function (): void {
		$signature = fa_get_rewrite_signature();
		$stored    = (string) get_option( 'sp_fake_archives_rewrite_signature', '' );
		$pending   = get_option( 'sp_fake_archives_rewrite_flush_pending' ) === '1';

		if ( ! $pending && hash_equals( $stored, $signature ) ) {
			return;
		}

		delete_transient( 'pll_translated_slugs' );
		if ( function_exists( 'sp_theme_prepare_polylang_rewrite_filters' ) ) {
			sp_theme_prepare_polylang_rewrite_filters();
		}

		flush_rewrite_rules( false );
		update_option( 'sp_fake_archives_rewrite_signature', $signature, false );
		delete_option( 'sp_fake_archives_rewrite_flush_pending' );
	}, 50 );

	add_action( 'post_updated', function ( int $post_id, WP_Post $post_after, WP_Post $post_before ): void {
		if ( $post_after->post_type !== 'page' ) {
			return;
		}

		$route_changed = $post_after->post_name !== $post_before->post_name
			|| (int) $post_after->post_parent !== (int) $post_before->post_parent
			|| $post_after->post_status !== $post_before->post_status;

		if ( ! $route_changed ) {
			return;
		}

		foreach ( fa_get_all_archive_route_assignments() as $assignment ) {
			if ( $assignment['page_id'] === $post_id ) {
				fa_schedule_rewrite_flush();
				break;
			}
		}
	}, 10, 3 );
