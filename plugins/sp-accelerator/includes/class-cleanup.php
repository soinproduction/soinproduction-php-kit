<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Retire managed caches without loading index.php or registering runtime hooks. */
final class SP_Accelerator_Cleanup {
	public static function run( bool $switching_theme = false ): bool {
		if ( ! $switching_theme && is_multisite() && ( ! is_main_site() || ! is_super_admin() ) ) {
			return false;
		}

		require_once __DIR__ . '/class-config.php';
		require_once __DIR__ . '/class-dropin.php';
		require_once __DIR__ . '/class-object-cache.php';
		require_once __DIR__ . '/class-server.php';

		$config = new SP_Accelerator_Config();
		$page   = new SP_Accelerator_Dropin( $config, dirname( __DIR__ ) );
		$object = new SP_Accelerator_Object_Cache( $config, dirname( __DIR__ ) );
		$server = new SP_Accelerator_Server();

		$has_page = is_file( $page->path() ) && ! is_link( $page->path() )
			&& in_array( $page->status()['code'], [ 'active', 'inactive', 'outdated', 'blocked' ], true );
		$has_object = is_file( $object->path() ) && ! is_link( $object->path() )
			&& in_array( $object->status()['code'], [ 'active', 'installed', 'outdated' ], true );
		$has_rules = in_array( $server->status()['code'], [ 'active', 'outdated', 'ignored' ], true );

		$errors = [];
		$has_pages = is_dir( trailingslashit( $config->cache_root() ) . 'pages' ) && $config->cache_root_is_owned_for_mutation();
		if ( $switching_theme || $has_page || $has_object || $has_pages
			|| wp_next_scheduled( 'sp_accelerator_daily_cleanup' ) || wp_next_scheduled( 'sp_accelerator_warm_batch' )
			|| get_option( 'sp_accelerator_warm_state' ) || get_option( 'sp_accelerator_warm_restart_generation' ) ) {
			require_once __DIR__ . '/class-request.php';
			require_once __DIR__ . '/class-cache.php';
			require_once __DIR__ . '/class-warmer.php';

			$cache = new SP_Accelerator_Cache( $config, new SP_Accelerator_Request( $config ) );
			if ( ( $switching_theme || $has_page || is_file( $config->config_file() ) ) && ! $config->disable_dropin_config() ) {
				$errors[] = 'Could not disable the early page-cache config.';
			}
			( new SP_Accelerator_Warmer( $cache, $config ) )->cancel();
			if ( false === wp_clear_scheduled_hook( 'sp_accelerator_daily_cleanup' ) ) {
				$errors[] = 'Could not clear the daily cleanup event.';
			}
			if ( ! $cache->remove_all_page_entries() ) {
				$errors[] = 'Could not remove cached pages.';
			}
		}

		// Each remover rechecks ownership and preserves foreign files and settings.
		foreach ( [ [ $has_rules, $server ], [ $has_page, $page ], [ $has_object, $object ] ] as [ $owned, $component ] ) {
			if ( $owned ) {
				$result = $component->remove();
				if ( is_wp_error( $result ) ) {
					$errors[] = $result->get_error_message();
				}
			}
		}
		foreach ( $errors as $message ) {
			error_log( '[SP Accelerator] Cleanup failed: ' . $message );
		}
		if ( $errors && is_admin() ) {
			add_action( 'admin_notices', static function () use ( $errors ): void {
				echo '<div class="notice notice-error"><p>SP Accelerator: ' . esc_html( implode( ' ', $errors ) ) . '</p></div>';
			} );
		}
		return ! $errors;
	}
}
