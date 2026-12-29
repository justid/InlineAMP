<?php

function inlineamp_inline_image_error($post_id, $message) {
    $message = sprintf(
        'InlineAMP 无法转存文章 %d 中的内嵌图片：%s',
        $post_id,
        $message
    );

    error_log($message);

    $user_id = get_current_user_id();
    if ( ! $user_id ) {
        return;
    }

    $transient_key = 'inlineamp_inline_image_errors_' . $user_id;
    $errors = get_transient($transient_key);
    if ( ! is_array($errors) ) {
        $errors = array();
    }
    if ( ! in_array($message, $errors, true) ) {
        $errors[] = $message;
    }
    set_transient($transient_key, $errors, MINUTE_IN_SECONDS * 5);
}

function inlineamp_show_inline_image_errors() {
    $user_id = get_current_user_id();
    if ( ! $user_id ) {
        return;
    }

    $transient_key = 'inlineamp_inline_image_errors_' . $user_id;
    $errors = get_transient($transient_key);
    if ( empty($errors) || ! is_array($errors) ) {
        return;
    }

    delete_transient($transient_key);
    foreach ($errors as $error) {
        echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
    }
}
add_action('admin_notices', 'inlineamp_show_inline_image_errors');

function inlineamp_inline_image_max_size() {
    return max(0, (int) wp_max_upload_size());
}

function inlineamp_find_inline_image($post_id, $hash) {
    $attachments = get_posts(array(
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post_parent'    => $post_id,
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_key'       => '_inlineamp_inline_image_hash',
        'meta_value'     => $hash,
        'no_found_rows'  => true,
    ));

    if ( empty($attachments) ) {
        return false;
    }

    $url = wp_get_attachment_url((int) $attachments[0]);
    return $url ? $url : false;
}

function inlineamp_sideload_inline_image($binary, $mime_type, $extension, $post_id, $source_hash) {
    $max_size = inlineamp_inline_image_max_size();
    if ( $max_size && strlen($binary) > $max_size ) {
        return new WP_Error(
            'inlineamp_image_too_large',
            sprintf('图片大小超过服务器上传限制（%s）。', size_format($max_size))
        );
    }

    $existing_url = inlineamp_find_inline_image($post_id, $source_hash);
    if ( $existing_url ) {
        return $existing_url;
    }

    $filename = sprintf(
        'post-%d-inline-%s.%s',
        $post_id,
        substr($source_hash, 0, 16),
        $extension
    );
    $temporary_file = wp_tempnam($filename);
    if ( ! $temporary_file ) {
        return new WP_Error('inlineamp_temp_file_failed', '无法申请临时图片文件。');
    }
    if ( false === file_put_contents($temporary_file, $binary) ) {
        wp_delete_file($temporary_file);
        return new WP_Error('inlineamp_temp_file_failed', '无法创建临时图片文件。');
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $file = array(
        'name'     => $filename,
        'tmp_name' => $temporary_file,
        'type'     => $mime_type,
        'error'    => 0,
        'size'     => strlen($binary),
    );
    $attachment_id = media_handle_sideload(
        $file,
        $post_id,
        sprintf('%s 内嵌图片', get_the_title($post_id))
    );

    if ( is_wp_error($attachment_id) ) {
        wp_delete_file($temporary_file);
        return $attachment_id;
    }

    update_post_meta($attachment_id, '_inlineamp_inline_image_hash', $source_hash);
    $url = wp_get_attachment_url($attachment_id);
    if ( ! $url ) {
        return new WP_Error('inlineamp_attachment_url_failed', '素材文件已上传，但无法获取图片 URL。');
    }

    return $url;
}

function inlineamp_import_data_image($data_uri, $post_id) {
    if ( ! preg_match('~^data:([^;,]+)(?:;[^,]*)?;base64,(.*)$~is', $data_uri, $matches) ) {
        return new WP_Error('inlineamp_invalid_data_uri', '图片 data URI 格式无效。');
    }

    $declared_mime = strtolower(trim($matches[1]));
    if ( 0 !== strpos($declared_mime, 'image/') ) {
        return new WP_Error('inlineamp_invalid_data_mime', 'data URI 不是图片。');
    }

    $base64 = preg_replace('~[ \t\r\n]+~', '', $matches[2]);
    $max_size = inlineamp_inline_image_max_size();
    if ( $max_size && strlen($base64) > ceil(($max_size * 4) / 3) + 4 ) {
        return new WP_Error(
            'inlineamp_image_too_large',
            sprintf('图片大小超过服务器上传限制（%s）。', size_format($max_size))
        );
    }

    $binary = base64_decode($base64, true);
    if ( false === $binary || '' === $binary ) {
        return new WP_Error('inlineamp_invalid_base64', 'Base64 图片数据无效。');
    }

    $image_info = @getimagesizefromstring($binary);
    if ( false === $image_info || empty($image_info['mime']) ) {
        return new WP_Error('inlineamp_invalid_image_data', 'Base64 数据不是受支持的图片。');
    }

    $mime_type = strtolower($image_info['mime']);
    $image_type_extensions = array(
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
    );
    $optional_image_types = array(
        'IMAGETYPE_WEBP'    => 'webp',
        'IMAGETYPE_BMP'     => 'bmp',
        'IMAGETYPE_WBMP'    => 'wbmp',
        'IMAGETYPE_ICO'     => 'ico',
        'IMAGETYPE_TIFF_II' => 'tif',
        'IMAGETYPE_TIFF_MM' => 'tif',
        'IMAGETYPE_AVIF'    => 'avif',
    );
    foreach ($optional_image_types as $constant => $type_extension) {
        if ( defined($constant) ) {
            $image_type_extensions[constant($constant)] = $type_extension;
        }
    }
    if ( empty($image_type_extensions[$image_info[2]]) ) {
        return new WP_Error('inlineamp_unsupported_image_type', 'Base64 图片类型不受支持。');
    }

    $extension = $image_type_extensions[$image_info[2]];
    return inlineamp_sideload_inline_image(
        $binary,
        $mime_type,
        $extension,
        $post_id,
        hash('sha256', 'data-image:' . $binary)
    );
}

function inlineamp_replace_data_images($content, $post_id) {
    return preg_replace_callback(
        '~<img\b[^>]*>~is',
        function($image_tag) use ($post_id) {
            return preg_replace_callback(
                '~(\bsrc\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i',
                function($source_attribute) use ($post_id) {
                    $data_uri = '';
                    foreach (array(2, 3, 4) as $capture) {
                        if ( isset($source_attribute[$capture]) && '' !== $source_attribute[$capture] ) {
                            $data_uri = trim($source_attribute[$capture]);
                            break;
                        }
                    }

                    if ( 0 !== stripos($data_uri, 'data:image/') ) {
                        return $source_attribute[0];
                    }

                    $url = inlineamp_import_data_image($data_uri, $post_id);
                    if ( is_wp_error($url) ) {
                        inlineamp_inline_image_error($post_id, $url->get_error_message());
                        return $source_attribute[0];
                    }

                    return $source_attribute[1] . '"' . esc_url($url) . '"';
                },
                $image_tag[0]
            );
        },
        $content
    );
}

function inlineamp_import_post_inline_images($post_id, $post) {
    static $processing = array();

    if (
        isset($processing[$post_id])
        || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        || (function_exists('wp_is_post_revision') && wp_is_post_revision($post_id))
        || 'attachment' === $post->post_type
        || 'auto-draft' === $post->post_status
        || false === stripos($post->post_content, 'data:image/')
    ) {
        return;
    }

    $processing[$post_id] = true;
    $content = inlineamp_replace_data_images($post->post_content, $post_id);

    if ( $content !== $post->post_content ) {
        $updated = wp_update_post(
            array(
                'ID'           => $post_id,
                'post_content' => wp_slash($content),
            ),
            true
        );
        if ( is_wp_error($updated) ) {
            inlineamp_inline_image_error($post_id, $updated->get_error_message());
        }
    }

    unset($processing[$post_id]);
}
add_action('save_post', 'inlineamp_import_post_inline_images', 30, 2);
