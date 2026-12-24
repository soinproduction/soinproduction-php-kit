<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/wordpress/');

function add_filter(...$args): void
{
}

function add_action(...$args): void
{
    $GLOBALS['actions'][$args[0]] = $args[1];
}

function is_admin(): bool { return $GLOBALS['admin']; }
function current_user_can($cap): bool { return $cap === 'upload_files' && $GLOBALS['can_upload']; }
function wp_script_is($handle, $state): bool { return isset($GLOBALS['scripts'][$handle]); }
function wp_register_style(...$args): void {}
function wp_enqueue_style(...$args): void {}
function wp_add_inline_style(...$args): void {}
function wp_register_script(...$args): void {}
function wp_enqueue_script($handle): void { $GLOBALS['scripts'][$handle] = true; }
function admin_url($path): string { return '/wp-admin/' . $path; }
function wp_create_nonce($action): string { return 'test'; }
function wp_max_upload_size(): int { return 1024; }
function wp_json_encode($data): string { return json_encode($data); }
function wp_add_inline_script($handle, $script): void { $GLOBALS['inline'][$handle][] = $script; }

require_once __DIR__ . '/../plugins/sp-webp-uploads/index.php';

$plugin = SP_Uploads_WebP_Convert::get();
$convertible = new ReflectionMethod($plugin, 'replacement_can_convert_to_webp');
$matches = new ReflectionMethod($plugin, 'replacement_mime_matches_attachment');
$convertible->setAccessible(true);
$matches->setAccessible(true);
$checks = 0;

$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (! $condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert($convertible->invoke($plugin, 'image/webp', 'image/png'), 'PNG must be convertible for a WebP target');
$assert($convertible->invoke($plugin, 'image/webp', 'image/jpeg'), 'JPEG must be convertible for a WebP target');
$assert(! $convertible->invoke($plugin, 'image/webp', 'image/gif'), 'GIF must not be flattened into WebP implicitly');
$assert(! $convertible->invoke($plugin, 'image/png', 'image/jpeg'), 'non-WebP targets must not accept mismatched MIME');
$assert($matches->invoke($plugin, 'image/jpeg', 'image/jpeg'), 'identical MIME must match');
$assert($matches->invoke($plugin, 'image/jpg', 'image/jpeg'), 'legacy image/jpg must match JPEG');
$assert(! $matches->invoke($plugin, 'image/webp', 'image/png'), 'conversion must remain separate from direct MIME matching');

$media = $GLOBALS['actions']['wp_enqueue_media'] ?? null;
$assert(is_callable($media), 'WordPress media frames must register the replacement handler');
$handle = 'sp-webp-replace-admin';
$GLOBALS['admin'] = false;
$GLOBALS['can_upload'] = true;
$media();
$assert(empty($GLOBALS['scripts'][$handle]), 'front-end media must not load admin assets');
$GLOBALS['admin'] = true;
$GLOBALS['can_upload'] = false;
$media();
$assert(empty($GLOBALS['scripts'][$handle]), 'users without upload permissions must not load the handler');
$GLOBALS['can_upload'] = true;
$plugin->admin_assets('post.php');
$media();
$assert(count($GLOBALS['inline'][$handle] ?? []) === 1, 'editor media frame must have the replacement handler');
$plugin->admin_assets('upload.php');
$assert(count($GLOBALS['inline'][$handle]) === 1, 'overlapping media hooks must not bind the handler twice');
unset($GLOBALS['scripts'], $GLOBALS['inline']);
$plugin->admin_assets('upload.php');
$assert(count($GLOBALS['inline'][$handle] ?? []) === 1, 'list mode must work without a media frame');

echo "WebP replace PHP: {$checks} checks passed.\n";
