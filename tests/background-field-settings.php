<?php
declare(strict_types=1);
require __DIR__ . '/background-media.php';
class acf_field {}
function __( $text, $domain = '' ) { return $text; }
function acf_render_field_setting( $field, $setting ): void { $GLOBALS['background_settings'][] = $setting; }
require dirname(__DIR__) . '/acf/sp-background-media/includes/class-sp-acf-field-background-media.php';
$field = new SP_ACF_Field_Background_Media();
$field->render_field_settings( [] );
$settings = array_column( $GLOBALS['background_settings'], null, 'name' );
$value = [ 'desktop' => [ 'image_id' => 11 ] ];
$formatted = $field->format_value( $value, 0, [ 'breakpoint_tablet' => 'mobile' ] );
$checks = [
    'field settings expose both boundaries' => isset($settings['breakpoint_tablet'], $settings['breakpoint_mobile']),
    'choices include theme default and named options' => isset($settings['breakpoint_tablet']['choices'][''], $settings['breakpoint_tablet']['choices']['tablet']),
    'unconfigured field preserves value' => $field->format_value($value, 0, []) === $value,
    'named field option resolves to pixels' => $formatted['__breakpoints']['tablet'] === 576.0,
    'unknown option falls back without metadata' => $field->format_value($value, 0, ['breakpoint_tablet'=>'missing']) === $value,
    'stale metadata does not override field definition' => $field->format_value($formatted, 0, []) === $value,
    'renderer consumes field configuration' => str_contains($render($formatted), 'max-width:575.98px'),
    'explicit render option remains highest priority' => str_contains($render($formatted, ['breakpoints'=>['tablet'=>800]]), 'max-width:799.98px'),
];
foreach ($checks as $label => $passed) { if (!$passed) {fwrite(STDERR, "FAIL: $label\n");exit(1);} }
echo 'Background field settings: '.count($checks)." checks passed.\n";
