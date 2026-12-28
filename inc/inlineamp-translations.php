<?php

function inlineamp_attach_translation_log_marker($error) {
    if ( is_wp_error($error) ) {
        $error->add_data(array('logged' => true), $error->get_error_code());
    }
    return $error;
}

function inlineamp_translation_source_hash($post) {
    $categories = array();
    $tags = array();
    foreach ( wp_get_post_categories($post->ID, array('fields' => 'names')) as $name ) {
        $categories[] = $name;
    }
    foreach ( wp_get_post_tags($post->ID, array('fields' => 'names')) as $name ) {
        $tags[] = $name;
    }

    return hash('sha256', wp_json_encode(array(
        'title' => $post->post_title,
        'content' => $post->post_content,
        'excerpt' => $post->post_excerpt,
        'categories' => $categories,
        'tags' => $tags,
        'default_language' => inlineamp_default_language(),
    )));
}

function inlineamp_get_post_translations($post_id) {
    $translations = get_post_meta($post_id, '_inlineamp_translations', true);
    return is_array($translations) ? $translations : array();
}

function inlineamp_translatable_post_types() {
    return array('post', 'page');
}

function inlineamp_is_translatable_post($post_id) {
    $post = get_post($post_id);
    return $post
        && in_array($post->post_type, inlineamp_translatable_post_types(), true)
        && 'publish' === $post->post_status;
}

function inlineamp_get_post_translation($post_id, $language = null) {
    $language = $language ?: inlineamp_current_language();
    if ( $language === inlineamp_default_language() || ! inlineamp_is_translatable_post($post_id) ) {
        return false;
    }

    $post = get_post($post_id);
    $translations = inlineamp_get_post_translations($post_id);
    if ( ! $post || empty($translations[$language]) || empty($translations[$language]['source_hash']) ) {
        return false;
    }
    if ( ! hash_equals(inlineamp_translation_source_hash($post), $translations[$language]['source_hash']) ) {
        return false;
    }

    return $translations[$language];
}

function inlineamp_visible_translated_post_ids($language = null) {
    static $cache = array();

    $language = $language ?: inlineamp_current_language();
    if ( $language === inlineamp_default_language() ) {
        return array();
    }
    if ( isset($cache[$language]) ) {
        return $cache[$language];
    }

    $post_ids = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'suppress_filters' => true,
        'inlineamp_skip_translation_visibility' => true,
    ));
    $visible = array();
    foreach ( $post_ids as $post_id ) {
        if ( 'translated' === inlineamp_post_translation_status($post_id, $language) ) {
            $visible[] = (int) $post_id;
        }
    }
    $cache[$language] = $visible;
    return $visible;
}

function inlineamp_filter_untranslated_posts($query) {
    if ( is_admin() || $query->get('inlineamp_skip_translation_visibility') || inlineamp_current_language() === inlineamp_default_language() ) {
        return;
    }
    $post_types = $query->get('post_type');
    $post_types = '' === $post_types ? array('post') : (array) $post_types;
    if ( 1 !== count($post_types) || 'post' !== reset($post_types) ) {
        return;
    }

    $visible = inlineamp_visible_translated_post_ids();
    $existing = array_values(array_filter(array_map('absint', (array) $query->get('post__in'))));
    $filtered = empty($existing) ? $visible : array_values(array_intersect($existing, $visible));
    $query->set('post__in', empty($filtered) ? array(0) : $filtered);
}
add_action('pre_get_posts', 'inlineamp_filter_untranslated_posts', 30);

function inlineamp_filter_adjacent_post_where($where) {
    if ( is_admin() || inlineamp_current_language() === inlineamp_default_language() ) {
        return $where;
    }
    $visible = inlineamp_visible_translated_post_ids();
    if ( empty($visible) ) {
        return $where . ' AND 1=0';
    }
    return $where . " AND p.ID IN (" . implode(',', array_map('absint', $visible)) . ')';
}
add_filter('get_previous_post_where', 'inlineamp_filter_adjacent_post_where', 30);
add_filter('get_next_post_where', 'inlineamp_filter_adjacent_post_where', 30);

function inlineamp_enforce_single_translation_visibility() {
    if ( is_admin() || inlineamp_current_language() === inlineamp_default_language()
        || ! is_singular(inlineamp_translatable_post_types()) ) {
        return;
    }
    $post_id = get_queried_object_id();
    if ( inlineamp_get_post_translation($post_id) ) {
        return;
    }

    global $wp_query;
    $wp_query->set_404();
    status_header(404);
    nocache_headers();
}
add_action('template_redirect', 'inlineamp_enforce_single_translation_visibility', 20);

function inlineamp_filter_translated_title($title, $post_id) {
    if ( is_admin() || inlineamp_current_language() === inlineamp_default_language() ) {
        return $title;
    }
    $translation = inlineamp_get_post_translation($post_id);
    return $translation && isset($translation['title']) ? $translation['title'] : $title;
}
add_filter('the_title', 'inlineamp_filter_translated_title', 20, 2);

function inlineamp_filter_translated_content($content) {
    if ( is_admin() || inlineamp_current_language() === inlineamp_default_language() || ! in_the_loop() ) {
        return $content;
    }
    $translation = inlineamp_get_post_translation(get_the_ID());
    return $translation && isset($translation['content']) ? $translation['content'] : $content;
}
add_filter('the_content', 'inlineamp_filter_translated_content', 0);

function inlineamp_filter_translated_excerpt($excerpt) {
    if ( is_admin() || inlineamp_current_language() === inlineamp_default_language() || ! in_the_loop() ) {
        return $excerpt;
    }
    $translation = inlineamp_get_post_translation(get_the_ID());
    return $translation && isset($translation['excerpt']) ? $translation['excerpt'] : $excerpt;
}
add_filter('get_the_excerpt', 'inlineamp_filter_translated_excerpt', 20);

function inlineamp_parse_glossary($language) {
    $settings = inlineamp_i18n_settings();
    $raw = isset($settings['glossaries'][$language]) ? $settings['glossaries'][$language] : '';
    $glossary = array();
    foreach ( preg_split('/\r\n|\r|\n/', (string) $raw) as $line ) {
        $line = trim($line);
        if ( '' === $line || 0 === strpos($line, '#') || false === strpos($line, '=') ) {
            continue;
        }
        $parts = explode('=', $line, 2);
        $source = trim($parts[0]);
        $target = isset($parts[1]) ? trim($parts[1]) : '';
        if ( '' !== $source && '' !== $target ) {
            $glossary[$source] = $target;
        }
    }
    return $glossary;
}

function inlineamp_normalize_discovered_glossary($terms) {
    $normalized = array();
    if ( ! is_array($terms) ) {
        return false;
    }

    if ( isset($terms['source']) || isset($terms['target']) ) {
        $terms = array($terms);
    }
    foreach ( $terms as $key => $term ) {
        if ( is_array($term) ) {
            if ( ! isset($term['source']) || ! isset($term['target']) || ! is_scalar($term['source']) || ! is_scalar($term['target']) ) {
                return false;
            }
            $source = trim(sanitize_text_field((string) $term['source']));
            $target = trim(sanitize_text_field((string) $term['target']));
        } elseif ( is_scalar($term) ) {
            $source = trim(sanitize_text_field((string) $key));
            $target = trim(sanitize_text_field((string) $term));
        } else {
            return false;
        }
        if ( '' !== $source && '' !== $target ) {
            $normalized[$source] = $target;
        }
    }

    return $normalized;
}

function inlineamp_merge_discovered_glossary($language, $terms) {
    if ( empty($terms) ) {
        return array();
    }
    $settings = inlineamp_i18n_settings();
    $raw = isset($settings['glossaries'][$language]) ? (string) $settings['glossaries'][$language] : '';
    $existing = inlineamp_parse_glossary($language);
    $new_lines = array();

    foreach ( $terms as $source => $target ) {
        if ( ! array_key_exists($source, $existing) ) {
            $new_lines[] = $source . ' = ' . $target;
            $existing[$source] = $target;
        }
    }
    if ( empty($new_lines) ) {
        return array();
    }

    $settings['glossaries'][$language] = trim($raw . "\n" . implode("\n", $new_lines));
    if ( ! update_option('inlineamp_i18n_settings', $settings) ) {
        return new WP_Error('glossary_save_failed', '自动提取的术语未能保存到术语表。');
    }
    return $new_lines;
}

function inlineamp_translate_post($post_id, $language, $queue_epoch = null) {
    $settings = inlineamp_i18n_settings();
    $languages = inlineamp_available_languages();
    $post = get_post($post_id);

    if ( ! inlineamp_is_translatable_post($post_id) ) {
        return new WP_Error('invalid_post', '只能翻译已发布的文章和页面。');
    }
    if ( ! isset($languages[$language]) || $language === $settings['default_language'] ) {
        return new WP_Error('invalid_language', '无效的目标语言。');
    }
    if ( empty($settings['api_key']) ) {
        return new WP_Error('missing_api_key', '请先配置 DeepSeek API Key。');
    }

    $existing = inlineamp_get_post_translation($post_id, $language);
    if ( $existing ) {
        return $existing;
    }

    $categories = wp_get_post_categories($post_id, array('fields' => 'names'));
    $tags = wp_get_post_tags($post_id, array('fields' => 'names'));
    $excerpt = has_excerpt($post)
        ? $post->post_excerpt
        : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 150);
    $glossary = inlineamp_parse_glossary($language);
    $prompt = array(
        'Return one valid JSON object only, without Markdown fences or commentary.',
        'Translate the supplied WordPress post or page and use the source and target languages specified at the end of this prompt.',
        'Keep the HTML structure, links, image URLs, shortcodes, CSS classes, code blocks, and placeholders unchanged.',
        'Translate human-readable title, excerpt, content, category names, and tag names.',
        'If excerpt is empty, translate it as an empty string; if categories or tags are empty, return empty arrays.',
        'Required keys: title, excerpt, content, categories, tags, terminology.',
        'The categories and tags values must be arrays in the same order as the source.',
        'The terminology value must be an array of objects with scalar source and target fields. Include only people, places, product names, brands, organizations, works, and proper or fixed expressions that need consistent translation.',
        'Do not include ordinary category or tag names in terminology unless they are proper names. Return an empty terminology array when the source contains none.',
        'If a phrase is code, URL, product name, or already in the target language, preserve it.',
        'Source JSON: ' . wp_json_encode(array(
            'title' => $post->post_title,
            'excerpt' => $excerpt,
            'content' => $post->post_content,
            'categories' => $categories,
            'tags' => $tags,
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'Translation parameters: source language = ' . $languages[$settings['default_language']]['name']
            . '; target language = ' . $languages[$language]['name']
            . '; fixed terminology JSON (source=>target) = '
            . wp_json_encode($glossary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
                    array('role' => 'system', 'content' => 'You are a precise website translator. Output the final translation as valid JSON only.'),
                    array('role' => 'user', 'content' => implode("\n\n", $prompt)),
                ),
                'temperature' => 0.2,
                'max_tokens' => 64000,
                'response_format' => array('type' => 'json_object'),
                'stream' => false,
            )),
        )
    );

    if ( is_wp_error($response) ) {
        if ( null !== $queue_epoch && inlineamp_translation_request_cancelled($queue_epoch) ) {
            return new WP_Error('translation_cancelled', '翻译已被中止，返回结果不会被保存。');
        }
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => $response->get_error_code(),
            'message' => $response->get_error_message(),
            'model' => $settings['model'],
            'http_status' => 0,
            'response_headers' => array(),
            'response_body' => '',
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('api_request_failed', $response->get_error_message()));
    }
    $status = (int) wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    if ( $status < 200 || $status >= 300 ) {
        $decoded_error = json_decode($body, true);
        $message = isset($decoded_error['error']['message']) ? $decoded_error['error']['message'] : 'DeepSeek 请求失败（HTTP ' . $status . '）。';
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => 'api_http_error',
            'message' => sanitize_text_field($message),
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('api_http_error', sanitize_text_field($message)));
    }

    $decoded = json_decode($body, true);
    $finish_reason = isset($decoded['choices'][0]['finish_reason'])
        ? sanitize_text_field($decoded['choices'][0]['finish_reason'])
        : '';
    $message = isset($decoded['choices'][0]['message']) ? $decoded['choices'][0]['message'] : array();
    if ( ! is_array($decoded) || empty($message) || empty($message['content']) ) {
        $error_message = 'DeepSeek 返回内容为空或格式无效。';
        if ( 'length' === $finish_reason ) {
            $error_message = 'DeepSeek 在达到输出上限前仅返回了推理内容，未生成翻译 JSON；请缩短文章、压缩提示或更换模型。';
        }
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => 'invalid_api_response',
            'message' => $error_message,
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('invalid_api_response', $error_message));
    }
    $translated = inlineamp_decode_translation_content($message);
    if ( false === $translated ) {
        $error_message = 'length' === $finish_reason
            ? 'DeepSeek 返回在输出上限处被截断，未形成完整的翻译 JSON；请缩短文章或更换模型。'
            : 'DeepSeek 未返回要求的翻译字段。';
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => 'invalid_translation',
            'message' => $error_message,
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('invalid_translation', $error_message));
    }
    if ( ! is_scalar($translated['title']) || ! is_scalar($translated['content']) || ! is_scalar($translated['excerpt']) ) {
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => 'invalid_translation_fields',
            'message' => 'DeepSeek 返回的标题、摘要或正文不是文本。',
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('invalid_translation', 'DeepSeek 返回的标题、摘要或正文不是文本。'));
    }
    if ( ! is_array($translated['categories']) || ! is_array($translated['tags']) ) {
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => 'invalid_taxonomy_translation',
            'message' => '分类或标签翻译格式无效。',
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('invalid_taxonomy_translation', '分类或标签翻译格式无效。'));
    }
    if ( count($translated['categories']) !== count($categories) || count($translated['tags']) !== count($tags) ) {
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => 'invalid_taxonomy_count',
            'message' => '分类或标签翻译数量与原文不一致。',
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('invalid_taxonomy_translation', '分类或标签翻译数量与原文不一致。'));
    }
    foreach ( array_merge($translated['categories'], $translated['tags']) as $translated_term ) {
        if ( ! is_scalar($translated_term) ) {
            inlineamp_log_translation_error($post_id, $language, array(
                'code' => 'invalid_taxonomy_value',
                'message' => '分类或标签翻译包含非文本内容。',
                'model' => $settings['model'],
                'http_status' => $status,
                'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
                'response_body' => $body,
            ));
            return inlineamp_attach_translation_log_marker(new WP_Error('invalid_taxonomy_translation', '分类或标签翻译包含非文本内容。'));
        }
    }
    if ( null !== $queue_epoch ) {
        $current_queue = inlineamp_translation_queue();
        if ( ! empty($current_queue['cancel_requested']) || (int) $current_queue['epoch'] !== (int) $queue_epoch ) {
            return new WP_Error('translation_cancelled', '翻译已被中止，远程结果未保存。');
        }
    }

    $discovered_terms = inlineamp_normalize_discovered_glossary($translated['terminology']);
    if ( false === $discovered_terms ) {
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => 'invalid_terminology',
            'message' => 'DeepSeek 返回的术语表格式无效。',
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker(new WP_Error('invalid_terminology', 'DeepSeek 返回的术语表格式无效。'));
    }
    $glossary_result = inlineamp_merge_discovered_glossary($language, $discovered_terms);
    if ( is_wp_error($glossary_result) ) {
        inlineamp_log_translation_error($post_id, $language, array(
            'code' => $glossary_result->get_error_code(),
            'message' => $glossary_result->get_error_message(),
            'model' => $settings['model'],
            'http_status' => $status,
            'response_headers' => wp_remote_retrieve_headers($response)->getAll(),
            'response_body' => $body,
        ));
        return inlineamp_attach_translation_log_marker($glossary_result);
    }

    $translated_categories = inlineamp_sanitize_translation_strings($translated['categories']);
    $translated_tags = inlineamp_sanitize_translation_strings($translated['tags']);
    $saved = array(
        'title' => sanitize_text_field($translated['title']),
        'excerpt' => sanitize_textarea_field($translated['excerpt']),
        'content' => wp_kses_post($translated['content']),
        'categories' => $translated_categories,
        'tags' => $translated_tags,
        'translated_at' => time(),
        'source_hash' => inlineamp_translation_source_hash($post),
    );
    $translations = inlineamp_get_post_translations($post_id);
    $translations[$language] = $saved;
    update_post_meta($post_id, '_inlineamp_translations', $translations);
    inlineamp_merge_term_translations($language, $categories, $saved['categories']);
    inlineamp_merge_term_translations($language, $tags, $saved['tags']);

    return $saved;
}

function inlineamp_log_translation_error($post_id, $language, $details) {
    $errors = get_option('inlineamp_translation_errors', array());
    if ( ! is_array($errors) ) {
        $errors = array();
    }
    $details = wp_parse_args($details, array(
        'code' => '',
        'message' => '',
        'model' => 'deepseek-flash',
        'http_status' => 0,
        'response_headers' => array(),
        'response_body' => '',
    ));
    array_unshift($errors, array(
        'post_id' => absint($post_id),
        'language' => sanitize_key($language),
        'code' => sanitize_text_field($details['code']),
        'message' => sanitize_text_field($details['message']),
        'model' => sanitize_text_field($details['model']),
        'http_status' => absint($details['http_status']),
        'response_headers' => inlineamp_sanitize_response_for_log($details['response_headers']),
        'response_body' => inlineamp_truncate_response_for_log($details['response_body']),
        'time' => time(),
    ));
    update_option('inlineamp_translation_errors', array_slice($errors, 0, 30), false);
}

function inlineamp_sanitize_response_for_log($headers) {
    $sanitized = array();
    if ( ! is_array($headers) ) {
        return $sanitized;
    }
    foreach ( $headers as $name => $value ) {
        $name = sanitize_text_field((string) $name);
        if ( preg_match('/authorization|cookie|token|api[-_ ]?key/i', $name) ) {
            $sanitized[$name] = '[redacted]';
            continue;
        }
        $sanitized[$name] = is_array($value)
            ? implode(', ', array_map('sanitize_text_field', $value))
            : sanitize_text_field((string) $value);
    }
    return $sanitized;
}

function inlineamp_truncate_response_for_log($body) {
    $body = preg_replace('/(sk-[a-z0-9_-]{10,})/i', '[redacted]', (string) $body);
    if ( strlen($body) > 100000 ) {
        return substr($body, 0, 100000) . "\n...[truncated]";
    }
    return $body;
}

function inlineamp_translation_request_cancelled($epoch) {
    global $wpdb;
    $serialized = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            'inlineamp_translation_queue'
        )
    );
    $queue = maybe_unserialize($serialized);
    if ( ! is_array($queue) || ! isset($queue['epoch']) ) {
        return true;
    }
    return ! empty($queue['cancel_requested'])
        || 'cancelled' === $queue['status']
        || (int) $queue['epoch'] !== (int) $epoch;
}

function inlineamp_decode_translation_content($message) {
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
        if ( '' === $candidate ) {
            continue;
        }
        $start = strpos($candidate, '{');
        $end = strrpos($candidate, '}');
        if ( false !== $start && false !== $end && $end >= $start ) {
            $candidate = substr($candidate, $start, $end - $start + 1);
        }
        $translated = json_decode($candidate, true);
        if ( ! is_array($translated) ) {
            continue;
        }
        foreach ( array('translation', 'result', 'data', 'post') as $wrapper ) {
            if ( isset($translated[$wrapper]) && is_array($translated[$wrapper]) ) {
                $translated = $translated[$wrapper];
            }
        }
        $required = array('title', 'excerpt', 'content', 'categories', 'tags', 'terminology');
        $valid = true;
        foreach ( $required as $key ) {
            if ( ! array_key_exists($key, $translated) ) {
                $valid = false;
                break;
            }
        }
        if ( $valid ) {
            return $translated;
        }
    }
    return false;
}

function inlineamp_sanitize_translation_strings($values) {
    $sanitized = array();
    foreach ( $values as $value ) {
        if ( ! is_scalar($value) ) {
            return array();
        }
        $sanitized[] = sanitize_text_field((string) $value);
    }
    return $sanitized;
}

function inlineamp_merge_term_translations($language, $source_names, $translated_names) {
    $translations = get_option('inlineamp_term_translations', array());
    if ( ! is_array($translations) ) {
        $translations = array();
    }
    if ( ! isset($translations[$language]) ) {
        $translations[$language] = array();
    }
    foreach ( (array) $source_names as $index => $source_name ) {
        if ( isset($translated_names[$index]) && '' !== $translated_names[$index] ) {
            $translations[$language][(string) $source_name] = $translated_names[$index];
        }
    }
    update_option('inlineamp_term_translations', $translations);
}

function inlineamp_save_manual_post_translation($post_id, $language, $data) {
    $settings = inlineamp_i18n_settings();
    $languages = inlineamp_available_languages();
    if ( ! inlineamp_is_translatable_post($post_id) ) {
        return new WP_Error('invalid_post', '只能为已发布的公开文章或页面填写翻译。');
    }
    if ( ! isset($languages[$language]) || $language === $settings['default_language']
        || ! in_array($language, $settings['enabled_languages'], true) ) {
        return new WP_Error('invalid_language', '无效或未启用的目标语言。');
    }
    if ( ! isset($data['title'], $data['excerpt'], $data['content'], $data['categories'], $data['tags'])
        || ! is_scalar($data['title']) || ! is_scalar($data['excerpt']) || ! is_scalar($data['content'])
        || ! is_array($data['categories']) || ! is_array($data['tags']) ) {
        return new WP_Error('invalid_translation', '翻译内容不完整。');
    }

    $post = get_post($post_id);
    $categories = wp_get_post_categories($post_id, array('fields' => 'names'));
    $tags = wp_get_post_tags($post_id, array('fields' => 'names'));
    if ( count($data['categories']) !== count($categories) || count($data['tags']) !== count($tags) ) {
        return new WP_Error('invalid_taxonomy_translation', '分类或标签翻译数量与原文不一致。');
    }

    $title = sanitize_text_field((string) $data['title']);
    $content = wp_kses_post((string) $data['content']);
    if ( '' === $title || '' === trim($content) ) {
        return new WP_Error('empty_translation', '译文标题和正文不能为空。');
    }
    $translated_categories = inlineamp_sanitize_translation_strings($data['categories']);
    $translated_tags = inlineamp_sanitize_translation_strings($data['tags']);
    if ( count($translated_categories) !== count($categories) || count($translated_tags) !== count($tags) ) {
        return new WP_Error('invalid_taxonomy_translation', '分类或标签翻译包含无效内容。');
    }
    foreach ( array_merge($translated_categories, $translated_tags) as $translated_term ) {
        if ( '' === $translated_term ) {
            return new WP_Error('empty_taxonomy_translation', '请为每个分类和标签填写译文。');
        }
    }

    $saved = array(
        'title' => $title,
        'excerpt' => sanitize_textarea_field((string) $data['excerpt']),
        'content' => $content,
        'categories' => $translated_categories,
        'tags' => $translated_tags,
        'translated_at' => time(),
        'source_hash' => inlineamp_translation_source_hash($post),
    );
    $translations = inlineamp_get_post_translations($post_id);
    $translations[$language] = $saved;
    update_post_meta($post_id, '_inlineamp_translations', $translations);
    inlineamp_clear_translation_failure($post_id, $language);
    inlineamp_merge_term_translations($language, $categories, $saved['categories']);
    inlineamp_merge_term_translations($language, $tags, $saved['tags']);

    return $saved;
}

function inlineamp_translate_term_name($name) {
    if ( is_admin() || inlineamp_current_language() === inlineamp_default_language() ) {
        return $name;
    }
    $translations = get_option('inlineamp_term_translations', array());
    $language = inlineamp_current_language();
    if ( isset($translations[$language][$name]) ) {
        return $translations[$language][$name];
    }
    return inlineamp_translate_frontend_string($name);
}

function inlineamp_filter_term_name($name) {
    return inlineamp_translate_term_name($name);
}
add_filter('single_cat_title', 'inlineamp_filter_term_name', 20);
add_filter('single_tag_title', 'inlineamp_filter_term_name', 20);
add_filter('list_cats', 'inlineamp_filter_term_name', 20);

function inlineamp_post_translation_status($post_id, $language) {
    $post = get_post($post_id);
    if ( ! $post || ! inlineamp_is_translatable_post($post_id) ) {
        return 'missing';
    }
    if ( inlineamp_is_translation_blocked($post_id, $language) ) {
        return 'failed';
    }
    $translations = inlineamp_get_post_translations($post_id);
    if ( empty($translations[$language]) ) {
        return 'missing';
    }
    if ( empty($translations[$language]['source_hash']) || inlineamp_translation_source_hash($post) !== $translations[$language]['source_hash'] ) {
        return 'stale';
    }
    return 'translated';
}

function inlineamp_translation_stats() {
    $default = inlineamp_default_language();
    $languages = inlineamp_available_languages();
    $query = new WP_Query(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ));
    $total = count($query->posts);
    $stats = array();
    foreach ( inlineamp_enabled_languages() as $language ) {
        $stats[$language] = array(
            'label' => $languages[$language]['label'],
            'translated' => 0,
            'stale' => 0,
            'total' => $total,
        );
        if ( $language === $default ) {
            $stats[$language]['translated'] = $total;
            continue;
        }
        foreach ( $query->posts as $post_id ) {
            $status = inlineamp_post_translation_status($post_id, $language);
            if ( 'translated' === $status ) {
                $stats[$language]['translated']++;
            } elseif ( 'stale' === $status ) {
                $stats[$language]['stale']++;
            }
        }
    }
    return $stats;
}

function inlineamp_build_translation_tasks($post_ids, $languages, $only_missing = true) {
    $post_ids = array_values(array_unique(array_map('absint', (array) $post_ids)));
    $languages = array_values(array_unique((array) $languages));
    $available = inlineamp_available_languages();
    $tasks = array();
    foreach ( $post_ids as $post_id ) {
        if ( ! $post_id || ! inlineamp_is_translatable_post($post_id) ) {
            continue;
        }
        foreach ( $languages as $language ) {
            if ( ! isset($available[$language]) || $language === inlineamp_default_language() ) {
                continue;
            }
            if ( $only_missing && 'translated' === inlineamp_post_translation_status($post_id, $language) ) {
                continue;
            }
            if ( $only_missing && inlineamp_is_translation_blocked($post_id, $language) ) {
                continue;
            }
            $tasks[] = array('post_id' => $post_id, 'language' => $language);
        }
    }
    return $tasks;
}

function inlineamp_translation_failures($post_id) {
    $failures = get_post_meta($post_id, '_inlineamp_translation_failures', true);
    return is_array($failures) ? $failures : array();
}

function inlineamp_is_translation_blocked($post_id, $language) {
    $failures = inlineamp_translation_failures($post_id);
    return ! empty($failures[$language]['blocked']);
}

function inlineamp_clear_translation_failure($post_id, $language = '') {
    if ( '' === $language ) {
        delete_post_meta($post_id, '_inlineamp_translation_failures');
        return;
    }
    $failures = inlineamp_translation_failures($post_id);
    unset($failures[$language]);
    if ( empty($failures) ) {
        delete_post_meta($post_id, '_inlineamp_translation_failures');
    } else {
        update_post_meta($post_id, '_inlineamp_translation_failures', $failures);
    }
}

function inlineamp_mark_translation_failed($post_id, $language, $message) {
    $failures = inlineamp_translation_failures($post_id);
    $failures[$language] = array(
        'blocked' => true,
        'attempts' => 2,
        'message' => sanitize_text_field($message),
        'failed_at' => time(),
    );
    update_post_meta($post_id, '_inlineamp_translation_failures', $failures);
}

function inlineamp_get_blocked_translations() {
    $post_ids = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_key' => '_inlineamp_translation_failures',
    ));
    $blocked = array();
    foreach ( $post_ids as $post_id ) {
        $failures = inlineamp_translation_failures($post_id);
        foreach ( $failures as $language => $failure ) {
            if ( ! empty($failure['blocked']) ) {
                $blocked[] = array_merge(
                    array('post_id' => $post_id, 'language' => $language),
                    $failure
                );
            }
        }
    }
    return $blocked;
}

function inlineamp_translation_queue($new_value = null) {
    $defaults = array(
        'status' => 'idle',
        'tasks' => array(),
        'cursor' => 0,
        'total' => 0,
        'completed' => 0,
        'failed' => 0,
        'cancel_requested' => false,
        'message' => '',
        'started_at' => 0,
        'finished_at' => 0,
        'epoch' => 0,
        'current_title' => '',
        'current_language' => '',
    );
    if ( null !== $new_value ) {
        $new_value = wp_parse_args($new_value, $defaults);
        update_option('inlineamp_translation_queue', $new_value, false);
        return $new_value;
    }
    $queue = get_option('inlineamp_translation_queue', array());
    return wp_parse_args(is_array($queue) ? $queue : array(), $defaults);
}

function inlineamp_start_translation_queue($post_ids, $languages) {
    $queue = inlineamp_translation_queue();
    if ( in_array($queue['status'], array('running', 'cancelling'), true) ) {
        return new WP_Error('queue_busy', '已有翻译任务正在运行，请先完成或中止。');
    }
    $tasks = inlineamp_build_translation_tasks($post_ids, $languages, true);
    if ( empty($tasks) ) {
        return new WP_Error('no_tasks', '没有需要翻译的内容。');
    }
    inlineamp_translation_queue(array(
        'status' => 'running',
        'tasks' => $tasks,
        'cursor' => 0,
        'total' => count($tasks),
        'completed' => 0,
        'failed' => 0,
        'cancel_requested' => false,
        'message' => '翻译任务已加入队列。',
        'started_at' => time(),
        'finished_at' => 0,
        'epoch' => (int) $queue['epoch'] + 1,
        'current_title' => '',
        'current_language' => '',
    ));
    return count($tasks);
}

function inlineamp_force_start_translation_queue($post_id, $language) {
    $languages = inlineamp_available_languages();
    $post_id = absint($post_id);
    if ( ! inlineamp_is_translatable_post($post_id) || ! isset($languages[$language]) || $language === inlineamp_default_language() ) {
        return new WP_Error('invalid_retry', '无法重试该翻译任务。');
    }
    inlineamp_clear_translation_failure($post_id, $language);
    return inlineamp_start_translation_queue_with_blocked($post_id, $language);
}

function inlineamp_start_translation_queue_with_blocked($post_id, $language) {
    $queue = inlineamp_translation_queue();
    if ( in_array($queue['status'], array('running', 'cancelling'), true) ) {
        return new WP_Error('queue_busy', '已有翻译任务正在运行，请先完成或中止。');
    }
    $tasks = array(array(
        'post_id' => absint($post_id),
        'language' => sanitize_key($language),
        'attempt' => 1,
    ));
    inlineamp_translation_queue(array(
        'status' => 'running',
        'tasks' => $tasks,
        'cursor' => 0,
        'total' => 1,
        'completed' => 0,
        'failed' => 0,
        'cancel_requested' => false,
        'message' => '无法翻译任务已重新加入队列。',
        'started_at' => time(),
        'finished_at' => 0,
        'epoch' => (int) $queue['epoch'] + 1,
        'current_title' => get_the_title($post_id),
        'current_language' => $language,
    ));
    return 1;
}

function inlineamp_process_one_translation_task($queue = null) {
    $queue = null === $queue ? inlineamp_translation_queue() : $queue;
    if ( get_transient('inlineamp_translation_task_lock') ) {
        return $queue;
    }
    if ( 'running' !== $queue['status'] || $queue['cancel_requested'] ) {
        if ( $queue['cancel_requested'] ) {
            $queue['status'] = 'cancelled';
            $queue['tasks'] = array();
            $queue['finished_at'] = time();
            $queue['message'] = '翻译已中止，已完成的结果已保留。';
            inlineamp_translation_queue($queue);
        }
        return $queue;
    }
    if ( $queue['cursor'] >= $queue['total'] ) {
        $queue['status'] = $queue['failed'] ? 'completed_with_errors' : 'completed';
        $queue['tasks'] = array();
        $queue['finished_at'] = time();
        $queue['message'] = sprintf('翻译完成：成功 %d，失败 %d。', $queue['completed'], $queue['failed']);
        inlineamp_translation_queue($queue);
        return $queue;
    }

    $task = $queue['tasks'][$queue['cursor']];
    $attempt = isset($task['attempt']) ? max(1, absint($task['attempt'])) : 1;
    $task_epoch = (int) $queue['epoch'];
    $queue['cursor']++;
    $queue['message'] = sprintf(
        '正在翻译《%s》 → %s%s',
        get_the_title($task['post_id']),
        strtoupper($task['language']),
        2 === $attempt ? '（第 2 次，最后一次重试）' : ''
    );
    $queue['current_title'] = get_the_title($task['post_id']);
    $queue['current_language'] = $task['language'];
    set_transient('inlineamp_translation_task_lock', $task_epoch, 3 * MINUTE_IN_SECONDS);
    inlineamp_translation_queue($queue);

    $result = inlineamp_translate_post($task['post_id'], $task['language'], $queue['epoch']);
    if ( (int) get_transient('inlineamp_translation_task_lock') === $task_epoch ) {
        delete_transient('inlineamp_translation_task_lock');
    }
    $queue = inlineamp_translation_queue();
    if ( (int) $queue['epoch'] !== $task_epoch ) {
        return $queue;
    }
    if ( is_wp_error($result) ) {
        $queue['message'] = $result->get_error_message();
        if ( 'translation_cancelled' !== $result->get_error_code() ) {
            if ( 1 === $attempt ) {
                $queue['tasks'][$queue['cursor'] - 1] = array(
                    'post_id' => $task['post_id'],
                    'language' => $task['language'],
                    'attempt' => 2,
                );
                $queue['cursor']--;
                $queue['message'] = '翻译失败，正在进行最后一次重试…';
            } else {
                $queue['failed']++;
                inlineamp_mark_translation_failed(
                    $task['post_id'],
                    $task['language'],
                    $result->get_error_message()
                );
            }
            $error_data = $result->get_error_data($result->get_error_code());
            if ( ! is_array($error_data) || empty($error_data['logged']) ) {
                inlineamp_log_translation_error($task['post_id'], $task['language'], array(
                    'code' => $result->get_error_code(),
                    'message' => $result->get_error_message(),
                    'response_body' => '',
                ));
            }
        }
    } else {
        $queue['completed']++;
        inlineamp_clear_translation_failure($task['post_id'], $task['language']);
    }
    if ( $queue['cancel_requested'] ) {
        $queue['status'] = 'cancelled';
        $queue['tasks'] = array();
        $queue['finished_at'] = time();
        $queue['message'] = '翻译已中止，已完成的结果已保留。';
    } elseif ( $queue['cursor'] >= $queue['total'] ) {
        $queue['status'] = $queue['failed'] ? 'completed_with_errors' : 'completed';
        $queue['tasks'] = array();
        $queue['finished_at'] = time();
        $queue['message'] = sprintf(
            '翻译完成：成功 %d，失败 %d。',
            $queue['completed'],
            $queue['failed']
        );
    }
    inlineamp_translation_queue($queue);
    return $queue;
}

function inlineamp_reset_translations($post_id = 0, $language = '') {
    if ( $post_id ) {
        inlineamp_clear_translation_failure($post_id, $language);
        $translations = inlineamp_get_post_translations($post_id);
        if ( '' !== $language ) {
            unset($translations[$language]);
        } else {
            $translations = array();
        }
        if ( empty($translations) ) {
            delete_post_meta($post_id, '_inlineamp_translations');
        } else {
            update_post_meta($post_id, '_inlineamp_translations', $translations);
        }
        inlineamp_rebuild_term_translations();
        return;
    }

    $post_ids = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'any',
        'posts_per_page' => -1,
        'fields' => 'ids',
    ));
    foreach ( $post_ids as $id ) {
        if ( '' !== $language ) {
            $translations = inlineamp_get_post_translations($id);
            unset($translations[$language]);
            if ( empty($translations) ) {
                delete_post_meta($id, '_inlineamp_translations');
            } else {
                update_post_meta($id, '_inlineamp_translations', $translations);
            }
        } else {
            delete_post_meta($id, '_inlineamp_translations');
        }
    }
    inlineamp_rebuild_term_translations();
    if ( '' === $language ) {
        foreach ( $post_ids as $id ) {
            inlineamp_clear_translation_failure($id);
        }
    }
}

function inlineamp_rebuild_term_translations() {
    $translations_by_language = array();
    $post_ids = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'any',
        'posts_per_page' => -1,
        'fields' => 'ids',
    ));
    foreach ( $post_ids as $post_id ) {
        $post = get_post($post_id);
        if ( ! inlineamp_is_translatable_post($post_id) ) {
            continue;
        }
        $translations = inlineamp_get_post_translations($post_id);
        foreach ( $translations as $language => $translation ) {
            if ( $language === inlineamp_default_language() || empty($translation['source_hash']) ) {
                continue;
            }
            if ( inlineamp_translation_source_hash($post) !== $translation['source_hash'] ) {
                continue;
            }
            if ( ! isset($translations_by_language[$language]) ) {
                $translations_by_language[$language] = array();
            }
            $sources = array_merge(
                wp_get_post_categories($post_id, array('fields' => 'names')),
                wp_get_post_tags($post_id, array('fields' => 'names'))
            );
            $targets = array_merge(
                isset($translation['categories']) ? (array) $translation['categories'] : array(),
                isset($translation['tags']) ? (array) $translation['tags'] : array()
            );
            foreach ( $sources as $index => $source_name ) {
                if ( isset($targets[$index]) && is_scalar($targets[$index]) ) {
                    $translations_by_language[$language][(string) $source_name] = (string) $targets[$index];
                }
            }
        }
    }
    if ( empty($translations_by_language) ) {
        delete_option('inlineamp_term_translations');
    } else {
        update_option('inlineamp_term_translations', $translations_by_language);
    }
}

function inlineamp_remove_existing_private_translations() {
    $translation_post_ids = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'private',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_key' => '_inlineamp_translations',
    ));
    $failure_post_ids = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'private',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_key' => '_inlineamp_translation_failures',
    ));
    $post_ids = array_values(array_unique(array_merge($translation_post_ids, $failure_post_ids)));
    foreach ( $post_ids as $post_id ) {
        delete_post_meta($post_id, '_inlineamp_translations');
        delete_post_meta($post_id, '_inlineamp_translation_failures');
    }
    if ( ! empty($post_ids) ) {
        inlineamp_rebuild_term_translations();
    }
    return count($post_ids);
}

function inlineamp_cron_schedule($schedules) {
    $settings = inlineamp_i18n_settings();
    $minutes = max(1, absint($settings['auto_translate_minutes']));
    $schedules['inlineamp_auto_translate_interval'] = array(
        'interval' => $minutes * MINUTE_IN_SECONDS,
        'display' => sprintf('InlineAMP：每 %d 分钟', $minutes),
    );
    return $schedules;
}
add_filter('cron_schedules', 'inlineamp_cron_schedule');

function inlineamp_schedule_translation_cron($force = false) {
    $settings = inlineamp_i18n_settings();
    $hook = 'inlineamp_auto_translate';
    $should_schedule = ! empty($settings['auto_translate'])
        && count(inlineamp_enabled_languages()) > 1
        && ! empty($settings['api_key']);
    $next = wp_next_scheduled($hook);

    if ( ! $should_schedule ) {
        if ( $next ) {
            wp_clear_scheduled_hook($hook);
        }
        return;
    }
    if ( $force && $next ) {
        wp_clear_scheduled_hook($hook);
        $next = false;
    }
    if ( ! $next ) {
        $result = wp_schedule_single_event(
            time() + max(1, absint($settings['auto_translate_minutes'])) * MINUTE_IN_SECONDS,
            $hook
        );
        update_option('inlineamp_auto_translation_schedule_result', array(
            'time' => time(),
            'success' => (bool) $result,
            'auto_enabled' => ! empty($settings['auto_translate']),
            'target_languages' => count(inlineamp_enabled_languages()) - 1,
            'api_key_configured' => ! empty($settings['api_key']),
            'minutes' => max(1, absint($settings['auto_translate_minutes'])),
        ), false);
    }
}
add_action('after_switch_theme', function () {
    inlineamp_schedule_translation_cron(true);
});

function inlineamp_cron_translate_one() {
    $settings = inlineamp_i18n_settings();
    inlineamp_schedule_translation_cron(true);
    if ( empty($settings['auto_translate']) || empty($settings['api_key']) ) {
        update_option('inlineamp_auto_translation_last_run', array(
            'time' => time(),
            'message' => '自动翻译未启用或 API Key 为空。',
        ), false);
        return;
    }
    $queue = inlineamp_translation_queue();
    if ( in_array($queue['status'], array('running', 'cancelling'), true) ) {
        inlineamp_process_one_translation_task($queue);
        update_option('inlineamp_auto_translation_last_run', array(
            'time' => time(),
            'message' => '当前手动队列正在运行，本次自动任务跳过新内容。',
        ), false);
        return;
    }
    $languages = array_values(array_diff(inlineamp_enabled_languages(), array(inlineamp_default_language())));
    $post_ids = get_posts(array(
        'post_type' => inlineamp_translatable_post_types(),
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'orderby' => 'date',
        'order' => 'DESC',
    ));
    $tasks = inlineamp_build_translation_tasks($post_ids, $languages, true);
    if ( ! empty($tasks) ) {
        $result = inlineamp_translate_post($tasks[0]['post_id'], $tasks[0]['language']);
        if ( is_wp_error($result) ) {
            $retry = inlineamp_translate_post($tasks[0]['post_id'], $tasks[0]['language']);
            if ( is_wp_error($retry) ) {
                inlineamp_mark_translation_failed(
                    $tasks[0]['post_id'],
                    $tasks[0]['language'],
                    $retry->get_error_message()
                );
                $error_data = $retry->get_error_data($retry->get_error_code());
                if ( ! is_array($error_data) || empty($error_data['logged']) ) {
                    inlineamp_log_translation_error($tasks[0]['post_id'], $tasks[0]['language'], array(
                        'code' => $retry->get_error_code(),
                        'message' => $retry->get_error_message(),
                        'response_body' => '',
                    ));
                }
            } else {
                inlineamp_clear_translation_failure($tasks[0]['post_id'], $tasks[0]['language']);
            }
        } else {
            inlineamp_clear_translation_failure($tasks[0]['post_id'], $tasks[0]['language']);
        }
        $last_result = inlineamp_is_translation_blocked($tasks[0]['post_id'], $tasks[0]['language'])
            ? '执行失败，内容已标记为无法翻译。'
            : '已完成一项内容的一个目标语言。';
    } else {
        $last_result = '未找到可翻译的公开文章或页面；已翻译、私密及无法翻译项目会被跳过。';
    }
    update_option('inlineamp_auto_translation_last_run', array(
        'time' => time(),
        'message' => $last_result,
    ), false);
}
add_action('inlineamp_auto_translate', 'inlineamp_cron_translate_one');
add_action('init', 'inlineamp_schedule_translation_cron');

function inlineamp_schedule_translation_worker() {
    $queue = inlineamp_translation_queue();
    if ( 'running' !== $queue['status'] || $queue['cancel_requested'] ) {
        return;
    }
    $hook = 'inlineamp_run_translation_worker';
    if ( ! wp_next_scheduled($hook) ) {
        wp_schedule_single_event(time(), $hook);
    }
    spawn_cron();
}

function inlineamp_run_translation_worker() {
    if ( get_transient('inlineamp_translation_task_lock') ) {
        return;
    }
    if ( function_exists('set_time_limit') ) {
        @set_time_limit(15 * MINUTE_IN_SECONDS);
    }
    for ( $iteration = 0; $iteration < 1000; $iteration++ ) {
        $queue = inlineamp_translation_queue();
        if ( 'running' !== $queue['status'] || $queue['cancel_requested'] ) {
            return;
        }
        inlineamp_process_one_translation_task($queue);
        $queue = inlineamp_translation_queue();
        if ( 'running' !== $queue['status'] || $queue['cancel_requested'] ) {
            return;
        }
    }
}
add_action('inlineamp_run_translation_worker', 'inlineamp_run_translation_worker');

function inlineamp_remove_translations_from_nonpublic_post($new_status, $old_status, $post) {
    if ( ! $post || 'post' !== $post->post_type || 'publish' === $new_status || 'publish' !== $old_status ) {
        return;
    }
    delete_post_meta($post->ID, '_inlineamp_translations');
    delete_post_meta($post->ID, '_inlineamp_translation_failures');
    inlineamp_rebuild_term_translations();
}
add_action('transition_post_status', 'inlineamp_remove_translations_from_nonpublic_post', 20, 3);

function inlineamp_clear_translation_schedule() {
    wp_clear_scheduled_hook('inlineamp_auto_translate');
}
add_action('switch_theme', 'inlineamp_clear_translation_schedule');
