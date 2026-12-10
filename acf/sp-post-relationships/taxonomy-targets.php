<?php
/** Opt-in editing view over existing post relationships and native term assignments. */
if (!defined('ABSPATH')) { exit; }

function _pr_target_fields(array $base, string $source_type, array $options): array
{
    $taxonomies = array_values(array_unique(array_filter((array) ($options['taxonomies'] ?? []), static function ($name) use ($base, $source_type) {
        return is_string($name) && taxonomy_exists($name)
            && is_object_in_taxonomy($base['post_type'][0], $name) && is_object_in_taxonomy($source_type, $name);
    })));
    if (!$taxonomies) { return [$base]; }
    $base['sp_relationship_targets'] = ['source_type'=>$source_type, 'taxonomies'=>$taxonomies] + array_intersect_key($options, array_flip(['term_group_label','term_item_label','post_group_label','post_item_label']));
    $base['sp_archive_relationship']['taxonomies'] = $taxonomies;
    $base['sp_archive_relationship']['related_post_type'] = $source_type;
    $GLOBALS['sp_relationship_target_fields'][$source_type][$base['name']] = $base;
    $GLOBALS['sp_relationship_target_fields'][$source_type][$base['key']] = $base;
    $view = $base;
    $view['key'] .= '_targets';
    $view['name'] .= '__targets';
    $view['type'] = 'sp_relationship_targets';
    $view['sp_relationship_base_key'] = $base['key'];
    unset($view['sp_archive_relationship']);
    add_filter('acf/prepare_field/key='.$base['key'], '__return_false');
    add_filter('acf/load_value/key='.$view['key'], static function ($value, $post_id) use ($base) {
        return _pr_target_values($base, (int) $post_id);
    }, 10, 2);
    add_filter('acf/pre_update_value', static function ($check, $value, $post_id, $field) use ($base, $view) {
        if ($check !== null || ($field['key'] ?? '') !== $view['key']) { return $check; }
        // This view never replaces the numeric canonical relationship or stores a second copy.
        sp_update_relationship_targets($base, $value, (int) $post_id);
        return true;
    }, 10, 4);
    return [$base, $view];
}

function _pr_target_config($selector, int $post_id): ?array
{
    if (is_array($selector)) { return !empty($selector['sp_relationship_targets']) ? $selector : null; }
    return $GLOBALS['sp_relationship_target_fields'][get_post_type($post_id)][$selector] ?? null;
}

function _pr_target_order_key(array $base): string { return '_sp_pr_order_'.md5($base['key']); }

function _pr_target_values(array $base, int $post_id): array
{
    if (!$post_id || get_post_type($post_id) !== $base['sp_relationship_targets']['source_type']) { return []; }
    $values = array_map('strval', _pr_normalize_ids(get_post_meta($post_id, $base['name'], true)));
    $terms = wp_get_object_terms($post_id, $base['sp_relationship_targets']['taxonomies']);
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) { $values[] = 'term:'.$term->taxonomy.':'.$term->term_id; }
    }
    $order = get_post_meta($post_id, _pr_target_order_key($base), true);
    $order = array_filter(is_array($order) ? $order : [], 'is_string');
    return array_values(array_unique(array_merge(array_intersect($order, $values), $values)));
}

/** Frontend objects; the original get_field() continues returning numeric post IDs only. */
function sp_relationship_targets($selector, int $post_id): array
{
    $base = _pr_target_config($selector, $post_id);
    if (!$base) { return []; }
    $objects = [];
    foreach (_pr_target_values($base, $post_id) as $value) {
        $object = _pr_target_object($value, $base);
        if ($object instanceof WP_Term || ($object instanceof WP_Post && $object->post_status === 'publish')) { $objects[] = $object; }
    }
    return $objects;
}

function _pr_target_object($value, array $base)
{
    if ((is_int($value) && $value > 0) || (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value))) {
        $post = get_post((int) $value);
        return $post instanceof WP_Post && in_array($post->post_type, $base['post_type'], true) ? $post : null;
    }
    if (!is_string($value) || !preg_match('/^term:([a-z0-9_\-]+):([1-9][0-9]*)$/D', $value, $match)
        || !in_array($match[1], $base['sp_relationship_targets']['taxonomies'], true)) { return null; }
    $term = get_term((int) $match[2], $match[1]);
    return $term instanceof WP_Term ? $term : null;
}

function _pr_target_parse($value, array $base)
{
    if ($value === '' || $value === null || $value === false) { $value = []; }
    if (!is_array($value)) { return new WP_Error('invalid_targets', __('Invalid relationship selection.', 'ACF Fields')); }
    $output = ['posts'=>[], 'terms'=>array_fill_keys($base['sp_relationship_targets']['taxonomies'], []), 'order'=>[]];
    foreach ($value as $token) {
        $object = _pr_target_object($token, $base);
        if (!$object) { return new WP_Error('invalid_target', __('A selected relationship is unavailable. Reload the editor and check the selection.', 'ACF Fields')); }
        if ($object instanceof WP_Post && !current_user_can('read_post', $object->ID)) {
            return new WP_Error('cannot_read_target', __('You cannot select an unavailable post.', 'ACF Fields'));
        }
        if ($object instanceof WP_Post) { $output['posts'][] = $object->ID; $token = (string) $object->ID; }
        else { $output['terms'][$object->taxonomy][] = (int) $object->term_id; $token = 'term:'.$object->taxonomy.':'.$object->term_id; }
        $output['order'][] = $token;
    }
    $output['posts'] = array_values(array_unique($output['posts']));
    $output['terms'] = array_map(static fn($ids) => array_values(array_unique($ids)), $output['terms']);
    $output['order'] = array_values(array_unique($output['order']));
    return $output;
}

/** Explicit write API returns errors; validates every entity before changing either channel. */
function sp_update_relationship_targets($selector, $value, int $post_id)
{
    $base = _pr_target_config($selector, $post_id);
    if (!$base || get_post_type($post_id) !== $base['sp_relationship_targets']['source_type']) { return new WP_Error('invalid_source', __('Invalid relationship source.', 'ACF Fields')); }
    if (!current_user_can('edit_post', $post_id)) { return new WP_Error('cannot_edit', __('You cannot edit this relationship.', 'ACF Fields')); }
    foreach ($base['sp_relationship_targets']['taxonomies'] as $taxonomy) {
        if (!is_object_in_taxonomy(get_post_type($post_id), $taxonomy) || !current_user_can(get_taxonomy($taxonomy)->cap->assign_terms)) {
            return new WP_Error('cannot_assign', __('You cannot assign the selected categories.', 'ACF Fields'));
        }
    }
    $parsed = _pr_target_parse($value, $base);
    if (is_wp_error($parsed)) { return $parsed; }
    $old_terms = [];
    foreach ($parsed['terms'] as $taxonomy => $ids) {
        $old_terms[$taxonomy] = wp_get_object_terms($post_id, $taxonomy, ['fields'=>'ids']);
        if (is_wp_error($old_terms[$taxonomy])) { return $old_terms[$taxonomy]; }
    }
    $restore_terms = static function () use ($post_id, &$old_terms) {
        foreach ($old_terms as $taxonomy => $ids) { wp_set_object_terms($post_id, array_map('intval', $ids), $taxonomy); }
    };
    foreach ($parsed['terms'] as $taxonomy => $ids) {
        $result = wp_set_object_terms($post_id, $ids, $taxonomy);
        if (is_wp_error($result)) { $restore_terms(); return $result; }
    }
    $old_posts = _pr_normalize_ids(get_post_meta($post_id, $base['name'], true));
    update_field($base['key'], $parsed['posts'], $post_id);
    if (_pr_normalize_ids(get_post_meta($post_id, $base['name'], true)) !== $parsed['posts']) {
        update_field($base['key'], $old_posts, $post_id);
        $restore_terms();
        return new WP_Error('relationship_save_failed', __('Could not save relationships.', 'ACF Fields'));
    }
    update_post_meta($post_id, _pr_target_order_key($base), $parsed['order']);
    acf_flush_value_cache($post_id, $base['name'].'__targets');
    return true;
}

function _pr_target_text($object, array $base): string
{
    $options = $base['sp_relationship_targets'];
    if ($object instanceof WP_Term) {
        return html_entity_decode($object->name, ENT_QUOTES, 'UTF-8').' — '.($options['term_item_label'] ?? get_taxonomy($object->taxonomy)->labels->singular_name);
    }
    return get_the_title($object).' — '.($options['post_item_label'] ?? get_post_type_object($object->post_type)->labels->singular_name);
}

function _pr_target_query(array $field, array $request): array
{
    $base = acf_get_field($field['sp_relationship_base_key'] ?? '');
    $empty = ['results'=>[], 'more'=>false];
    if (!$base || empty($base['sp_relationship_targets'])) { return $empty; }
    $options = $base['sp_relationship_targets'];
    $post_id = absint($request['post_id'] ?? 0);
    $source = get_post_type_object($options['source_type']);
    if (!is_user_logged_in() || !$source || ($post_id ? get_post_type($post_id) !== $source->name || !current_user_can('edit_post', $post_id) : !current_user_can($source->cap->edit_posts))) { return $empty; }
    $page = max(1, (int) ($request['paged'] ?? 1));
    $search = sanitize_text_field(wp_unslash((string) ($request['s'] ?? '')));
    $taxonomies = array_values(array_filter($options['taxonomies'], static fn($name) => current_user_can(get_taxonomy($name)->cap->assign_terms)));
    $terms = $taxonomies ? get_terms(['taxonomy'=>$taxonomies, 'hide_empty'=>false, 'number'=>21, 'offset'=>($page-1)*20, 'search'=>$search, 'orderby'=>'name']) : [];
    if (is_wp_error($terms)) { $terms = []; }
    $posts = get_posts(['post_type'=>$base['post_type'], 'post_status'=>'publish', 'posts_per_page'=>21, 'offset'=>($page-1)*20, 's'=>$search, 'orderby'=>['title'=>'ASC','ID'=>'ASC'], 'suppress_filters'=>false]);
    $groups = [];
    if ($terms) { $groups[] = ['text'=>$options['term_group_label'] ?? __('Category pages', 'ACF Fields'), 'children'=>array_map(static fn($term) => ['id'=>'term:'.$term->taxonomy.':'.$term->term_id, 'text'=>_pr_target_text($term, $base)], array_slice($terms, 0, 20))]; }
    if ($posts) { $groups[] = ['text'=>$options['post_group_label'] ?? __('Posts', 'ACF Fields'), 'children'=>array_map(static fn($post) => ['id'=>(string) $post->ID, 'text'=>_pr_target_text($post, $base)], array_slice($posts, 0, 20))]; }
    return ['results'=>$groups, 'more'=>count($terms)>20 || count($posts)>20];
}

function _pr_register_target_type(): void
{
    if (!class_exists('acf_field') || class_exists('acf_field_sp_relationship_targets', false)) { return; }
    class acf_field_sp_relationship_targets extends acf_field {
        public function initialize() {
            $this->name = 'sp_relationship_targets'; $this->label = __('Post and category relationships', 'ACF Fields'); $this->category = 'relational';
            $this->defaults = ['min'=>0, 'max'=>0];
            add_action('wp_ajax_sp_relationship_targets/query', [$this, 'ajax_query']);
        }
        public function input_admin_enqueue_scripts() {
            if (!wp_script_is('sp-relationship-targets', 'registered')) {
                wp_register_script('sp-relationship-targets', false, ['acf-input','jquery-ui-sortable'], null, true);
                wp_add_inline_script('sp-relationship-targets', file_get_contents(__DIR__.'/taxonomy-targets.js'));
            }
            wp_enqueue_script('sp-relationship-targets');
        }
        public function ajax_query() {
            $key = acf_request_arg('field_key', '');
            if (!acf_verify_ajax(acf_request_arg('nonce', ''), $key, true, $this->name)) { wp_die(-1); }
            $field = acf_get_field($key);
            if (!$field || ($field['type'] ?? '') !== $this->name) { wp_die(-1); }
            acf_send_ajax_results(_pr_target_query($field, $_POST));
        }
        public function validate_value($valid, $value, $field, $input) {
            if ($valid !== true) { return $valid; }
            $base = acf_get_field($field['sp_relationship_base_key'] ?? '');
            if (!$base || empty($base['sp_relationship_targets'])) { return __('Relationship configuration is unavailable.', 'ACF Fields'); }
            $parsed = _pr_target_parse($value, $base);
            if (is_wp_error($parsed)) { return $parsed->get_error_message(); }
            foreach ($base['sp_relationship_targets']['taxonomies'] as $taxonomy) {
                if (!current_user_can(get_taxonomy($taxonomy)->cap->assign_terms)) { return __('You cannot assign categories.', 'ACF Fields'); }
            }
            $count = count($parsed['order']);
            if ($count < (int) $field['min'] || (!empty($field['max']) && $count > (int) $field['max'])) { return __('Check the number of selected relationships.', 'ACF Fields'); }
            return true;
        }
        public function render_field($field) {
            $base = acf_get_field($field['sp_relationship_base_key']);
            if (!$base) { return; }
            echo '<div class="acf-relationship" '.acf_esc_attrs(['data-min'=>$field['min'], 'data-max'=>$field['max'], 'data-s'=>'', 'data-paged'=>1, 'data-post_type'=>'', 'data-taxonomy'=>'', 'data-nonce'=>wp_create_nonce('acf_field_'.$this->name.'_'.$field['key'])]).'>';
            acf_hidden_input(['name'=>$field['name'], 'value'=>'']);
            echo '<div class="filters -f1"><div class="filter -search">';
            acf_text_input(['placeholder'=>__('Search...', 'acf'), 'data-filter'=>'s']);
            echo '</div></div><div class="selection"><div class="choices"><ul class="acf-bl list choices-list"></ul></div><div class="values"><ul class="acf-bl list values-list">';
            foreach ((array) $field['value'] as $token) {
                $object = _pr_target_object($token, $base);
                if (!$object) { continue; }
                $text = $object instanceof WP_Post && !current_user_can('read_post', $object->ID) ? __('Unavailable post', 'ACF Fields') : _pr_target_text($object, $base);
                echo '<li>'; acf_hidden_input(['name'=>$field['name'].'[]', 'value'=>$token]);
                echo '<span tabindex="0" data-id="'.esc_attr($token).'" class="acf-rel-item acf-rel-item-remove">'.esc_html($text).'<a href="#" class="acf-icon -minus small dark" data-name="remove_item" aria-label="'.esc_attr__('Remove', 'acf').'"></a></span></li>';
            }
            echo '</ul></div></div></div>';
        }
    }
    acf_register_field_type('acf_field_sp_relationship_targets');
}
add_action('acf/include_field_types', '_pr_register_target_type');
