<?php
/** Optional, reusable form-gated links and Universal Media. */
if (!defined('ABSPATH')) exit;

function sp_content_access_config(): array {
    return array_merge(['modal_post_type' => '', 'modal_form_field' => '', 'modal_id_prefix' => '', 'days' => 30],
        \SoinProduction\Kit\Bootstrapper::moduleConfig('plugins', 'sp-content-access') ?? []);
}
function sp_content_access_modals(): array {
    $config = sp_content_access_config();
    $items = [];
    if ($config['modal_post_type'] && $config['modal_form_field']) {
        foreach (get_posts(['post_type' => $config['modal_post_type'], 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $post) {
            $form = absint(function_exists('get_field') ? get_field($config['modal_form_field'], $post->ID) : get_post_meta($post->ID, $config['modal_form_field'], true));
            if (!$form || get_post_type($form) !== 'wpcf7_contact_form' || get_post_status($form) !== 'publish') continue;
            $items[$post->ID] = ['id' => $post->ID, 'title' => $post->post_title, 'selector' => $config['modal_id_prefix'] . $post->post_name, 'form' => $form];
        }
    }
    return (array) apply_filters('sp_content_access_modals', $items);
}
function sp_content_access_modal(int $id): ?array { return sp_content_access_modals()[$id] ?? null; }
function sp_content_access_clean($value): array {
    $value = is_array($value) ? $value : [];
    return ['enabled' => !empty($value['enabled']) ? 1 : 0, 'modal_id' => absint($value['modal_id'] ?? 0)];
}
function sp_content_access_url($url): string {
    if (!is_string($url) || $url === '' || str_starts_with($url, '#')) return '';
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) $url = home_url($url);
    $url = esc_url_raw($url, ['http', 'https']);
    return in_array(wp_parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) ? $url : '';
}
function sp_content_access_key(array $payload): string {
    $resource = $payload['resource'] ?? [];
    if (($payload['kind'] ?? '') === 'media') {
        $value = $resource['value'] ?? []; $value = $value['desktop'] ?? $value;
        $resource = ['source' => $value['source'] ?? '', 'attachment_id' => $value['attachment_id'] ?? 0, 'url' => $value['url'] ?? ''];
    }
    return substr(hash('sha256', wp_json_encode([$payload['kind'] ?? '', $resource, $payload['form'] ?? 0, $payload['modal'] ?? 0])), 0, 32);
}
function sp_content_access_seal(array $payload): string {
    if (!function_exists('openssl_encrypt')) return '';
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt(wp_json_encode($payload), 'aes-256-gcm', hash('sha256', wp_salt('auth'), true), OPENSSL_RAW_DATA, $iv, $tag, 'sp-content-access-v1');
    return $cipher === false ? '' : rtrim(strtr(base64_encode($iv . $tag . $cipher), '+/', '-_'), '=');
}
function sp_content_access_open($token): ?array {
    if (!is_string($token) || strlen($token) > 100000 || !function_exists('openssl_decrypt')) return null;
    $bytes = base64_decode(strtr($token, '-_', '+/'), true);
    if ($bytes === false || strlen($bytes) < 29) return null;
    $plain = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', hash('sha256', wp_salt('auth'), true), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), 'sp-content-access-v1');
    $payload = $plain === false ? null : json_decode($plain, true);
    if (!is_array($payload) || !in_array($payload['kind'] ?? '', ['download', 'media'], true) || !is_array($payload['resource'] ?? null) || ($payload['expires'] ?? 0) < time()) return null;
    return $payload;
}
function sp_content_access_cookie_signature(string $key, int $expires): string { return hash_hmac('sha256', $key . '|' . $expires, wp_salt('auth')); }
function sp_content_access_has_access(array $payload): bool {
    $key = sp_content_access_key($payload);
    $cookie = $_COOKIE['sp_access_' . $key] ?? '';
    if (!is_string($cookie)) return false;
    $parts = explode('.', $cookie);
    return count($parts) === 2 && ctype_digit($parts[0]) && (int)$parts[0] > time()
        && hash_equals(sp_content_access_cookie_signature($key, (int)$parts[0]), $parts[1]);
}
function sp_content_access_payload(string $kind, array $resource, int $modal_id = 0): array {
    $modal = $modal_id ? sp_content_access_modal($modal_id) : null;
    return ['kind' => $kind, 'resource' => $resource, 'modal' => $modal_id, 'form' => $modal['form'] ?? 0,
        'expires' => time() + max(1, min(365, (int)sp_content_access_config()['days'])) * DAY_IN_SECONDS];
}
function sp_content_access_download_url(array $payload, string $token = '', bool $ready = false): string {
    $token = $token ?: sp_content_access_seal($payload);
    $modal = sp_content_access_modal((int)($payload['modal'] ?? 0));
    return add_query_arg(['action' => 'sp_content_download', 'token' => $token, 'modal' => $ready || sp_content_access_has_access($payload) ? '' : ($modal['selector'] ?? '')], admin_url('admin-post.php'));
}
function sp_content_access_request($submission): ?array {
    $payload = sp_content_access_open($submission->get_posted_data('sp_access_token'));
    if (!$payload) return null;
    $modal = sp_content_access_modal((int)($payload['modal'] ?? 0));
    return $modal && (int)$modal['form'] === (int)$payload['form'] && (int)$payload['form'] === (int)$submission->get_contact_form()->id() ? $payload : null;
}
function sp_content_access_form_has_request(int $form): bool {
    $submission = class_exists('WPCF7_Submission') ? WPCF7_Submission::get_instance() : null;
    return $submission && (int)$submission->get_contact_form()->id() === $form && sp_content_access_request($submission) !== null;
}
add_filter('wpcf7_validate', static function($result) {
    $submission = WPCF7_Submission::get_instance();
    if (!$submission || !$submission->get_posted_data('sp_access_token') || sp_content_access_request($submission)) return $result;
    foreach ($submission->get_contact_form()->scan_form_tags() as $tag) {
        if ($tag->name && $tag->basetype !== 'hidden') { $result->invalidate($tag, __('Please reopen the form and try again.', 'sp-content-access')); break; }
    }
    return $result;
}, 25);
add_filter('wpcf7_submission_result', static function(array $result, $submission): array {
    if (($result['status'] ?? '') !== 'mail_sent' || !($payload = sp_content_access_request($submission))) return $result;
    $expires = time() + max(1, min(365, (int)sp_content_access_config()['days'])) * DAY_IN_SECONDS;
    $key = sp_content_access_key($payload);
    setcookie('sp_access_' . $key, $expires . '.' . sp_content_access_cookie_signature($key, $expires), ['expires' => $expires, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    $response = ['kind' => $payload['kind'], 'request' => $submission->get_posted_data('sp_access_token')];
    if ($payload['kind'] === 'download') $response['download'] = sp_content_access_download_url($payload, $response['request'], true);
    else {
        ob_start(); display_universal_media($payload['resource']['value'], $payload['resource']['args'] ?? []); $response['html'] = ob_get_clean();
    }
    $result['sp_content_access'] = $response;
    return $result;
}, 30, 2);
function sp_content_access_download_request(): void {
    $payload = sp_content_access_open($_GET['token'] ?? '');
    $modal = $payload ? sp_content_access_modal((int)($payload['modal'] ?? 0)) : null;
    if (!$payload || $payload['kind'] !== 'download' || (!empty($payload['modal']) && (!$modal || (int)$modal['form'] !== (int)$payload['form'] || !sp_content_access_has_access($payload)))) wp_die('Please complete the form to download this file.', '', ['response' => 403]);
    $url = sp_content_access_url($payload['resource']['url'] ?? '');
    if (!$url) wp_die('File unavailable.', '', ['response' => 404]);
    $attachment = attachment_url_to_postid($url);
    $file = $attachment ? get_attached_file($attachment) : false;
    $temporary = false;
    $name = sanitize_file_name(rawurldecode(basename((string)wp_parse_url($url, PHP_URL_PATH)))) ?: 'download';
    if (!$file || !is_file($file)) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = wp_tempnam($name);
        if (!$file) wp_die('Download unavailable.', '', ['response' => 503]);
        $temporary = true;
        $limit = max(1, (int)apply_filters('sp_content_access_download_limit', 100 * MB_IN_BYTES));
        $response = wp_safe_remote_get($url, ['timeout' => 40, 'stream' => true, 'filename' => $file, 'limit_response_size' => $limit]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 || filesize($file) >= $limit) {
            wp_delete_file($file); wp_die('Download unavailable. Please try again.', '', ['response' => 503]);
        }
    }
    nocache_headers();
    header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $name . '"'); header('Content-Length: ' . filesize($file));
    readfile($file); if ($temporary) wp_delete_file($file); exit;
}
add_action('admin_post_sp_content_download', 'sp_content_access_download_request');
add_action('admin_post_nopriv_sp_content_download', 'sp_content_access_download_request');
add_action('template_redirect', static function(): void {
    foreach (array_keys($_COOKIE) as $name) if (str_starts_with($name, 'sp_access_')) { if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true); nocache_headers(); break; }
});
function sp_content_access_link_url(string $url, int $modal): string {
    $url = sp_content_access_url($url);
    return $url ? sp_content_access_download_url(sp_content_access_payload('download', ['url' => $url], $modal)) : '';
}
add_filter('acf/update_value/type=link', static function($value) {
    if (!is_array($value)) return $value;
    if (array_key_exists('_sp_download', $value)) {
        $value['_sp_download'] = !empty($value['_sp_download']) ? 1 : 0;
        $value['_sp_modal'] = absint($value['_sp_modal'] ?? 0);
    }
    return $value;
}, 20);
add_filter('acf/format_value/type=link', static function($value, $post_id, $field) {
    if (is_admin()) return $value;
    $raw = is_array($value) ? $value : acf_get_value($post_id, $field);
    if (!is_array($raw) || empty($raw['_sp_download']) || empty($raw['url'])) return $value;
    $url = sp_content_access_link_url($raw['url'], absint($raw['_sp_modal'] ?? 0));
    if (!$url) return $value;
    if (is_array($value)) { $value['url'] = $url; $value['target'] = ''; return $value; }
    return $url;
}, 30, 3);
function sp_content_access_content(string $html): string {
    if (is_admin() || !class_exists('WP_HTML_Tag_Processor') || !str_contains($html, 'data-sp-download')) return $html;
    $tags = new WP_HTML_Tag_Processor($html);
    while ($tags->next_tag('A')) {
        if ($tags->get_attribute('data-sp-download') !== '1') continue;
        $href = (string)$tags->get_attribute('href');
        if (str_contains($href, 'action=sp_content_download')) continue;
        $url = sp_content_access_link_url($href, absint($tags->get_attribute('data-sp-modal')));
        if ($url) { $tags->set_attribute('href', $url); $tags->remove_attribute('target'); }
    }
    return $tags->get_updated_html();
}
add_filter('the_content', 'sp_content_access_content', 25);
add_filter('acf_the_content', 'sp_content_access_content', 25);
function sp_content_access_render_media_controls(array $field): void {
    if (empty($field['allow_form_gate'])) return;
    $access = sp_content_access_clean($field['value']['access'] ?? []);
    $name = $field['name'] . '[access]';
    $id = wp_unique_id('sp-access-');
    echo '<div class="sp-content-access-controls"><div class="sp-access-fields"><div class="sp-access-mode"><span class="sp-access-caption" id="' . esc_attr($id) . '">' . esc_html__('Access', 'sp-content-access') . '</span>';
    echo '<input type="hidden" name="' . esc_attr($name . '[enabled]') . '" value="0"><label class="sp-access-fallback"><input type="checkbox" data-sp-access-enabled name="' . esc_attr($name . '[enabled]') . '" value="1"' . checked($access['enabled'], 1, false) . '> ' . esc_html__('Require form before playback', 'sp-content-access') . '</label>';
    echo '<div class="sp-access-segments" role="group" aria-labelledby="' . esc_attr($id) . '" hidden><button type="button" data-sp-access-state="0">' . esc_html__('Public', 'sp-content-access') . '</button><button type="button" data-sp-access-state="1">' . esc_html__('Form required', 'sp-content-access') . '</button></div></div>';
    echo '<div class="sp-access-choice" data-sp-access-choice' . (!$access['enabled'] ? ' hidden' : '') . '><span class="sp-access-caption">' . esc_html__('Form modal', 'sp-content-access') . '</span><select name="' . esc_attr($name . '[modal_id]') . '"><option value="0">' . esc_html__('Select a modal', 'sp-content-access') . '</option>';
    foreach (sp_content_access_modals() as $modal) echo '<option value="' . esc_attr($modal['id']) . '"' . selected($access['modal_id'], $modal['id'], false) . '>' . esc_html($modal['title']) . '</option>';
    $gated = __('Visitors complete this form before watching the video.', 'sp-content-access');
    $public = __('The video is available without a form.', 'sp-content-access');
    echo '</select></div></div><p class="sp-access-help" data-gated="' . esc_attr($gated) . '" data-public="' . esc_attr($public) . '">' . esc_html($access['enabled'] ? $gated : $public) . '</p></div>';
}
function sp_content_access_media_gate($value, array $args): bool {
    if (!is_array($value) || empty($value['access']['enabled'])) return false;
    $media = sp_get_universal_media($value);
    if (!$media || ($media['media_type'] ?? '') === 'image') return false;
    $modal_id = absint($value['access']['modal_id'] ?? 0);
    $modal = sp_content_access_modal($modal_id);
    $unlocked = $value; unset($unlocked['access']);
    $payload = sp_content_access_payload('media', ['value' => $unlocked, 'args' => $args], $modal_id);
    if ($modal && sp_content_access_has_access($payload)) return false;
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    $token = $modal ? sp_content_access_seal($payload) : '';
    echo '<div class="sp-content-access-media" data-sp-access-player>';
    $poster = absint($args['poster_id'] ?? $value['poster_id'] ?? 0);
    if ($poster) echo wp_get_attachment_image($poster, 'large', false, ['alt' => '', 'class' => 'sp-content-access-media__poster']);
    if ($token) echo '<button type="button" class="main-button main-button--red" data-sp-access-token="' . esc_attr($token) . '" data-sp-access-modal="' . esc_attr($modal['selector']) . '" aria-haspopup="dialog">' . esc_html($args['button_text'] ?? __('Watch Now', 'sp-content-access')) . '</button>';
    else echo '<p>' . esc_html__('Access is temporarily unavailable.', 'sp-content-access') . '</p>';
    echo '<p data-sp-access-status role="status"></p></div>';
    return true;
}
add_filter('acf/rest/format_value_for_rest/type=sp_universal_media', static function($value, $post_id, $field, $raw) {
    if (is_array($raw) && !empty($raw['access']['enabled']) && !current_user_can('edit_post', $post_id)) return ['access' => sp_content_access_clean($raw['access'])];
    return $value;
}, 30, 4);
add_action('admin_enqueue_scripts', static function(): void {
    $path = __DIR__ . '/admin.js';
    wp_enqueue_script('sp-content-access-admin', \SoinProduction\Kit\Bootstrapper::pathToUrl($path), ['jquery', 'wplink'], (string)filemtime($path), true);
    wp_localize_script('sp-content-access-admin', 'SP_CONTENT_ACCESS', ['modals' => array_values(sp_content_access_modals())]);
    wp_enqueue_style('sp-content-access-admin', \SoinProduction\Kit\Bootstrapper::pathToUrl(__DIR__ . '/admin.css'), [], (string)filemtime(__DIR__ . '/admin.css'));
});
add_action('wp_enqueue_scripts', static function(): void {
    wp_enqueue_script('sp-content-access', \SoinProduction\Kit\Bootstrapper::pathToUrl(__DIR__ . '/frontend.js'), [], (string)filemtime(__DIR__ . '/frontend.js'), true);
    wp_enqueue_style('sp-content-access', \SoinProduction\Kit\Bootstrapper::pathToUrl(__DIR__ . '/frontend.css'), [], (string)filemtime(__DIR__ . '/frontend.css'));
});
add_action('acf/render_field/type=link', static function(array $field): void {
    $raw = is_array($field['value']) ? $field['value'] : [];
    foreach (['_sp_download', '_sp_modal'] as $key) if (!array_key_exists($key, $raw)) echo '<input type="hidden" name="' . esc_attr($field['name'] . '[' . $key . ']') . '" value="0" data-sp-link-extra="' . esc_attr($key) . '">';
});
