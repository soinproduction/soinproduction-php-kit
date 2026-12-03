<?php
/** Optional, portable presentation settings for Universal Media. */
if (!defined('ABSPATH')) exit;

function sp_universal_media_ratio($value): string {
    if (!is_string($value) && !is_numeric($value)) return 'default';
    if (!preg_match('/^\s*(\d+(?:\.\d+)?)\s*[:\/]\s*(\d+(?:\.\d+)?)\s*$/D', (string)$value, $parts)) return 'default';
    $width = (float)$parts[1]; $height = (float)$parts[2];
    if (!is_finite($width) || !is_finite($height) || $width <= 0 || $height <= 0 || $width > 1000000 || $height > 1000000) return 'default';
    $number = static fn($n) => rtrim(rtrim(number_format($n, 6, '.', ''), '0'), '.');
    if ((float)$number($width) <= 0 || (float)$number($height) <= 0) return 'default';
    return $number($width) . ':' . $number($height);
}

function sp_universal_media_ratio_choices($configured = null): array {
    $choices = ['default' => __('Default', 'acf')];
    if ($configured === null) $configured = "1:1\n4:3\n3:2\n16:9\n3:4";
    if (is_string($configured)) {
        foreach (preg_split('/\R/', $configured) as $line) {
            if (!preg_match('/^\s*(\d+(?:\.\d+)?\s*[:\/]\s*\d+(?:\.\d+)?)(?:\s*:\s*(.*))?\s*$/D', $line, $parts)) continue;
            $ratio = sp_universal_media_ratio($parts[1]);
            if ($ratio !== 'default') $choices[$ratio] = sanitize_text_field(trim($parts[2] ?? '')) ?: $ratio;
        }
    } elseif (is_array($configured)) {
        foreach ($configured as $key => $label) {
            if (!is_string($label) && !is_numeric($label)) continue;
            $ratio = sp_universal_media_ratio(is_int($key) ? $label : $key);
            if ($ratio !== 'default') $choices[$ratio] = is_int($key) ? $ratio : (sanitize_text_field((string)$label) ?: $ratio);
        }
    }
    return $choices;
}

function sp_universal_media_presentation($value): array {
    $value = is_array($value) ? $value : [];
    $coordinate = static function($number): float {
        return is_numeric($number) && is_finite((float)$number) ? max(0, min(100, (float)$number)) : 50;
    };
    return ['aspect_ratio' => sp_universal_media_ratio($value['aspect_ratio'] ?? 'default'), 'position_x' => $coordinate($value['position_x'] ?? 50), 'position_y' => $coordinate($value['position_y'] ?? 50)];
}

function sp_universal_media_has_presentation($value): bool {
    if (!is_array($value) || !isset($value['presentation'])) return false;
    $p = sp_universal_media_presentation($value['presentation']);
    return $p['aspect_ratio'] !== 'default' || $p['position_x'] != 50 || $p['position_y'] != 50;
}

function sp_universal_media_render_presentation_settings(array $field): void {
    $settings_field = $field;
    if (is_array($field['aspect_ratios'] ?? null)) {
        $settings_field['aspect_ratios'] = '';
        foreach (sp_universal_media_ratio_choices($field['aspect_ratios']) as $ratio => $label) {
            if ($ratio !== 'default') $settings_field['aspect_ratios'] .= $ratio . ($label !== $ratio ? ' : ' . $label : '') . "\n";
        }
    }
    foreach (['allow_aspect_ratio' => __('Enable aspect ratios', 'acf'), 'allow_position' => __('Enable positioning', 'acf')] as $name => $label) {
        acf_render_field_setting($settings_field, ['label' => $label, 'name' => $name, 'type' => 'true_false', 'ui' => 1, 'default_value' => 0]);
    }
    acf_render_field_setting($settings_field, ['label' => __('Aspect ratios', 'acf'), 'name' => 'aspect_ratios', 'type' => 'textarea', 'instructions' => __('One width:height per line. Optional label: 21:9 : Cinema. Default is always available.', 'acf'), 'rows' => 6, 'default_value' => "1:1\n4:3\n3:2\n16:9\n3:4", 'conditional_logic' => [[['field' => 'allow_aspect_ratio', 'operator' => '==', 'value' => 1]]]]);
    acf_render_field_setting($settings_field, ['label' => __('Default aspect ratio', 'acf'), 'name' => 'default_aspect_ratio', 'type' => 'select', 'choices' => sp_universal_media_ratio_choices($field['aspect_ratios'] ?? null), 'default_value' => 'default', 'conditional_logic' => [[['field' => 'allow_aspect_ratio', 'operator' => '==', 'value' => 1]]]]);
}

function sp_universal_media_render_presentation_controls(array $field): void {
    $value = is_array($field['value'] ?? null) ? $field['value'] : [];
    $allow_ratio = !empty($field['allow_aspect_ratio']); $allow_position = !empty($field['allow_position']);
    if (!$allow_ratio && !$allow_position && !isset($value['presentation'])) return;
    $p = sp_universal_media_presentation($value['presentation'] ?? ['aspect_ratio' => $allow_ratio ? ($field['default_aspect_ratio'] ?? 'default') : 'default']);
    $choices = sp_universal_media_ratio_choices($field['aspect_ratios'] ?? null);
    // Retain an existing safe value if the field's allowed list has since changed.
    if (!isset($choices[$p['aspect_ratio']])) $choices[$p['aspect_ratio']] = $p['aspect_ratio'];
    $prefix = $field['name'] . '[presentation]';
    echo '<div class="sp-universal-media__presentation" data-sp-media-presentation-controls data-position-enabled="' . ($allow_position ? 'true' : 'false') . '">';
    if ($allow_ratio) {
        echo '<span class="sp-universal-media__label">' . esc_html__('Aspect ratio', 'acf') . '</span><div class="sp-media-ratios" role="group" aria-label="' . esc_attr__('Aspect ratio', 'acf') . '">';
        foreach ($choices as $ratio => $label) {
            echo '<label><input type="radio" name="' . esc_attr($prefix . '[aspect_ratio]') . '" value="' . esc_attr($ratio) . '"' . ($p['aspect_ratio'] === $ratio ? ' checked' : '') . ' data-sp-media-ratio><span>' . esc_html($label) . '</span></label>';
        }
        echo '</div>';
    } else {
        echo '<input type="hidden" name="' . esc_attr($prefix . '[aspect_ratio]') . '" value="' . esc_attr($p['aspect_ratio']) . '" data-sp-media-ratio>';
    }
    foreach (['x', 'y'] as $axis) echo '<input type="hidden" name="' . esc_attr($prefix . '[position_' . $axis . ']') . '" value="' . esc_attr((string)$p['position_' . $axis]) . '" data-sp-media-position="' . esc_attr($axis) . '">';
    if ($allow_position) echo '<div class="sp-media-position-toolbar"><span>' . esc_html__('Click or drag to position. Arrow keys move by 1%.', 'acf') . '</span><button type="button" class="button" data-sp-media-center>' . esc_html__('Center', 'acf') . '</button></div>';
    echo '</div>';
}

function sp_universal_media_presentation_assets(bool $admin = false): void {
    $directory = __DIR__ . '/assets/';
    $uri = class_exists(\SoinProduction\Kit\Bootstrapper::class) ? \SoinProduction\Kit\Bootstrapper::pathToUrl($directory) : '';
    if (!$uri) return;
    $name = $admin ? 'media-presentation-admin' : 'media-presentation';
    wp_enqueue_style('sp-' . $name, $uri . $name . '.css', [], (string)filemtime($directory . $name . '.css'));
    if ($admin) {
        $dependencies = ['jquery'];
        if (wp_script_is('acf-input', 'registered')) $dependencies[] = 'acf-input';
        wp_enqueue_script('sp-' . $name, $uri . $name . '.js', $dependencies, (string)filemtime($directory . $name . '.js'), true);
    }
}
add_action('wp_enqueue_scripts', static function(): void { sp_universal_media_presentation_assets(); }, 20);
add_action('admin_enqueue_scripts', static function(): void { sp_universal_media_presentation_assets(true); }, 20);
