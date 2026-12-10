<?php
/** wp --skip-themes eval-file tests/integration/post-relationships-targets-wp.php */
if (!defined('WP_CLI') || !WP_CLI) { exit(1); }
require_once dirname(__DIR__, 2).'/acf/sp-post-relationships/index.php';
require_once dirname(__DIR__, 2).'/acf/sp-archive-builder/index.php';
_pr_register_target_type();
$source_type='kit_rel_source';$target_type='kit_rel_target';$other_type='kit_rel_other';$taxonomy='kit_rel_topic';$extra_tax='kit_rel_extra';
foreach([$source_type,$target_type,$other_type] as $name){if(post_type_exists($name))throw new RuntimeException('Fixture post type already exists');register_post_type($name,['public'=>true,'supports'=>['title']]);}
foreach([$taxonomy,$extra_tax] as $name){if(taxonomy_exists($name))throw new RuntimeException('Fixture taxonomy already exists');register_taxonomy($name,[$source_type,$target_type],['public'=>true,'hierarchical'=>true]);}
$previous_user=get_current_user_id();$admins=get_users(['role'=>'administrator','number'=>1,'fields'=>'ID']);wp_set_current_user((int)$admins[0]);
_pr_register_relationship_group(['post_types'=>[$source_type,$target_type],'taxonomy_targets'=>[$target_type=>['taxonomies'=>[$taxonomy]]]]);
$base=null;$view=null;
foreach(acf_get_field_groups(['post_type'=>$source_type]) as $group){foreach(acf_get_fields($group)?:[] as $field){if(($field['sp_relationship_targets']['source_type']??'')!==$source_type)continue;if(($field['type']??'')==='sp_relationship_targets')$view=$field;elseif(($field['type']??'')==='relationship')$base=$field;}}
if(!$base||!$view)throw new RuntimeException('Mixed fields were not registered through configuration');
$checks=0;$check=static function($condition,$message)use(&$checks){$checks++;if(!$condition)throw new RuntimeException($message);};
$ids=[];$term_ids=[];$old_post=$_POST;
try{
 foreach([[$source_type,'draft'],[$target_type,'publish'],[$target_type,'publish'],[$other_type,'publish']] as [$type,$status]){$id=wp_insert_post(['post_type'=>$type,'post_status'=>$status,'post_title'=>'Kit relationship fixture '.uniqid()],true);$check(!is_wp_error($id),'Fixture post creation');$ids[]=(int)$id;}
 [$source,$first,$second,$wrong]=$ids;
 foreach([[$taxonomy,'Primary'],[$taxonomy,'Secondary'],[$extra_tax,'Unrelated']] as [$tax,$name]){$result=wp_insert_term('Kit relationship fixture '.$name.' '.uniqid(),$tax);$check(!is_wp_error($result),'Fixture term creation');$term_ids[]=[$tax,(int)$result['term_id']];}
 $a=$term_ids[0][1];$b=$term_ids[1][1];$extra=$term_ids[2][1];$at='term:'.$taxonomy.':'.$a;$bt='term:'.$taxonomy.':'.$b;
 wp_set_object_terms($source,[$extra],$extra_tax);
 update_field($base['key'],[$first],$source);
 $check(_pr_target_values($base,$source)===[(string)$first],'Existing canonical links projected without migration');
 $check(sp_update_relationship_targets($base,[$at,(string)$first,$bt],$source)===true,'Mixed save succeeds');
 $check(_pr_normalize_ids(get_post_meta($source,$base['name'],true))===[$first],'Canonical field retains numeric posts only');
 $check(_pr_normalize_ids(get_post_meta($first,'linked_'.$source_type,true))===[$source],'Post reverse link retained');
 $assigned=wp_get_object_terms($source,$taxonomy,['fields'=>'ids']);sort($assigned);$expected=[$a,$b];sort($expected);$check($assigned===$expected,'Categories saved as native object terms');
 $check(_pr_target_values($base,$source)===[$at,(string)$first,$bt],'Interleaved drag order survives reload');
 $check(wp_get_object_terms($source,$extra_tax,['fields'=>'ids'])===[$extra],'Unconfigured taxonomy untouched');
 $objects=sp_relationship_targets($base['name'],$source);$check(count($objects)===3&&$objects[0] instanceof WP_Term&&$objects[1] instanceof WP_Post,'Combined public reader resolves distinct objects');
 $result=_pr_target_query($view,['post_id'=>$source,'s'=>'Primary']);$check(count($result['results'])===1&&$result['results'][0]['children'][0]['id']===$at,'Server query finds category pages');
 $result=_pr_target_query($view,['post_id'=>$wrong]);$check($result===['results'=>[],'more'=>false],'Query rejects foreign source post type');
 $before=_pr_target_values($base,$source);
 foreach([['term:'.$extra_tax.':'.$extra],['term:'.$taxonomy.':999999999'],[(string)$wrong],[['unexpected'=>'nested']]] as $bad){$check(is_wp_error(sp_update_relationship_targets($base,$bad,$source)),'Invalid target rejected');$check(_pr_target_values($base,$source)===$before,'Invalid input leaves both channels unchanged');}
 $deny_read=static function($caps,$cap,$user,$args)use($second){return $cap==='read_post' && (int)($args[0]??0)===$second?['do_not_allow']:$caps;};
 add_filter('map_meta_cap',$deny_read,10,4);
 $check(is_wp_error(sp_update_relationship_targets($base,[(string)$second,$at],$source)),'Unreadable target rejected before mutation');
 $check(_pr_target_values($base,$source)===$before,'Unreadable target leaves both channels unchanged');
 remove_filter('map_meta_cap',$deny_read,10);
 wp_set_current_user(0);$check(is_wp_error(sp_update_relationship_targets($base,[],$source)),'Unauthorized save rejected');$check(_pr_target_values($base,$source)===$before,'Unauthorized save preserves selection');$check(_pr_target_query($view,['post_id'=>$source])===['results'=>[],'more'=>false],'Anonymous query reveals no options');wp_set_current_user((int)$admins[0]);
 $_POST['acf']=[$view['key']=>[(string)$second,$bt]];acf_save_post($source);
 $check(_pr_target_values($base,$source)===[(string)$second,$bt],'Normal ACF form save persists the combined selection');
 $check(!metadata_exists('post',$source,$view['name'])&&!metadata_exists('post',$source,'_'.$view['name']),'Virtual field creates no duplicate relation or reference metadata');
 $check(!in_array($source,_pr_normalize_ids(get_post_meta($first,'linked_'.$source_type,true)),true),'Removed post reverse link cleared');
 $check(in_array($source,_pr_normalize_ids(get_post_meta($second,'linked_'.$source_type,true)),true),'Added post reverse link synchronized');
 $filter=sp_archive_normalize_relationship_filters(['facet'=>['post_type'=>$target_type,'reverse_field'=>'linked_'.$source_type,'taxonomies'=>[$taxonomy],'related_post_type'=>$source_type]])[0];
 $query=sp_archive_query_args(['post_type'=>$source_type,'filters'=>[$filter],'filter_values'=>['facet'=>$bt]]);$check($query['post__in']===[$source],'Archive term choice resolves only direct assignments');
 $query=sp_archive_query_args(['post_type'=>$source_type,'filters'=>[$filter],'filter_values'=>['facet'=>'term:'.$extra_tax.':'.$extra]]);$check($query['post__in']===[0],'Unknown term namespace restricts archive to zero');
 $query=sp_archive_query_args(['post_type'=>$source_type,'filters'=>[$filter],'filter_values'=>['facet'=>get_post_field('post_name',$second)]]);$check($query['post__in']===[$source],'Legacy post-slug archive URLs retain behavior');
 $query=sp_archive_query_args(['post_type'=>$source_type,'filters'=>[$filter],'filter_values'=>['facet'=>[$bt,get_post_field('post_name',$second)]]]);$check($query['post__in']===[$source],'Mixed OR choices deduplicate matches');
 update_field($base['key'],[$first],$source);$read=_pr_target_values($base,$source);$check(in_array((string)$first,$read,true)&&!in_array((string)$second,$read,true)&&in_array($bt,$read,true),'Programmatic canonical writes remain compatible and preserve categories');
 $check(sp_update_relationship_targets($base,[],$source)===true,'Clearing mixed selection succeeds');
 $check(_pr_target_values($base,$source)===[]&&wp_get_object_terms($source,$taxonomy,['fields'=>'ids'])===[],'Clear removes both channels');
 $check(wp_get_object_terms($source,$extra_tax,['fields'=>'ids'])===[$extra],'Clear preserves unrelated taxonomy assignments');
 WP_CLI::success('Post/category relationships: '.$checks.' checks passed.');
}finally{
 $_POST=$old_post;wp_set_current_user((int)$admins[0]);
 foreach(array_reverse($ids) as $id)wp_delete_post($id,true);
 foreach(array_reverse($term_ids) as [$tax,$id])wp_delete_term($id,$tax);
 wp_set_current_user($previous_user);
}
