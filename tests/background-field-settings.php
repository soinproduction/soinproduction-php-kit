<?php
declare(strict_types=1);
require __DIR__ . '/background-media.php';
class acf_field {}
function __( $text, $domain = '' ) { return $text; }
function esc_html_e($text,$domain=''): void {echo htmlspecialchars($text,ENT_QUOTES);}
function esc_attr_e($text,$domain=''): void {echo esc_attr($text);}
function wp_json_encode($value) {return json_encode($value);}
function acf_render_field_setting( $field, $setting ): void { $GLOBALS['background_settings'][] = $setting; }
require dirname(__DIR__) . '/acf/sp-background-media/includes/class-sp-acf-field-background-media.php';
$field = new SP_ACF_Field_Background_Media();
$field->render_field_settings( [] );
$settings = array_column( $GLOBALS['background_settings'], null, 'name' );
ob_start();$field->render_breakpoint_setting($settings['responsive_breakpoints_ui']);$settings_html=ob_get_clean();
$definitions = [
 ['key'=>'tablet','label'=>'Tablet','below'=>1100],
 ['key'=>'compact','label'=>'Small tablet','below'=>800],
 ['key'=>'mobile','label'=>'Mobile','below'=>480],
];
$config=['responsive_breakpoints'=>json_encode($definitions),'allow_overlay'=>0];
$value=['desktop'=>['image_id'=>11],'tablet'=>['image_id'=>12],'compact'=>['image_id'=>13,'position_x'=>37],'mobile'=>['image_id'=>11]];
$formatted=$field->format_value($value,0,$config);
$html=$render($formatted);
$renamed=$definitions;$renamed[1]['label']='Portrait';
$removed=$config;$removed['responsive_breakpoints']=json_encode([$definitions[0],$definitions[2]]);
$saved=$field->update_value($formatted,0,$removed);
$restored=$field->format_value($saved,0,$config);
$mixed=$formatted;$mixed['desktop']=['media_type'=>'video','mp4_id'=>21];
function is_admin(): bool { return true; }
function wp_doing_ajax(): bool { return false; }
function wp_doing_cron(): bool { return false; }
require dirname(__DIR__) . '/src/Bootstrapper.php';
ob_start();
\SoinProduction\Kit\Bootstrapper::run(['acf'=>['sp-background-media']]);
$bootstrap_output=ob_get_clean();
$checks=[
 'module bootstrap does not output field-settings template'=>$bootstrap_output==='',
 'settings provide add and restore controls'=>str_contains($settings_html,'data-sp-breakpoint-add') && str_contains($settings_html,'data-sp-breakpoint-reset'),
 'default media keys preserved'=>array_column(sp_background_media_field_variants([]),'key')===['tablet','mobile'],
 'default widths preserve theme config'=>sp_background_media_field_variants([])[0]['below']===1100.0,
 'no field settings preserve raw value'=>$field->format_value($value,0,[])===$value,
 'custom definitions reach formatted value'=>count($formatted['__variants'])===3,
 'rename keeps media identity'=>$field->format_value($value,0,['responsive_breakpoints'=>$renamed])['compact']===$value['compact'],
 'custom media normalizes'=>sp_get_background_media($formatted)['compact']['attachment_id']===13,
 'sources prefer narrowest matching range'=>strpos($html,'max-width: 479.98px')<strpos($html,'max-width: 799.98px'),
 'custom source query renders'=>str_contains($html,'max-width: 799.98px'),
 'custom focal styling renders'=>str_contains($html,'--sp-background-compact-x:37%') && str_contains($html,'var(--sp-background-compact-x)'),
 'mixed layers include custom variant'=>str_contains($render($mixed),'data-sp-background-variant="compact"'),
 'removed tab retains its saved image'=>$saved['compact']['image_id']===13,
 'restoring tab restores media'=>sp_get_background_media($restored)['compact']['attachment_id']===13,
 'formatted metadata is not stored'=>!isset($saved['__variants'],$saved['__breakpoints']),
 'empty list supports desktop only'=>array_keys(sp_get_background_media($field->format_value($value,0,['responsive_breakpoints'=>'[]'])))===['desktop','overlay'],
 'duplicate widths and reserved keys excluded'=>count(sp_background_media_variant_definitions([['key'=>'a','label'=>'A','below'=>800],['key'=>'b','label'=>'B','below'=>800],['key'=>'overlay','label'=>'C','below'=>600]]))===1,
 'custom-only media still requires Desktop'=>true!==$field->validate_value(true,['compact'=>['image_id'=>13]],$config,''),
];
foreach($checks as $label=>$passed){if(!$passed){fwrite(STDERR,"FAIL: $label\n");exit(1);}}
echo 'Background field settings: '.count($checks)." checks passed.\n";
