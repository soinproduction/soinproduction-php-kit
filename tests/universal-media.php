<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/src/Html.php';
function add_action(...$args): void {}
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function esc_html__($text, $domain = '') { return esc_html($text); }
function esc_attr__($text, $domain = '') { return esc_attr($text); }
function esc_html_e($text, $domain = ''): void { echo esc_html($text); }
function esc_attr_e($text, $domain = ''): void { echo esc_attr($text); }
function esc_attr($text) { return htmlspecialchars((string)$text, ENT_QUOTES); }
function esc_html($text) { return esc_attr($text); }
function esc_url($url) { return $url; }
function esc_url_raw($url) { return $url; }
function sanitize_text_field($value) { return strip_tags($value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)); }
function absint($value) { return abs((int)$value); }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, $args); }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_get_attachment_url($id) { return [11 => 'https://example.test/photo.jpg', 12 => 'https://example.test/other.jpg', 21 => 'https://example.test/video.mp4'][$id] ?? ''; }
function get_post_mime_type($id) { return $id === 21 ? 'video/mp4' : 'image/jpeg'; }
function get_post_meta(...$args) { return ''; }
function get_the_title($id) { return 'Media'; }
function wp_get_attachment_image_url($id, $size = '') { return wp_get_attachment_url($id); }
function wp_get_attachment_image_srcset(...$args) { return false; }
function wp_get_attachment_image_sizes(...$args) { return false; }
function wp_get_attachment_image($id, $size, $icon, $attributes) { return '<img src="' . esc_url(wp_get_attachment_url($id)) . '" class="' . esc_attr($attributes['class']) . '">'; }
function wp_unique_id($prefix = '') { static $id = 0; return $prefix . ++$id; }
function acf_register_field_type($class): void {}
class acf_field { public $defaults; public $name; public $label; public $category; public function __construct() { $this->initialize(); } }
require dirname(__DIR__) . '/acf/sp-media/index.php';
$checks = [];
$expect = static function($name, $condition) use (&$checks) { $checks[$name] = (bool)$condition; };
$field = new SP_ACF_Field_Universal_Media();
$expect('new controls are opt-in', $field->defaults['allow_aspect_ratio'] === 0 && $field->defaults['allow_position'] === 0);
$expect('default ratios are portable', array_keys(sp_universal_media_ratio_choices()) === ['default', '1:1', '4:3', '3:2', '16:9', '3:4']);
$expect('custom ratio labels work', sp_universal_media_ratio_choices("21:9 : Cinema\n4/3\n0:2\nnot a ratio") === ['default' => 'Default', '21:9' => 'Cinema', '4:3' => '4:3']);
$expect('programmatic ratio configuration works', sp_universal_media_ratio_choices(['2:1' => 'Wide', '1:1']) === ['default' => 'Default', '2:1' => 'Wide', '1:1' => '1:1']);
foreach (['0:1', '-1:2', '1:0', '1:2;background:red', 'INF:2', [], '1000001:1'] as $invalid) $expect('rejects unsafe ratio ' . json_encode($invalid), sp_universal_media_ratio($invalid) === 'default');
$p = sp_universal_media_presentation(['aspect_ratio' => '16/9', 'position_x' => -12, 'position_y' => 150]);
$expect('ratio and coordinates are sanitized', $p === ['aspect_ratio' => '16:9', 'position_x' => 0.0, 'position_y' => 100.0]);
$legacy = ['source' => 'library', 'attachment_id' => 11, 'display' => 'inline'];
$expect('legacy normalization has no new presentation key', !isset(sp_get_universal_media($legacy)['presentation']));
$expect('legacy field formatting remains unchanged', $field->format_value($legacy, 0, $field->defaults) === $legacy);
$expect('default field formatting does not rewrite saved values', $field->format_value($legacy, 0, array_merge($field->defaults, ['allow_aspect_ratio' => 1])) === $legacy);
$formatted = $field->format_value($legacy, 0, ['allow_aspect_ratio' => 1, 'default_aspect_ratio' => '3:2']);
$expect('explicit field default reaches frontend without a page save', $formatted['presentation']['aspect_ratio'] === '3:2');
$value = $legacy + ['presentation' => ['aspect_ratio' => '21:9', 'position_x' => 27, 'position_y' => 80]];
$clean = $field->update_value($value, 0, $field->defaults);
$expect('save preserves media and new settings', $clean['attachment_id'] === 11 && $clean['presentation']['aspect_ratio'] === '21:9' && $clean['presentation']['position_x'] === 27.0);
$expect('disabled controls preserve previously stored settings', $field->format_value($clean, 0, $field->defaults) === $clean);
$expect('empty responsive media remains empty', $field->update_value(['desktop' => [], 'tablet' => [], 'mobile' => [], 'presentation' => $p], 0, ['responsive' => 1]) === []);
$expect('empty media remains empty', $field->update_value(['presentation' => $p], 0, $field->defaults) === '');
$responsive = ['desktop' => $legacy, 'mobile' => ['source' => 'library', 'attachment_id' => 12], 'presentation' => $value['presentation']];
$r = $field->update_value($responsive, 0, ['responsive' => 1]);
$expect('responsive media keeps one shared presentation', $r['presentation']['aspect_ratio'] === '21:9' && !isset($r['desktop']['presentation']));
$expect('responsive media inheritance is unchanged', sp_universal_media_responsive_variants($r)['tablet']['attachment_id'] === 11 && sp_universal_media_responsive_variants($r)['mobile']['attachment_id'] === 12);
$render = static function($value) { ob_start(); display_universal_media($value); return ob_get_clean(); };
$old = $render($legacy); $html = $render($value);
$expect('legacy renderer does not add wrappers', strpos($old, 'sp-universal-media-frame') === false);
$expect('opt-in renderer includes sanitized ratio and position', strpos($html, '--sp-media-ratio:21 / 9;') !== false && strpos($html, '--sp-media-x:27%;') !== false);
$expect('opt-in renderer keeps the image', strpos($html, 'photo.jpg') !== false);
$expect('default centered settings preserve legacy markup', $render($legacy + ['presentation' => []]) === $old);
$expect('position-only settings add the inherited frame', strpos($render($legacy + ['presentation' => ['position_x' => 10]]), 'sp-universal-media-frame--position') !== false);
$expect('responsive output has a single shared wrapper', substr_count($render($responsive), 'class="sp-universal-media-frame ') === 1);
$expect('invalid media does not render an empty frame', $render(['attachment_id' => 0, 'presentation' => ['aspect_ratio' => '1:1']]) === '');
foreach (['inline', 'fancybox', 'background'] as $display) {
    $image = $value; $image['display'] = $display;
    $video = $image; $video['attachment_id'] = 21;
    $embed = ['source' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=abc123456', 'display' => $display, 'poster_id' => 11, 'presentation' => $p];
    foreach (['image' => $image, 'video' => $video, 'embed' => $embed] as $kind => $fixture) $expect($display . ' ' . $kind . ' renders with presentation', strpos($render($fixture), 'sp-universal-media-frame--ratio') !== false);
}
$failed = array_keys(array_filter($checks, static fn($passed) => !$passed));
if ($failed) { fwrite(STDERR, implode("\n", $failed) . "\n"); exit(1); }
echo 'Universal Media: ' . count($checks) . " checks passed.\n";
