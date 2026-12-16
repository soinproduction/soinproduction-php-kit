<?php
declare(strict_types=1);

namespace SoinProduction\Kit;

if (!defined('ABSPATH')) {
	exit;
}

/** @internal Called only when the theme explicitly disables sp-content-admin. */
final class ContentAdminCleanup {
	private const ROLE = 'content_admin';

	public static function run(): void {
		// Another bootstrap pass may have loaded the module since registration.
		if (function_exists('sp_is_content_admin') || wp_doing_ajax()
			|| (!(defined('WP_CLI') && WP_CLI) && !current_user_can('manage_options'))) {
			return;
		}

		$roles = wp_roles();
		if (($roles->roles[self::ROLE]['name'] ?? null) !== 'Content Admin' || !self::isUnused()) {
			return;
		}

		if (get_option('default_role') === self::ROLE) {
			if (!get_role('subscriber')) {
				return;
			}
			update_option('default_role', 'subscriber');
			// Recheck after option hooks and any concurrent user creation with the old default.
			if (get_option('default_role') !== 'subscriber' || !self::isUnused()) {
				return;
			}
		}

		remove_role(self::ROLE);
	}

	private static function isUnused(): bool {
		global $wpdb;

		// User-list filters and cached results must not hide assignments. Check the
		// current site's capabilities, including users who have several roles.
		$assigned = $wpdb->get_var($wpdb->prepare(
			"SELECT EXISTS (SELECT 1 FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s)",
			$wpdb->get_blog_prefix() . 'capabilities',
			'%' . $wpdb->esc_like('"' . self::ROLE . '"') . '%'
		));

		return !$wpdb->last_error && ($assigned === '0' || $assigned === 0);
	}
}
