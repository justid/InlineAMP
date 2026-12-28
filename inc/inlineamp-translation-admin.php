<?php

function inlineamp_translation_admin_menu() {
    add_menu_page(
        '翻译',
        '翻译',
        'manage_options',
        'inlineamp-translations',
        'inlineamp_translation_admin_page',
        'dashicons-translation',
        59
    );
}
add_action('admin_menu', 'inlineamp_translation_admin_menu');

function inlineamp_translation_admin_assets($hook) {
    if ( 'toplevel_page_inlineamp-translations' !== $hook && 'post.php' !== $hook && 'post-new.php' !== $hook ) {
        return;
    }
    $path = get_template_directory() . '/js/admin-translations.js';
    wp_enqueue_script(
        'inlineamp-admin-translations',
        get_template_directory_uri() . '/js/admin-translations.js',
        array(),
        file_exists($path) ? filemtime($path) : null,
        true
    );
    wp_localize_script(
        'inlineamp-admin-translations',
        'inlineampTranslations',
        array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('inlineamp-translate'),
            'fixedTextLanguages' => array_values(array_filter(
                inlineamp_enabled_languages(),
                function($language) {
                    return $language !== inlineamp_default_language();
                }
            )),
        )
    );
}
add_action('admin_enqueue_scripts', 'inlineamp_translation_admin_assets');

function inlineamp_save_translation_settings() {
    check_admin_referer('inlineamp_save_translation_settings');
    if ( ! current_user_can('manage_options') ) {
        wp_die('权限不足。', '权限不足', array('response' => 403));
    }

    $available = inlineamp_available_languages();
    $old = inlineamp_i18n_settings();
    $default = isset($_POST['default_language']) ? sanitize_key(wp_unslash($_POST['default_language'])) : 'zh';
    if ( ! isset($available[$default]) ) {
        $default = 'zh';
    }
    $enabled = isset($_POST['enabled_languages']) && is_array($_POST['enabled_languages'])
        ? array_map('sanitize_key', wp_unslash($_POST['enabled_languages']))
        : array();
    $enabled = array_values(array_intersect(array_keys($available), $enabled));
    if ( ! in_array($default, $enabled, true) ) {
        array_unshift($enabled, $default);
    }

    $glossaries = isset($old['glossaries']) && is_array($old['glossaries']) ? $old['glossaries'] : array();
    $posted_glossaries = isset($_POST['glossaries']) && is_array($_POST['glossaries']) ? $_POST['glossaries'] : array();
    foreach ( array_keys($available) as $language ) {
        if ( isset($posted_glossaries[$language]) ) {
            $glossaries[$language] = sanitize_textarea_field(wp_unslash($posted_glossaries[$language]));
        }
    }
    $string_translations = isset($old['string_translations']) && is_array($old['string_translations'])
        ? $old['string_translations']
        : array();
    $posted_string_translations = isset($_POST['string_translations']) && is_array($_POST['string_translations'])
        ? $_POST['string_translations']
        : array();
    foreach ( array_keys($available) as $language ) {
        if ( isset($posted_string_translations[$language]) ) {
            $string_translations[$language] = sanitize_textarea_field(wp_unslash($posted_string_translations[$language]));
        }
    }

    $api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
    if ( '' === $api_key ) {
        $api_key = $old['api_key'];
    }
    $model = isset($_POST['model']) ? sanitize_text_field(wp_unslash($_POST['model'])) : 'deepseek-flash';
    $auto_translate_minutes = isset($_POST['auto_translate_minutes'])
        ? max(1, absint($_POST['auto_translate_minutes']))
        : 720;

    update_option('inlineamp_i18n_settings', array(
        'default_language' => $default,
        'enabled_languages' => $enabled,
        'api_key' => $api_key,
        'model' => '' !== $model ? $model : 'deepseek-flash',
        'auto_translate' => ! empty($_POST['auto_translate']),
        'auto_translate_minutes' => $auto_translate_minutes,
        'glossaries' => $glossaries,
        'string_translations' => $string_translations,
    ));
    inlineamp_schedule_translation_cron(true);

    wp_safe_redirect(add_query_arg(array('page' => 'inlineamp-translations', 'settings-updated' => '1'), admin_url('admin.php')));
    exit;
}
add_action('admin_post_inlineamp_save_translation_settings', 'inlineamp_save_translation_settings');

function inlineamp_collect_site_translation_strings() {
    global $wp_registered_widgets;

    $strings = array(
        get_option('blogname'),
        get_option('blogdescription'),
        get_theme_mod('blog_title', get_option('blogname')),
        get_theme_mod('main_tagline', ''),
        get_theme_mod('sub_tagline', ''),
    );

    foreach ( wp_get_nav_menus() as $menu ) {
        foreach ( (array) wp_get_nav_menu_items($menu->term_id) as $item ) {
            if ( $item && ! empty($item->title) ) {
                $strings[] = $item->title;
            }
        }
    }

    $terms = get_terms(array(
        'taxonomy' => array('category', 'post_tag'),
        'hide_empty' => false,
    ));
    if ( ! is_wp_error($terms) ) {
        foreach ( $terms as $term ) {
            $strings[] = $term->name;
        }
    }

    $processed_widgets = array();
    foreach ( (array) $wp_registered_widgets as $widget ) {
        if ( empty($widget['callback']) || empty($widget['callback'][0]) || ! is_object($widget['callback'][0]) ) {
            continue;
        }
        $object = $widget['callback'][0];
        if ( ! ( $object instanceof WP_Widget ) || ! method_exists($object, 'get_settings') ) {
            continue;
        }
        $widget_key = spl_object_hash($object);
        if ( isset($processed_widgets[$widget_key]) ) {
            continue;
        }
        $processed_widgets[$widget_key] = true;
        foreach ( (array) $object->get_settings() as $instance ) {
            if ( is_array($instance) && ! empty($instance['title']) ) {
                $strings[] = $instance['title'];
            }
        }
    }

    $normalized = array();
    foreach ( $strings as $string ) {
        $string = trim(sanitize_text_field((string) $string));
        if ( '' !== $string ) {
            $normalized[$string] = true;
        }
    }
    return array_keys($normalized);
}

function inlineamp_decode_fixed_text_translation($message, $sources) {
    $candidates = array();
    if ( isset($message['content']) ) {
        if ( is_string($message['content']) ) {
            $candidates[] = $message['content'];
        } elseif ( is_array($message['content']) ) {
            foreach ( $message['content'] as $part ) {
                if ( is_string($part) ) {
                    $candidates[] = $part;
                } elseif ( is_array($part) && isset($part['text']) && is_string($part['text']) ) {
                    $candidates[] = $part['text'];
                }
            }
        }
    }
    if ( isset($message['tool_calls']) && is_array($message['tool_calls']) ) {
        foreach ( $message['tool_calls'] as $tool_call ) {
            if ( isset($tool_call['function']['arguments']) && is_string($tool_call['function']['arguments']) ) {
                $candidates[] = $tool_call['function']['arguments'];
            }
        }
    }

    foreach ( $candidates as $candidate ) {
        $candidate = trim((string) $candidate);
        $start = strpos($candidate, '{');
        $end = strrpos($candidate, '}');
        if ( false === $start || false === $end || $end < $start ) {
            continue;
        }
        $decoded = json_decode(substr($candidate, $start, $end - $start + 1), true);
        $items = isset($decoded['translations']) ? $decoded['translations'] : $decoded;
        if ( ! is_array($items) ) {
            continue;
        }
        $translations = array();
        if ( inlineamp_array_is_list($items) ) {
            foreach ( $items as $item ) {
                if ( is_array($item) && isset($item['source'], $item['target'])
                    && is_scalar($item['source']) && is_scalar($item['target']) ) {
                    $translations[(string) $item['source']] = trim(sanitize_text_field((string) $item['target']));
                }
            }
        } else {
            foreach ( $items as $source => $target ) {
                if ( is_scalar($target) ) {
                    $translations[(string) $source] = trim(sanitize_text_field((string) $target));
                }
            }
        }
        $complete = true;
        foreach ( $sources as $source ) {
            if ( empty($translations[$source]) ) {
                $complete = false;
                break;
            }
        }
        if ( $complete ) {
            return $translations;
        }
    }
    return false;
}

function inlineamp_array_is_list($value) {
    if ( function_exists('array_is_list') ) {
        return array_is_list($value);
    }
    $expected = 0;
    foreach ( $value as $key => $unused ) {
        if ( $key !== $expected++ ) {
            return false;
        }
    }
    return true;
}

function inlineamp_ajax_translate_site_strings() {
    inlineamp_check_translation_ajax();

    $settings = inlineamp_i18n_settings();
    $languages = inlineamp_available_languages();
    $language = isset($_POST['language']) ? sanitize_key(wp_unslash($_POST['language'])) : '';
    if ( ! isset($languages[$language]) || ! in_array($language, $settings['enabled_languages'], true)
        || $language === $settings['default_language'] ) {
        wp_send_json_error(array('message' => '请先保存目标语言设置，且该语言必须已启用。'));
    }
    if ( empty($settings['api_key']) ) {
        wp_send_json_error(array('message' => '请先配置 DeepSeek API Key。'));
    }

    $submitted = isset($_POST['translations'])
        ? sanitize_textarea_field(wp_unslash($_POST['translations']))
        : '';
    $existing = array_merge(
        inlineamp_parse_string_translations($language),
        inlineamp_parse_string_translations_raw($submitted)
    );
    $term_translations = get_option('inlineamp_term_translations', array());
    $term_translations = is_array($term_translations) && isset($term_translations[$language])
        ? (array) $term_translations[$language]
        : array();
    $known = array_merge(
        inlineamp_parse_glossary($language),
        $term_translations,
        $existing
    );
    $sources = array();
    foreach ( inlineamp_collect_site_translation_strings() as $source ) {
        if ( isset($known[$source]) && '' !== trim((string) $known[$source]) ) {
            $existing[$source] = (string) $known[$source];
        } else {
            $sources[] = $source;
        }
    }

    if ( empty($sources) ) {
        $settings['string_translations'][$language] = inlineamp_format_string_translations($existing);
        update_option('inlineamp_i18n_settings', $settings);
        wp_send_json_success(array(
            'text' => $settings['string_translations'][$language],
            'translated' => 0,
            'message' => '当前没有需要自动翻译的固定文本。',
        ));
    }

    $prompt = array(
        'Return one valid JSON object only, with a translations array.',
        'Each translations item must contain scalar source and target fields.',
        'Translate every supplied website UI string exactly once, preserving the same order.',
        'Preserve product names, brands, URLs, code, and placeholders. Do not translate or reinterpret them if already valid in the target language.',
        'Source strings JSON: ' . wp_json_encode(array_values($sources), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'Source language: ' . $languages[$settings['default_language']]['name'] . '.',
        'Target language: ' . $languages[$language]['name'] . '.',
        'Fixed terminology JSON (source=>target): ' . wp_json_encode(inlineamp_parse_glossary($language), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
    $response = wp_safe_remote_post(
        'https://api.deepseek.com/chat/completions',
        array(
            'timeout' => 15 * MINUTE_IN_SECONDS,
            'redirection' => 0,
            'headers' => array(
                'Authorization' => 'Bearer ' . $settings['api_key'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ),
            'body' => wp_json_encode(array(
                'model' => ! empty($settings['model']) ? $settings['model'] : 'deepseek-flash',
                'messages' => array(
                    array('role' => 'system', 'content' => 'Translate fixed website text precisely and return valid JSON only.'),
                    array('role' => 'user', 'content' => implode("\n\n", $prompt)),
                ),
                'temperature' => 0.1,
                'max_tokens' => 16000,
                'response_format' => array('type' => 'json_object'),
                'stream' => false,
            )),
        )
    );
    if ( is_wp_error($response) ) {
        wp_send_json_error(array('message' => $response->get_error_message()));
    }
    $status = (int) wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    $decoded = json_decode($body, true);
    if ( $status < 200 || $status >= 300 || ! is_array($decoded)
        || empty($decoded['choices'][0]['message']) ) {
        $message = isset($decoded['error']['message']) ? $decoded['error']['message'] : 'DeepSeek 固定文本翻译请求失败。';
        wp_send_json_error(array('message' => sanitize_text_field($message)));
    }
    $translated = inlineamp_decode_fixed_text_translation($decoded['choices'][0]['message'], $sources);
    if ( false === $translated ) {
        wp_send_json_error(array('message' => 'DeepSeek 未返回与固定文本数量一致的有效翻译。'));
    }
    foreach ( $sources as $source ) {
        $existing[$source] = $translated[$source];
    }
    $settings['string_translations'][$language] = inlineamp_format_string_translations($existing);
    if ( false === update_option('inlineamp_i18n_settings', $settings) ) {
        wp_send_json_error(array('message' => '固定文本翻译未能写入 WordPress 设置。'));
    }

    wp_send_json_success(array(
        'text' => $settings['string_translations'][$language],
        'translated' => count($sources),
        'message' => sprintf('已自动翻译 %d 条固定文本。', count($sources)),
    ));
}
add_action('wp_ajax_inlineamp_translate_site_strings', 'inlineamp_ajax_translate_site_strings');

function inlineamp_reset_translation_results() {
    check_admin_referer('inlineamp_reset_translations');
    if ( ! current_user_can('manage_options') ) {
        wp_die('权限不足。', '权限不足', array('response' => 403));
    }
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    $language = isset($_POST['language']) ? sanitize_key(wp_unslash($_POST['language'])) : '';
    $queue = inlineamp_translation_queue();
    inlineamp_reset_translations($post_id, $language);
    if ( ! $post_id ) {
        delete_option('inlineamp_translation_errors');
    }
    inlineamp_translation_queue(array(
        'status' => 'idle',
        'tasks' => array(),
        'cursor' => 0,
        'total' => 0,
        'completed' => 0,
        'failed' => 0,
        'cancel_requested' => false,
        'message' => '翻译结果已重置。',
        'started_at' => 0,
        'finished_at' => 0,
        'epoch' => (int) $queue['epoch'] + 1,
    ));
    wp_safe_redirect(add_query_arg(array('page' => 'inlineamp-translations', 'reset' => '1'), admin_url('admin.php')));
    exit;
}
add_action('admin_post_inlineamp_reset_translations', 'inlineamp_reset_translation_results');

function inlineamp_check_translation_ajax() {
    check_ajax_referer('inlineamp-translate', 'nonce');
    if ( ! current_user_can('manage_options') ) {
        wp_send_json_error(array('message' => '权限不足。'), 403);
    }
}

function inlineamp_ajax_start_translation() {
    inlineamp_check_translation_ajax();
    $settings = inlineamp_i18n_settings();
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    $languages = isset($_POST['languages']) && is_array($_POST['languages'])
        ? array_map('sanitize_key', wp_unslash($_POST['languages']))
        : inlineamp_enabled_languages();
    $languages = array_values(array_intersect($settings['enabled_languages'], $languages));
    if ( $post_id ) {
        $post_ids = array($post_id);
    } else {
        $post_ids = get_posts(array(
            'post_type' => inlineamp_translatable_post_types(),
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
        ));
    }
    $result = inlineamp_start_translation_queue($post_ids, $languages);
    if ( is_wp_error($result) ) {
        wp_send_json_error(array('message' => $result->get_error_message()));
    }
    inlineamp_schedule_translation_worker();
    wp_send_json_success(array(
        'total' => $result,
        'queue' => inlineamp_translation_queue(),
    ));
}
add_action('wp_ajax_inlineamp_start_translation', 'inlineamp_ajax_start_translation');

function inlineamp_ajax_process_translation() {
    inlineamp_check_translation_ajax();
    inlineamp_schedule_translation_worker();
    $queue = inlineamp_translation_queue();
    $response = array(
        'queue' => $queue,
        'stats' => inlineamp_translation_stats(),
    );
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    if ( $post_id ) {
        $response['post_statuses'] = inlineamp_post_translation_statuses($post_id);
    }
    wp_send_json_success($response);
}
add_action('wp_ajax_inlineamp_process_translation', 'inlineamp_ajax_process_translation');

function inlineamp_ajax_reset_post_translations() {
    inlineamp_check_translation_ajax();
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    if ( ! $post_id || ! inlineamp_is_translatable_post($post_id) ) {
        wp_send_json_error(array('message' => '只能重置已发布的公开文章或页面。'));
    }

    inlineamp_reset_translations($post_id);
    $queue = inlineamp_translation_queue();
    if ( in_array($queue['status'], array('running', 'cancelling'), true) ) {
        $active_index = max(0, (int) $queue['cursor'] - 1);
        $active_task = isset($queue['tasks'][$active_index]) ? $queue['tasks'][$active_index] : null;
        if ( $active_task && (int) $active_task['post_id'] === $post_id ) {
            $queue['status'] = 'cancelled';
            $queue['cancel_requested'] = true;
            $queue['tasks'] = array();
            $queue['finished_at'] = time();
            $queue['epoch'] = (int) $queue['epoch'] + 1;
            $queue['message'] = '内容翻译已重置。';
            delete_transient('inlineamp_translation_task_lock');
        } else {
            $remaining = array();
            foreach ( $queue['tasks'] as $index => $task ) {
                if ( $index < $queue['cursor'] || (int) $task['post_id'] !== $post_id ) {
                    $remaining[$index] = $task;
                }
            }
            $removed = count($queue['tasks']) - count($remaining);
            $queue['tasks'] = array_values($remaining);
            $queue['total'] = max($queue['completed'] + $queue['failed'], (int) $queue['total'] - $removed);
            $queue['message'] = '内容翻译已重置，其他任务继续执行。';
        }
        inlineamp_translation_queue($queue);
    }

    wp_send_json_success(array(
        'message' => '翻译结果已重置。',
        'post_statuses' => inlineamp_post_translation_statuses($post_id),
        'stats' => inlineamp_translation_stats(),
    ));
}
add_action('wp_ajax_inlineamp_reset_post_translations', 'inlineamp_ajax_reset_post_translations');

function inlineamp_ajax_retry_blocked_translation() {
    inlineamp_check_translation_ajax();
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    $language = isset($_POST['language']) ? sanitize_key(wp_unslash($_POST['language'])) : '';
    $result = inlineamp_force_start_translation_queue($post_id, $language);
    if ( is_wp_error($result) ) {
        wp_send_json_error(array('message' => $result->get_error_message()));
    }
    inlineamp_schedule_translation_worker();
    wp_send_json_success(array(
        'message' => '任务已重新加入队列，将再次尝试首次请求和 1 次重试。',
        'queue' => inlineamp_translation_queue(),
    ));
}
add_action('wp_ajax_inlineamp_retry_blocked_translation', 'inlineamp_ajax_retry_blocked_translation');

function inlineamp_ajax_get_manual_translation() {
    inlineamp_check_translation_ajax();
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    $language = isset($_POST['language']) ? sanitize_key(wp_unslash($_POST['language'])) : '';
    $post = get_post($post_id);
    $settings = inlineamp_i18n_settings();
    $available_languages = inlineamp_available_languages();
    if ( ! $post || ! inlineamp_is_translatable_post($post_id)
        || ! isset($available_languages[$language])
        || $language === $settings['default_language']
        || ! inlineamp_is_translation_blocked($post_id, $language) ) {
        wp_send_json_error(array('message' => '无法读取该项的手动翻译内容。'));
    }

    $translations = inlineamp_get_post_translations($post_id);
    $translation = isset($translations[$language]) && is_array($translations[$language])
        ? $translations[$language]
        : array();
    $excerpt = has_excerpt($post)
        ? $post->post_excerpt
        : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 150);
    wp_send_json_success(array(
        'source' => array(
            'title' => $post->post_title,
            'excerpt' => $excerpt,
            'content' => $post->post_content,
            'categories' => wp_get_post_categories($post_id, array('fields' => 'names')),
            'tags' => wp_get_post_tags($post_id, array('fields' => 'names')),
        ),
        'translation' => array(
            'title' => isset($translation['title']) ? $translation['title'] : '',
            'excerpt' => isset($translation['excerpt']) ? $translation['excerpt'] : '',
            'content' => isset($translation['content']) ? $translation['content'] : '',
            'categories' => isset($translation['categories']) ? (array) $translation['categories'] : array(),
            'tags' => isset($translation['tags']) ? (array) $translation['tags'] : array(),
        ),
    ));
}
add_action('wp_ajax_inlineamp_get_manual_translation', 'inlineamp_ajax_get_manual_translation');

function inlineamp_ajax_save_manual_translation() {
    inlineamp_check_translation_ajax();
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    $language = isset($_POST['language']) ? sanitize_key(wp_unslash($_POST['language'])) : '';
    $data = array(
        'title' => isset($_POST['title']) ? wp_unslash($_POST['title']) : null,
        'excerpt' => isset($_POST['excerpt']) ? wp_unslash($_POST['excerpt']) : null,
        'content' => isset($_POST['content']) ? wp_unslash($_POST['content']) : null,
        'categories' => ! empty($_POST['categories_empty'])
            ? array()
            : (isset($_POST['categories']) && is_array($_POST['categories']) ? wp_unslash($_POST['categories']) : null),
        'tags' => ! empty($_POST['tags_empty'])
            ? array()
            : (isset($_POST['tags']) && is_array($_POST['tags']) ? wp_unslash($_POST['tags']) : null),
    );
    $result = inlineamp_save_manual_post_translation($post_id, $language, $data);
    if ( is_wp_error($result) ) {
        wp_send_json_error(array('message' => $result->get_error_message()));
    }
    wp_send_json_success(array(
        'message' => '手动翻译已保存。',
        'stats' => inlineamp_translation_stats(),
    ));
}
add_action('wp_ajax_inlineamp_save_manual_translation', 'inlineamp_ajax_save_manual_translation');

function inlineamp_post_translation_statuses($post_id) {
    $settings = inlineamp_i18n_settings();
    $statuses = array();
    foreach ( inlineamp_enabled_languages() as $language ) {
        if ( $language !== $settings['default_language'] ) {
            $statuses[$language] = inlineamp_post_translation_status($post_id, $language);
        }
    }
    return $statuses;
}

function inlineamp_ajax_translation_status() {
    inlineamp_check_translation_ajax();
    $response = array(
        'queue' => inlineamp_translation_queue(),
    );
    if ( empty($_POST['compact']) ) {
        $response['stats'] = inlineamp_translation_stats();
    }
    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    if ( $post_id ) {
        $response['post_statuses'] = inlineamp_post_translation_statuses($post_id);
    }
    wp_send_json_success($response);
}
add_action('wp_ajax_inlineamp_translation_status', 'inlineamp_ajax_translation_status');

function inlineamp_ajax_cancel_translation() {
    inlineamp_check_translation_ajax();
    $queue = inlineamp_translation_queue();
    if ( in_array($queue['status'], array('running', 'cancelling'), true) ) {
        $queue['status'] = 'cancelled';
        $queue['cancel_requested'] = true;
        $queue['tasks'] = array();
        $queue['finished_at'] = time();
        $queue['epoch'] = (int) $queue['epoch'] + 1;
        $queue['message'] = '翻译已中止，已完成的结果已保留。';
        inlineamp_translation_queue($queue);
        delete_transient('inlineamp_translation_task_lock');
    }
    wp_send_json_success(array('queue' => inlineamp_translation_queue()));
}
add_action('wp_ajax_inlineamp_cancel_translation', 'inlineamp_ajax_cancel_translation');

function inlineamp_translation_admin_page() {
    if ( ! current_user_can('manage_options') ) {
        return;
    }
    $settings = inlineamp_i18n_settings();
    $available = inlineamp_available_languages();
    $ordered_languages = $available;
    $default_definition = $ordered_languages[$settings['default_language']];
    unset($ordered_languages[$settings['default_language']]);
    $ordered_languages = array_merge(
        array($settings['default_language'] => $default_definition),
        $ordered_languages
    );
    $queue = inlineamp_translation_queue();
    $stats = inlineamp_translation_stats();
    $cron_next = wp_next_scheduled('inlineamp_auto_translate');
    $cron_last_run = get_option('inlineamp_auto_translation_last_run', array());
    $cron_schedule_result = get_option('inlineamp_auto_translation_schedule_result', array());
    if ( ! is_array($cron_last_run) ) {
        $cron_last_run = array();
    }
    if ( ! is_array($cron_schedule_result) ) {
        $cron_schedule_result = array();
    }
    $target_language_count = count(inlineamp_enabled_languages()) - 1;
    $errors = get_option('inlineamp_translation_errors', array());
    if ( ! is_array($errors) ) {
        $errors = array();
    }
    $posts = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'publish',
        'posts_per_page' => 100,
        'orderby' => 'date',
        'order' => 'DESC',
    ));
    $blocked_translations = inlineamp_get_blocked_translations();
    $private_translations_removed = inlineamp_remove_existing_private_translations();
    if ( $private_translations_removed ) {
        $stats = inlineamp_translation_stats();
    }
    ?>
    <div class="wrap inlineamp-translation-admin">
        <h1>翻译</h1>
        <?php if ( isset($_GET['settings-updated']) ) : ?>
            <div class="notice notice-success is-dismissible"><p>语言与翻译设置已保存。</p></div>
        <?php endif; ?>
        <?php if ( isset($_GET['reset']) ) : ?>
            <div class="notice notice-success is-dismissible"><p>翻译结果已重置，对应的非默认语言版本将在翻译完成前保持不可见。</p></div>
        <?php endif; ?>
        <?php if ( $private_translations_removed ) : ?>
            <div class="notice notice-info is-dismissible"><p>已清理 <?php echo esc_html($private_translations_removed); ?> 项非公开文章或页面的历史翻译。</p></div>
        <?php endif; ?>

        <style>
            .inlineamp-translation-admin .inlineamp-card{background:#fff;border:1px solid #c3c4c7;padding:20px;margin:20px 0;max-width:1100px}
            .inlineamp-translation-admin .inlineamp-stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}
            .inlineamp-translation-admin .inlineamp-stat{background:#f6f7f7;border-left:4px solid #2271b1;padding:14px}
            .inlineamp-translation-admin .inlineamp-stat strong{display:block;font-size:24px;line-height:1.4}
            .inlineamp-translation-admin .inlineamp-language-grid{display:flex;flex-wrap:wrap;gap:10px;margin:10px 0}
            .inlineamp-translation-admin .inlineamp-language-grid label{background:#f6f7f7;border:1px solid #dcdcde;padding:8px 12px}
            .inlineamp-translation-admin .inlineamp-language-grid label:first-child{border-color:#2271b1;background:#eff6fc}
            .inlineamp-translation-admin .inlineamp-progress{height:24px;background:#e9ecef;border-radius:3px;overflow:hidden;margin:10px 0}
            .inlineamp-translation-admin .inlineamp-progress-bar{height:100%;width:0;background:#2271b1;transition:width .2s}
            .inlineamp-translation-admin textarea.code{width:100%;min-height:110px}
            .inlineamp-translation-admin .inlineamp-table-wrap{overflow-x:auto}
            .inlineamp-status-translated{color:#008a20}.inlineamp-status-stale{color:#b26200}.inlineamp-status-failed{color:#d63638;font-weight:600}.inlineamp-status-missing{color:#646970}
            .inlineamp-translation-admin .description{max-width:850px}
            .inlineamp-row-progress{min-width:180px;margin-top:8px}
            .inlineamp-row-progress[hidden]{display:none}
            .inlineamp-row-progress-track{height:8px;background:#dcdcde;border-radius:4px;overflow:hidden}
            .inlineamp-row-progress-bar{height:100%;width:0;background:#2271b1;transition:width .2s}
            .inlineamp-row-progress-text{display:block;margin-top:5px;max-width:260px;color:#50575e;font-size:12px}
            .inlineamp-row-progress.is-error .inlineamp-row-progress-text{color:#d63638}
            .inlineamp-row-notice{display:block;margin-top:8px;color:#008a20;font-size:12px}
            .inlineamp-row-notice.is-error{color:#d63638}
            .inlineamp-manual-button{margin-left:6px}
            .inlineamp-manual-dialog{width:min(900px,calc(100% - 40px));border:1px solid #c3c4c7;border-radius:4px;padding:0;box-shadow:0 8px 30px rgba(0,0,0,.25)}
            .inlineamp-manual-dialog::backdrop{background:rgba(0,0,0,.45)}
            .inlineamp-manual-dialog form{padding:24px}
            .inlineamp-manual-dialog h2{margin-top:0}
            .inlineamp-manual-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
            .inlineamp-manual-dialog label{display:block;font-weight:600;margin-bottom:5px}
            .inlineamp-manual-source{box-sizing:border-box;min-height:72px;max-height:180px;overflow:auto;margin:0 0 8px;padding:9px;background:#f6f7f7;border:1px solid #dcdcde;white-space:pre-wrap;word-break:break-word}
            .inlineamp-manual-dialog textarea,.inlineamp-manual-dialog input[type="text"]{box-sizing:border-box;width:100%}
            .inlineamp-manual-dialog textarea{min-height:100px}
            .inlineamp-manual-dialog .inlineamp-manual-content{min-height:260px}
            .inlineamp-manual-actions{display:flex;align-items:center;gap:10px;margin-top:18px}
            .inlineamp-manual-notice{color:#d63638}
            @media (max-width:782px){.inlineamp-manual-grid{grid-template-columns:1fr}.inlineamp-manual-dialog{width:calc(100% - 20px)}}
        </style>

        <section class="inlineamp-card">
            <h2>自动翻译运行状态</h2>
            <table class="widefat striped" role="presentation">
                <tbody>
                    <tr>
                        <th>WordPress Cron</th>
                        <td>
                            <?php
                            if ( defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ) {
                                echo '<strong style="color:#d63638">已被 DISABLE_WP_CRON 禁用</strong>';
                            } else {
                                echo '<strong style="color:#008a20">未被禁用</strong>（默认仅在网站收到访问时触发）';
                            }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th>自动任务</th>
                        <td>
                            <?php if ( $cron_next ) : ?>
                                已计划，下次运行：<?php echo esc_html(date_i18n('Y-m-d H:i:s', $cron_next)); ?>
                            <?php else : ?>
                                <strong style="color:#d63638">未计划</strong>；请确认已开启自动翻译、至少启用一种目标语言并保存有效 API Key。
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>调度条件</th>
                        <td>
                            自动翻译：<?php echo ! empty($settings['auto_translate']) ? '已开启' : '<strong style="color:#d63638">未开启</strong>'; ?><br>
                            目标语言：<?php echo $target_language_count > 0 ? esc_html($target_language_count) . ' 种' : '<strong style="color:#d63638">0 种</strong>'; ?><br>
                            API Key：<?php echo ! empty($settings['api_key']) ? '已配置' : '<strong style="color:#d63638">未配置</strong>'; ?><br>
                            最近调度：<?php
                                if ( empty($cron_schedule_result) ) {
                                    echo '尚未执行调度。';
                                } elseif ( ! empty($cron_schedule_result['success']) ) {
                                    echo '<span style="color:#008a20">成功</span>';
                                } else {
                                    echo '<span style="color:#d63638">失败</span>；请查看 WP_DEBUG 日志或确认数据库 cron 选项可写。';
                                }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th>最近一次执行</th>
                        <td>
                            <?php if ( ! empty($cron_last_run['time']) ) : ?>
                                <?php echo esc_html(date_i18n('Y-m-d H:i:s', $cron_last_run['time'])); ?>
                                — <?php echo esc_html(isset($cron_last_run['message']) ? $cron_last_run['message'] : ''); ?>
                            <?php else : ?>
                                尚未记录到执行。
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="description">WP-Cron 不是系统定时器，若站点长时间没有前台或后台访问，任务不会按墙上时钟自动启动。生产环境建议另配服务器 cron 每 1 分钟请求一次 <code>wp-cron.php</code>，并在 <code>wp-config.php</code> 中启用 <code>DISABLE_WP_CRON</code>。</p>
        </section>

        <section class="inlineamp-card">
            <h2>翻译概览</h2>
            <div class="inlineamp-stat-grid" id="inlineamp-stat-grid">
                <?php foreach ( $stats as $language => $stat ) : ?>
                    <div class="inlineamp-stat" data-language="<?php echo esc_attr($language); ?>">
                        <span><?php echo esc_html($stat['label']); ?></span>
                        <strong><?php echo esc_html($stat['translated'] . '/' . $stat['total']); ?></strong>
                        <?php if ( ! empty($stat['stale']) ) : ?><small><?php echo esc_html($stat['stale']); ?> 篇原文已变更</small><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="inlineamp-card">
            <h2>翻译进度</h2>
            <?php
            $queue_is_active = in_array($queue['status'], array('running', 'cancelling'), true);
            $progress = $queue_is_active && $queue['total']
                ? min(99, (int) round((($queue['completed'] + $queue['failed']) / $queue['total']) * 100))
                : 0;
            ?>
            <div class="inlineamp-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr($progress); ?>">
                <div class="inlineamp-progress-bar" style="width:<?php echo esc_attr($progress); ?>%"></div>
            </div>
            <p id="inlineamp-progress-text"><?php echo esc_html($queue['message'] ?: '暂无翻译任务。'); ?></p>
            <p>
                <button type="button" class="button button-primary inlineamp-start-all"><?php echo esc_html('翻译全部未翻译内容'); ?></button>
                <button type="button" class="button inlineamp-cancel-translation" <?php disabled(! in_array($queue['status'], array('running', 'cancelling'), true)); ?>>中止未完成任务</button>
            </p>
            <p class="description">手动批量任务由后台异步队列推进；关闭页面不会删除已完成结果。启用自动翻译后，WP-Cron 会按设置的分钟数自动翻译一项未翻译内容。</p>
        </section>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="inlineamp-card">
            <h2>语言与 API 设置</h2>
            <input type="hidden" name="action" value="inlineamp_save_translation_settings" />
            <?php wp_nonce_field('inlineamp_save_translation_settings'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="inlineamp-default-language">博客默认语言</label></th>
                    <td>
                        <select id="inlineamp-default-language" name="default_language">
                            <?php foreach ( $ordered_languages as $code => $language ) : ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected($settings['default_language'], $code); ?>>
                                    <?php echo esc_html($language['label'] . ' (' . $language['name'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">默认语言会显示在前台语言切换器的第一列，使用原始博客内容，不产生翻译副本。</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">启用语言</th>
                    <td>
                        <div class="inlineamp-language-grid">
                            <?php foreach ( $ordered_languages as $code => $language ) : ?>
                                <label>
                                    <input type="checkbox" name="enabled_languages[]" value="<?php echo esc_attr($code); ?>" <?php checked(in_array($code, $settings['enabled_languages'], true)); ?> />
                                    <?php echo esc_html($language['label']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="description">未启用的语言不会显示在切换器中，也不会被批量翻译。默认语言即使未勾选也会自动启用。</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="inlineamp-api-key">DeepSeek API Key</label></th>
                    <td>
                        <input type="password" id="inlineamp-api-key" name="api_key" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo esc_attr($settings['api_key'] ? '已配置（留空则保持不变）' : 'sk-...'); ?>" />
                        <p class="description">仅保存在 WordPress 数据库设置中，不会输出到前台。</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="inlineamp-model">DeepSeek 模型</label></th>
                    <td>
                        <input type="text" id="inlineamp-model" name="model" class="regular-text" value="<?php echo esc_attr($settings['model']); ?>" />
                    </td>
                </tr>
                <tr>
                    <th scope="row">自动翻译</th>
                    <td>
                        <label><input type="checkbox" name="auto_translate" value="1" <?php checked(! empty($settings['auto_translate'])); ?> /> 自动翻译未翻译内容</label>
                        <p style="margin-top:8px">
                            <label for="inlineamp-auto-translate-minutes">每
                                <input type="number" id="inlineamp-auto-translate-minutes" name="auto_translate_minutes" value="<?php echo esc_attr($settings['auto_translate_minutes']); ?>" min="1" step="1" style="width:80px" />
                                分钟翻译一篇
                            </label>
                        </p>
                        <p class="description">间隔最小为 1 分钟，默认 720 分钟（12 小时）。实际执行依赖 WordPress Cron 正常运行。</p>
                    </td>
                </tr>
            </table>

            <h3>翻译术语表</h3>
            <p class="description">每行一个术语，格式为“原文 = 固定译文”，以 # 开头的行为注释。翻译内容时识别出的人名、地名、产品名和固有称呼会在原词不存在时自动追加。</p>
            <?php foreach ( $available as $language => $definition ) : ?>
                <p data-inlineamp-language-fields="<?php echo esc_attr($language); ?>" <?php echo ($language === $settings['default_language'] || ! in_array($language, $settings['enabled_languages'], true)) ? 'hidden' : ''; ?>>
                    <label for="inlineamp-glossary-<?php echo esc_attr($language); ?>"><strong><?php echo esc_html($definition['label']); ?></strong></label><br />
                    <textarea class="code" id="inlineamp-glossary-<?php echo esc_attr($language); ?>" name="glossaries[<?php echo esc_attr($language); ?>]" placeholder="InlineAMP = InlineAMP&#10;内容管理系统 = CMS"><?php echo esc_textarea(isset($settings['glossaries'][$language]) ? $settings['glossaries'][$language] : ''); ?></textarea>
                </p>
            <?php endforeach; ?>

            <h3>站点固定文本翻译</h3>
            <p class="description">用于菜单、站点名称、标语、小组件标题等不属于文章正文的固定文本。格式仍为“原文 = 译文”。分类和标签名称已有的文章翻译会自动保存，也可在此手动补充。</p>
            <p>
                <button type="button" class="button button-secondary inlineamp-auto-translate-fixed">使用 DeepSeek 自动翻译固定文本</button>
                <span class="inlineamp-fixed-translation-notice" aria-live="polite"></span>
            </p>
            <p class="description">启用或停用目标语言后请先保存设置。自动翻译只补齐缺失项，不覆盖当前输入框中已有译文。</p>
            <?php foreach ( $available as $language => $definition ) : ?>
                <p data-inlineamp-language-fields="<?php echo esc_attr($language); ?>" <?php echo ($language === $settings['default_language'] || ! in_array($language, $settings['enabled_languages'], true)) ? 'hidden' : ''; ?>>
                    <label for="inlineamp-string-translations-<?php echo esc_attr($language); ?>"><strong><?php echo esc_html($definition['label']); ?></strong></label><br />
                    <textarea class="code" id="inlineamp-string-translations-<?php echo esc_attr($language); ?>" name="string_translations[<?php echo esc_attr($language); ?>]" placeholder="My Blog = 我的博客&#10;Home = 首页&#10;Recent Posts = 最新文章"><?php echo esc_textarea(isset($settings['string_translations'][$language]) ? $settings['string_translations'][$language] : ''); ?></textarea>
                </p>
            <?php endforeach; ?>
            <?php submit_button('保存语言与翻译设置'); ?>
        </form>

        <section class="inlineamp-card">
            <h2>无法翻译</h2>
            <p class="description">以下内容的首次请求与 1 次重试均失败，已不再自动或批量重试。可在这里再次触发自动翻译，也可直接填写译文。</p>
            <?php if ( empty($blocked_translations) ) : ?>
                <p>暂无无法翻译的内容。</p>
            <?php else : ?>
                <div class="inlineamp-table-wrap">
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>文章</th>
                                <th>目标语言</th>
                                <th>失败原因</th>
                                <th>失败时间</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $blocked_translations as $blocked ) : ?>
                                <tr class="inlineamp-blocked-row" data-post-id="<?php echo esc_attr($blocked['post_id']); ?>" data-language="<?php echo esc_attr($blocked['language']); ?>">
                                    <td><a href="<?php echo esc_url(get_edit_post_link($blocked['post_id'])); ?>"><?php echo esc_html(get_the_title($blocked['post_id'])); ?></a></td>
                                    <td><?php echo esc_html(isset($available[$blocked['language']]) ? $available[$blocked['language']]['label'] : strtoupper($blocked['language'])); ?></td>
                                    <td><?php echo esc_html($blocked['message']); ?></td>
                                    <td><?php echo esc_html(date_i18n('Y-m-d H:i:s', $blocked['failed_at'])); ?></td>
                                    <td>
                                        <button type="button" class="button button-primary inlineamp-retry-blocked" data-post-id="<?php echo esc_attr($blocked['post_id']); ?>" data-language="<?php echo esc_attr($blocked['language']); ?>">手动重试</button>
                                        <button type="button" class="button inlineamp-manual-translation inlineamp-manual-button" data-post-id="<?php echo esc_attr($blocked['post_id']); ?>" data-language="<?php echo esc_attr($blocked['language']); ?>">手动填写翻译</button>
                                        <span class="inlineamp-row-notice" aria-live="polite"></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <dialog class="inlineamp-manual-dialog" id="inlineamp-manual-dialog">
            <form method="dialog" class="inlineamp-manual-form">
                <h2>手动填写翻译</h2>
                <p class="description" id="inlineamp-manual-language"></p>
                <div class="inlineamp-manual-grid">
                    <section>
                        <h3>原文</h3>
                        <label>标题</label><pre class="inlineamp-manual-source" data-manual-source="title"></pre>
                        <label>摘要</label><pre class="inlineamp-manual-source" data-manual-source="excerpt"></pre>
                        <label>正文</label><pre class="inlineamp-manual-source" data-manual-source="content"></pre>
                        <label>分类（每行一项）</label><pre class="inlineamp-manual-source" data-manual-source="categories"></pre>
                        <label>标签（每行一项）</label><pre class="inlineamp-manual-source" data-manual-source="tags"></pre>
                    </section>
                    <section>
                        <h3>译文</h3>
                        <label for="inlineamp-manual-title">标题</label>
                        <input type="text" id="inlineamp-manual-title" name="title" required />
                        <label for="inlineamp-manual-excerpt">摘要</label>
                        <textarea id="inlineamp-manual-excerpt" name="excerpt"></textarea>
                        <label for="inlineamp-manual-content">正文</label>
                        <textarea class="inlineamp-manual-content" id="inlineamp-manual-content" name="content" required></textarea>
                        <label for="inlineamp-manual-categories">分类（每行一项，顺序与原文一致）</label>
                        <textarea id="inlineamp-manual-categories" name="categories"></textarea>
                        <label for="inlineamp-manual-tags">标签（每行一项，顺序与原文一致）</label>
                        <textarea id="inlineamp-manual-tags" name="tags"></textarea>
                    </section>
                </div>
                <div class="inlineamp-manual-actions">
                    <button type="submit" class="button button-primary inlineamp-manual-save">保存翻译</button>
                    <button type="button" class="button inlineamp-manual-close">取消</button>
                    <span class="inlineamp-manual-notice" aria-live="polite"></span>
                </div>
            </form>
        </dialog>

        <section class="inlineamp-card">
            <h2>文章与页面翻译状态</h2>
            <p class="description">这里显示最近 100 项已发布的公开文章和页面，不包含私密内容。已翻译内容只会在来源内容、标题、摘要、分类或标签未发生变化时使用。</p>
            <div class="inlineamp-table-wrap">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>内容</th>
                            <th>类型</th>
                            <?php foreach ( inlineamp_enabled_languages() as $language ) : ?>
                                <?php if ( $language !== $settings['default_language'] ) : ?>
                                    <th><?php echo esc_html($available[$language]['label']); ?></th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $posts as $post ) : ?>
                            <tr data-translation-row="<?php echo esc_attr($post->ID); ?>">
                                <td><a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>"><?php echo esc_html(get_the_title($post)); ?></a></td>
                                <td><?php echo 'page' === $post->post_type ? '页面' : '文章'; ?></td>
                                <?php foreach ( inlineamp_enabled_languages() as $language ) : ?>
                                    <?php if ( $language === $settings['default_language'] ) continue; ?>
                                    <?php $status = inlineamp_post_translation_status($post->ID, $language); ?>
                                    <td class="inlineamp-status-<?php echo esc_attr($status); ?>" data-post-language="<?php echo esc_attr($post->ID . '-' . $language); ?>">
                                        <?php
                                        echo esc_html(array(
                                            'translated' => '已翻译',
                                            'stale' => '原文已更新',
                                            'failed' => '无法翻译',
                                            'missing' => '未翻译',
                                        )[$status]);
                                        ?>
                                    </td>
                                <?php endforeach; ?>
                                <td>
                                    <button type="button" class="button inlineamp-translate-post" data-post-id="<?php echo esc_attr($post->ID); ?>">翻译此篇</button>
                                    <button type="button" class="button-link-delete inlineamp-reset-post" data-post-id="<?php echo esc_attr($post->ID); ?>">重置翻译</button>
                                    <div class="inlineamp-row-progress" hidden>
                                        <div class="inlineamp-row-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                            <div class="inlineamp-row-progress-bar"></div>
                                        </div>
                                        <span class="inlineamp-row-progress-text"></span>
                                        <button type="button" class="button-link-delete inlineamp-row-cancel">中止翻译</button>
                                    </div>
                                    <span class="inlineamp-row-notice" aria-live="polite"></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="inlineamp-card">
            <h2>最近错误</h2>
            <?php if ( empty($errors) ) : ?>
                <p>暂无错误。</p>
            <?php else : ?>
                <ol>
                    <?php foreach ( $errors as $error ) : ?>
                        <li>
                            <?php echo esc_html(date_i18n('Y-m-d H:i:s', $error['time'])); ?>：
                            <a href="<?php echo esc_url(get_edit_post_link($error['post_id'])); ?>"><?php echo esc_html(get_the_title($error['post_id'])); ?></a>
                            （<?php echo esc_html(strtoupper($error['language'])); ?>）—
                            <?php echo esc_html($error['message']); ?>
                            <details style="margin:8px 0 16px">
                                <summary>查看 DeepSeek 请求结果</summary>
                                <p>
                                    <strong>错误码：</strong><?php echo esc_html(isset($error['code']) ? $error['code'] : ''); ?><br>
                                    <strong>模型：</strong><?php echo esc_html(isset($error['model']) ? $error['model'] : ''); ?><br>
                                    <strong>HTTP：</strong><?php echo esc_html(isset($error['http_status']) ? $error['http_status'] : 0); ?>
                                </p>
                                <strong>响应头</strong>
                                <pre style="max-height:180px;overflow:auto;white-space:pre-wrap"><?php echo esc_html(wp_json_encode(isset($error['response_headers']) ? $error['response_headers'] : array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
                                <strong>响应正文</strong>
                                <pre style="max-height:360px;overflow:auto;white-space:pre-wrap"><?php echo esc_html(isset($error['response_body']) ? $error['response_body'] : ''); ?></pre>
                            </details>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('确定删除全部翻译结果并恢复初始状态吗？');">
            <input type="hidden" name="action" value="inlineamp_reset_translations" />
            <?php wp_nonce_field('inlineamp_reset_translations'); ?>
            <?php submit_button('重置全部翻译结果', 'delete', 'submit', false); ?>
        </form>
    </div>
    <?php
}

function inlineamp_translation_meta_box() {
    if ( ! current_user_can('manage_options') ) {
        return;
    }
    foreach ( inlineamp_translatable_post_types() as $post_type ) {
        add_meta_box(
            'inlineamp-translation',
            '翻译',
            'inlineamp_translation_meta_box_html',
            $post_type,
            'side',
            'default'
        );
    }
}
add_action('add_meta_boxes', 'inlineamp_translation_meta_box');

function inlineamp_translation_meta_box_html($post) {
    $settings = inlineamp_i18n_settings();
    $languages = inlineamp_available_languages();
    echo '<ul>';
    foreach ( inlineamp_enabled_languages() as $language ) {
        if ( $language === $settings['default_language'] ) {
            continue;
        }
        $status = inlineamp_post_translation_status($post->ID, $language);
        printf(
            '<li>%s：<span class="inlineamp-status-%s">%s</span></li>',
            esc_html($languages[$language]['label']),
            esc_attr($status),
            esc_html(
                'translated' === $status
                    ? '已翻译'
                    : ('stale' === $status ? '原文已更新' : ('failed' === $status ? '无法翻译' : '未翻译'))
            )
        );
    }
    echo '</ul>';
    if ( 'publish' === $post->post_status ) {
        ?>
        <div data-translation-panel="<?php echo esc_attr($post->ID); ?>">
            <button type="button" class="button inlineamp-translate-post" data-post-id="<?php echo esc_attr($post->ID); ?>">翻译此内容</button>
            <div class="inlineamp-row-progress" hidden style="margin-top:8px">
                <div class="inlineamp-row-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="height:8px;background:#dcdcde;border-radius:4px;overflow:hidden">
                    <div class="inlineamp-row-progress-bar" style="height:100%;width:0;background:#2271b1"></div>
                </div>
                <span class="inlineamp-row-progress-text" style="display:block;margin-top:5px"></span>
                <button type="button" class="button-link-delete inlineamp-row-cancel">中止翻译</button>
            </div>
        </div>
        <?php
        printf(
            '<a class="button" href="%s">查看翻译进度</a>',
            esc_url(admin_url('admin.php?page=inlineamp-translations'))
        );
    } else {
        echo '<p>发布内容后可发起翻译。</p>';
    }
}
