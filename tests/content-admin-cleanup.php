<?php
declare(strict_types=1);

use SoinProduction\Kit\Bootstrapper;

if (PHP_SAPI !== 'cli') {
	exit(1);
}
define('ABSPATH', __DIR__ . '/');

require dirname(__DIR__) . '/src/Bootstrapper.php';
require dirname(__DIR__) . '/src/ContentAdminCleanup.php';

$hooks = [];
$admin = true;
$ajax = false;
$allowed = true;
$writable = true;
$default = 'content_admin';
$registry = (object) ['roles' => [
	'subscriber' => ['name' => 'Subscriber'],
	'content_admin' => ['name' => 'Content Admin'],
]];
$wpdb = new class {
	public string $usermeta = 'network_usermeta';
	public string $last_error = '';
	public $result = '0';

	public function get_blog_prefix(): string { return 'site_3_'; }
	public function esc_like(string $value): string { return addcslashes($value, '_%\\'); }
	public function prepare(string $sql, string $key, string $pattern): string {
		if (!str_contains($sql, $this->usermeta) || $key !== 'site_3_capabilities' || $pattern !== '%"content\_admin"%') {
			throw new RuntimeException('Assignment lookup must match the exact role on the current site');
		}
		return $sql;
	}
	public function get_var(string $sql) { return $this->result; }
};

function is_admin() { return $GLOBALS['admin']; }
function wp_doing_ajax() { return $GLOBALS['ajax']; }
function wp_doing_cron() { return false; }
function current_user_can($cap) { return $GLOBALS['allowed'] && $cap === 'manage_options'; }
function add_action($hook, $callback, ...$args) { $GLOBALS['hooks'][$hook][] = $callback; }
function add_filter(...$args) { add_action(...$args); }
function wp_roles() { return $GLOBALS['registry']; }
function get_role($key) { return wp_roles()->roles[$key] ?? null; }
function get_option($key) { return $key === 'default_role' ? $GLOBALS['default'] : null; }
function update_option($key, $value) {
	if ($key !== 'default_role') throw new RuntimeException('Unexpected option write');
	if ($GLOBALS['writable']) $GLOBALS['default'] = $value;
	if (!empty($GLOBALS['assignDuringUpdate'])) $GLOBALS['wpdb']->result = '1';
}
function remove_role($key) {
	if ($key !== 'content_admin' || !get_role($key) || get_option('default_role') === $key) {
		throw new RuntimeException('Unexpected role removal');
	}
	unset(wp_roles()->roles[$key]);
}
function check(bool $passed, string $message): void {
	if (!$passed) throw new RuntimeException($message);
}

Bootstrapper::run(['plugins' => []]);
Bootstrapper::run(['platform' => []]);
$admin = false;
Bootstrapper::run(['platform' => ['_sp-content-admin']]);
check(!$hooks, 'Omission and public requests must not schedule cleanup');

$admin = true;
Bootstrapper::run(['platform' => ['_sp-content-admin']]);
Bootstrapper::run(['plugins' => []]);
$run = $hooks['admin_init'][0];
$original = $registry->roles;
$allowed = false;
$run();
$allowed = true;
$ajax = true;
$run();
$ajax = false;
$wpdb->result = '1';
$run();
$wpdb->result = null;
$run();
$wpdb->result = '0';
$wpdb->last_error = 'lookup failed';
$run();
$wpdb->last_error = '';
check($registry->roles === $original && $default === 'content_admin', 'Assigned or uncertain roles must be preserved');

$registry->roles['content_admin']['name'] = 'Other role';
$run();
check((bool) get_role('content_admin') && $default === 'content_admin', 'Preserve unrelated roles');
$registry->roles = $original;
unset($registry->roles['subscriber']);
$run();
check((bool) get_role('content_admin') && $default === 'content_admin', 'Missing fallback must prevent removal');
$registry->roles = $original;
$writable = false;
$run();
check($registry->roles === $original, 'Default change must succeed before removal');
$writable = true;
$assignDuringUpdate = true;
$run();
check($registry->roles === $original && $default === 'subscriber', 'Keep role assigned during default change');
$assignDuringUpdate = false;
$wpdb->result = '0';
$default = 'content_admin';
$run();
$run();
check(!get_role('content_admin'), 'Unused role removed');
check($default === 'subscriber' && get_role('subscriber') === $original['subscriber'], 'Subscriber selected and preserved');

$registry->roles = $original;
$default = 'editor';
$admin = false;
define('WP_CLI', true);
Bootstrapper::run(['platform' => ['_dev-user' => []]]);
$hooks['init'][0]();
check(!get_role('content_admin') && $default === 'editor', 'CLI and legacy alias preserve unrelated defaults');

$registry->roles = $original;
Bootstrapper::run(['platform' => ['sp-content-admin', '_sp-content-admin']]);
$run();
check($registry->roles === $original, 'Active module in another pass prevents removal');
echo "Content Admin cleanup checks passed.\n";
