<?php

function inlineamp_available_languages() {
    return array(
        'zh' => array(
            'label'   => '中文',
            'name'    => 'Chinese',
            'locale'  => 'zh_CN',
            'iso'     => 'zh-CN',
        ),
        'en' => array(
            'label'   => 'English',
            'name'    => 'English',
            'locale'  => 'en_US',
            'iso'     => 'en',
        ),
        'de' => array(
            'label'   => 'Deutsch',
            'name'    => 'German',
            'locale'  => 'de_DE',
            'iso'     => 'de',
        ),
        'es' => array(
            'label'   => 'Español',
            'name'    => 'Spanish',
            'locale'  => 'es_ES',
            'iso'     => 'es',
        ),
        'fr' => array(
            'label'   => 'Français',
            'name'    => 'French',
            'locale'  => 'fr_FR',
            'iso'     => 'fr',
        ),
        'ja' => array(
            'label'   => '日本語',
            'name'    => 'Japanese',
            'locale'  => 'ja',
            'iso'     => 'ja',
        ),
    );
}

function inlineamp_blog_default_language() {
    static $language = null;
    if ( null !== $language ) {
        return $language;
    }
    $locale = get_locale();
    $code = strtolower(substr(str_replace('-', '_', (string) $locale), 0, 2));
    $available = inlineamp_available_languages();
    $language = isset($available[$code]) ? $code : 'en';
    return $language;
}

function inlineamp_home_path() {
    $path = wp_parse_url(get_option('home'), PHP_URL_PATH);
    $path = $path ? '/' . trim($path, '/') : '';
    return '/' === $path ? '' : $path;
}

function inlineamp_i18n_settings() {
    $blog_default = inlineamp_blog_default_language();
    $defaults = array(
        'default_language' => $blog_default,
        'enabled_languages' => array($blog_default),
        'api_key' => '',
        'model' => 'deepseek-flash',
        'auto_translate' => true,
        'auto_translate_minutes' => 720,
        'glossaries' => array(),
        'string_translations' => array(),
    );
    $settings = get_option('inlineamp_i18n_settings', array());

    if ( ! is_array($settings) ) {
        $settings = array();
    }

    $settings = wp_parse_args($settings, $defaults);
    $available = inlineamp_available_languages();

    if ( ! isset($available[$settings['default_language']]) ) {
        $settings['default_language'] = $blog_default;
    }
    if ( ! is_array($settings['enabled_languages']) ) {
        $settings['enabled_languages'] = array($blog_default);
    }
    $settings['enabled_languages'] = array_values(array_intersect(array_keys($available), $settings['enabled_languages']));
    if ( ! in_array($settings['default_language'], $settings['enabled_languages'], true) ) {
        array_unshift($settings['enabled_languages'], $settings['default_language']);
    }
    $settings['auto_translate_minutes'] = max(1, absint($settings['auto_translate_minutes']));

    return $settings;
}

function inlineamp_default_language() {
    $settings = inlineamp_i18n_settings();
    return $settings['default_language'];
}

function inlineamp_enabled_languages() {
    $settings = inlineamp_i18n_settings();
    $enabled = array($settings['default_language']);

    foreach ( $settings['enabled_languages'] as $language ) {
        if ( $language !== $settings['default_language'] ) {
            $enabled[] = $language;
        }
    }

    return $enabled;
}

function inlineamp_detect_request_language() {
    global $inlineamp_request_language;

    $available = inlineamp_available_languages();
    $default = inlineamp_default_language();
    $enabled = inlineamp_enabled_languages();
    $inlineamp_request_language = $default;

    if ( ! isset($_SERVER['REQUEST_URI']) ) {
        return;
    }

    $request_uri = wp_unslash($_SERVER['REQUEST_URI']);
    $url_parts = wp_parse_url($request_uri);
    $path = isset($url_parts['path']) ? $url_parts['path'] : '/';
    $home_path = inlineamp_home_path();
    $relative_path = $path;

    if ( $home_path && ( $path === $home_path || 0 === strpos($path, $home_path . '/') ) ) {
        if ( $path === $home_path ) {
            $relative_path = '/';
        } else {
            $relative_path = substr($path, strlen($home_path));
        }
    } elseif ( $home_path ) {
        return;
    }

    if ( ! preg_match('#^/([a-z]{2})(/|$)#', $relative_path, $matches) ) {
        return;
    }

    $language = $matches[1];
    if ( ! isset($available[$language]) || ! in_array($language, $enabled, true) || $language === $default ) {
        return;
    }

    $inlineamp_request_language = $language;
    $stripped_relative = substr($relative_path, 3);
    $stripped_relative = '' === $stripped_relative ? '/' : $stripped_relative;
    $new_path = $home_path . $stripped_relative;
    $_SERVER['REQUEST_URI'] = $new_path;

    if ( isset($url_parts['query']) && '' !== $url_parts['query'] ) {
        $_SERVER['REQUEST_URI'] .= '?' . $url_parts['query'];
    }
}
inlineamp_detect_request_language();

function inlineamp_switch_frontend_locale() {
    if ( is_admin() || ! function_exists('switch_to_locale') ) {
        return;
    }
    $languages = inlineamp_available_languages();
    $language = inlineamp_current_language();
    if ( isset($languages[$language]) ) {
        switch_to_locale($languages[$language]['locale']);
    }
}
inlineamp_switch_frontend_locale();

function inlineamp_current_language() {
    global $inlineamp_request_language;
    if ( ! empty($inlineamp_request_language) ) {
        return $inlineamp_request_language;
    }
    return inlineamp_default_language();
}

function inlineamp_parse_string_translations($language) {
    $settings = inlineamp_i18n_settings();
    $raw = isset($settings['string_translations'][$language])
        ? $settings['string_translations'][$language]
        : '';
    return inlineamp_parse_string_translations_raw($raw);
}

function inlineamp_parse_string_translations_raw($raw) {
    $translations = array();

    foreach ( preg_split('/\r\n|\r|\n/', (string) $raw) as $line ) {
        $line = trim($line);
        if ( '' === $line || 0 === strpos($line, '#') || false === strpos($line, '=') ) {
            continue;
        }
        $parts = explode('=', $line, 2);
        $source = trim($parts[0]);
        $target = isset($parts[1]) ? trim($parts[1]) : '';
        if ( '' !== $source && '' !== $target ) {
            $translations[$source] = $target;
        }
    }

    return $translations;
}

function inlineamp_format_string_translations($translations) {
    $lines = array();
    foreach ( (array) $translations as $source => $target ) {
        $source = trim(sanitize_text_field((string) $source));
        $target = trim(sanitize_text_field((string) $target));
        if ( '' !== $source && '' !== $target ) {
            $lines[] = $source . ' = ' . $target;
        }
    }
    return implode("\n", $lines);
}

function inlineamp_translate_frontend_string($text) {
    if ( is_admin() || inlineamp_current_language() === inlineamp_default_language() ) {
        return $text;
    }
    $translations = inlineamp_parse_string_translations(inlineamp_current_language());
    return isset($translations[(string) $text]) ? $translations[(string) $text] : $text;
}

function inlineamp_filter_bloginfo($value, $show) {
    return in_array($show, array('name', 'description'), true)
        ? inlineamp_translate_frontend_string($value)
        : $value;
}
add_filter('bloginfo', 'inlineamp_filter_bloginfo', 20, 2);

function inlineamp_filter_widget_title($title) {
    return inlineamp_translate_frontend_string($title);
}
add_filter('widget_title', 'inlineamp_filter_widget_title', 20);

function inlineamp_filter_menu_item_title($title) {
    return inlineamp_translate_frontend_string($title);
}
add_filter('nav_menu_item_title', 'inlineamp_filter_menu_item_title', 20);

function inlineamp_language_locale($locale) {
    if ( is_admin() && ! wp_doing_ajax() ) {
        return $locale;
    }
    $languages = inlineamp_available_languages();
    $language = inlineamp_current_language();
    return isset($languages[$language]) ? $languages[$language]['locale'] : $locale;
}
add_filter('locale', 'inlineamp_language_locale');

function inlineamp_language_attributes($output) {
    $language = inlineamp_current_language();
    $languages = inlineamp_available_languages();
    $iso = isset($languages[$language]) ? $languages[$language]['iso'] : $language;
    return preg_replace('/\blang="[^"]*"/', 'lang="' . esc_attr($iso) . '"', $output);
}
add_filter('language_attributes', 'inlineamp_language_attributes');

function inlineamp_prefix_language_url_for($url, $language) {
    if ( $language === inlineamp_default_language() ) {
        return $url;
    }

    $available = inlineamp_available_languages();
    if ( ! isset($available[$language]) ) {
        return $url;
    }
    $home = get_option('home');
    $home_parts = wp_parse_url($home);
    $url_parts = wp_parse_url($url);
    if ( empty($home_parts['host']) || empty($url_parts['host']) || strtolower($home_parts['host']) !== strtolower($url_parts['host']) ) {
        return $url;
    }

    $home_path = inlineamp_home_path();
    $path = isset($url_parts['path']) ? $url_parts['path'] : '/';
    if ( $home_path && $path !== $home_path && 0 !== strpos($path, $home_path . '/') ) {
        return $url;
    }
    $relative = substr($path, strlen($home_path));
    $prefix = '/' . $language;
    if ( 0 === strpos($relative, $prefix . '/') || $relative === $prefix ) {
        return $url;
    }

    $url_parts['path'] = $home_path . $prefix . ( '/' === $relative ? '/' : '/' . ltrim($relative, '/') );
    $prefixed = $url_parts['scheme'] . '://' . $url_parts['host'];
    if ( isset($url_parts['port']) ) {
        $prefixed .= ':' . $url_parts['port'];
    }
    $prefixed .= $url_parts['path'];
    if ( isset($url_parts['query']) ) {
        $prefixed .= '?' . $url_parts['query'];
    }
    if ( isset($url_parts['fragment']) ) {
        $prefixed .= '#' . $url_parts['fragment'];
    }
    return $prefixed;
}

function inlineamp_prefix_language_url($url) {
    if ( is_admin() ) {
        return $url;
    }
    return inlineamp_prefix_language_url_for($url, inlineamp_current_language());
}
add_filter('home_url', 'inlineamp_prefix_language_url', 20);

function inlineamp_prefix_menu_item_urls($items) {
    foreach ( $items as $item ) {
        if ( ! empty($item->url) ) {
            $item->url = inlineamp_prefix_language_url($item->url);
        }
    }
    return $items;
}
add_filter('wp_nav_menu_objects', 'inlineamp_prefix_menu_item_urls', 20);

function inlineamp_disable_canonical_redirect_for_language($redirect_url, $requested_url) {
    if ( inlineamp_current_language() !== inlineamp_default_language() ) {
        return false;
    }
    return $redirect_url;
}
add_filter('redirect_canonical', 'inlineamp_disable_canonical_redirect_for_language', 20, 2);

function inlineamp_language_url($target_language = null) {
    $available = inlineamp_available_languages();
    $target_language = $target_language ?: inlineamp_default_language();
    if ( ! isset($available[$target_language]) ) {
        return home_url('/');
    }

    $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/';
    $parts = wp_parse_url($request_uri);
    $path = isset($parts['path']) ? $parts['path'] : '/';
    $query = isset($parts['query']) ? '?' . $parts['query'] : '';
    $home_path = inlineamp_home_path();

    if ( $target_language !== inlineamp_default_language() ) {
        $relative = substr($path, strlen($home_path));
        $path = $home_path . '/' . $target_language . ( '/' === $relative ? '/' : '/' . ltrim($relative, '/') );
    }

    return untrailingslashit(get_option('home')) . $path . $query;
}

function inlineamp_add_language_alternates() {
    if ( is_admin() ) {
        return;
    }
    $languages = inlineamp_available_languages();
    foreach ( inlineamp_publicly_available_languages() as $language ) {
        printf(
            '<link rel="alternate" hreflang="%s" href="%s" />' . "\n",
            esc_attr($languages[$language]['iso']),
            esc_url(inlineamp_language_url($language))
        );
    }
}
add_action('wp_head', 'inlineamp_add_language_alternates', 2);

function inlineamp_publicly_available_languages() {
    $enabled = inlineamp_enabled_languages();
    if ( ! is_singular(inlineamp_translatable_post_types()) ) {
        return $enabled;
    }

    $post_id = get_queried_object_id();
    return array_values(array_filter($enabled, function($language) use ($post_id) {
        return $language === inlineamp_default_language()
            || (bool) inlineamp_get_post_translation($post_id, $language);
    }));
}

function inlineamp_language_body_class($classes) {
    $classes[] = 'language-' . sanitize_html_class(inlineamp_current_language());
    return $classes;
}
add_filter('body_class', 'inlineamp_language_body_class');

function inlineamp_frontend_text($key) {
    $text = array(
        'zh' => array(
            'read_more' => '阅读更多',
            'edit' => '编辑',
            'previous_post' => '上一篇',
            'next_post' => '下一篇',
            'back_to_top' => '返回顶部',
            'search' => '搜索…',
            'search_results' => '搜索结果',
            'no_results' => '没有找到结果。',
            'page_not_found' => '页面未找到',
            'not_found_message' => '这里似乎没有内容，请尝试返回首页或搜索。',
            'powered_by' => '由 WordPress 强力驱动',
            'all_rights_reserved' => '保留所有权利。',
            'comment_name' => '姓名',
            'comment_email' => '电子邮箱',
            'comment_website' => '网站',
            'comment_content' => '评论内容',
            'comment_submit' => '发表评论',
            'comment_reply' => '发表评论',
            'password_message' => '此文章受密码保护，请输入密码后查看评论。',
            'no_responses' => '暂无回复',
            'one_response' => '1 条回复',
            'many_responses' => '% 条回复',
            'comments_off' => '评论已关闭',
        ),
        'en' => array(
            'read_more' => 'Read more',
            'edit' => 'Edit',
            'previous_post' => 'Previous Post',
            'next_post' => 'Next Post',
            'back_to_top' => 'Back to top',
            'search' => 'Search…',
            'search_results' => 'Search Results',
            'no_results' => 'No results found.',
            'page_not_found' => 'Page not found',
            'not_found_message' => 'Nothing was found at this location. Try the home page or a search.',
            'powered_by' => 'Powered by WordPress',
            'all_rights_reserved' => 'All Rights Reserved.',
            'comment_name' => 'Name',
            'comment_email' => 'Email',
            'comment_website' => 'Website',
            'comment_content' => 'Comment Content',
            'comment_submit' => 'Post Comment',
            'comment_reply' => 'Leave a Reply',
            'password_message' => 'This post is password protected. Enter the password to view comments.',
            'no_responses' => 'no responses',
            'one_response' => 'one response',
            'many_responses' => '% responses',
            'comments_off' => 'Comments Off',
        ),
        'de' => array(
            'read_more' => 'Weiterlesen',
            'edit' => 'Bearbeiten',
            'previous_post' => 'Vorheriger Beitrag',
            'next_post' => 'Nächster Beitrag',
            'back_to_top' => 'Nach oben',
            'search' => 'Suchen…',
            'search_results' => 'Suchergebnisse',
            'no_results' => 'Keine Ergebnisse gefunden.',
            'page_not_found' => 'Seite nicht gefunden',
            'not_found_message' => 'Unter dieser Adresse wurde nichts gefunden. Versuchen Sie die Startseite oder Suche.',
            'powered_by' => 'Bereitgestellt von WordPress',
            'all_rights_reserved' => 'Alle Rechte vorbehalten.',
            'comment_name' => 'Name',
            'comment_email' => 'E-Mail',
            'comment_website' => 'Webseite',
            'comment_content' => 'Kommentar',
            'comment_submit' => 'Kommentar senden',
            'comment_reply' => 'Kommentar hinterlassen',
            'password_message' => 'Dieser Beitrag ist passwortgeschützt. Geben Sie das Passwort ein, um Kommentare anzuzeigen.',
            'no_responses' => 'keine Antworten',
            'one_response' => 'eine Antwort',
            'many_responses' => '% Antworten',
            'comments_off' => 'Kommentare deaktiviert',
        ),
        'es' => array(
            'read_more' => 'Leer más',
            'edit' => 'Editar',
            'previous_post' => 'Entrada anterior',
            'next_post' => 'Entrada siguiente',
            'back_to_top' => 'Volver arriba',
            'search' => 'Buscar…',
            'search_results' => 'Resultados de búsqueda',
            'no_results' => 'No se encontraron resultados.',
            'page_not_found' => 'Página no encontrada',
            'not_found_message' => 'No se encontró nada aquí. Prueba la página de inicio o la búsqueda.',
            'powered_by' => 'Funciona con WordPress',
            'all_rights_reserved' => 'Todos los derechos reservados.',
            'comment_name' => 'Nombre',
            'comment_email' => 'Correo electrónico',
            'comment_website' => 'Sitio web',
            'comment_content' => 'Contenido del comentario',
            'comment_submit' => 'Publicar comentario',
            'comment_reply' => 'Dejar una respuesta',
            'password_message' => 'Esta entrada está protegida por contraseña. Introdúcela para ver los comentarios.',
            'no_responses' => 'sin respuestas',
            'one_response' => 'una respuesta',
            'many_responses' => '% respuestas',
            'comments_off' => 'Comentarios desactivados',
        ),
        'fr' => array(
            'read_more' => 'Lire la suite',
            'edit' => 'Modifier',
            'previous_post' => 'Article précédent',
            'next_post' => 'Article suivant',
            'back_to_top' => 'Retour en haut',
            'search' => 'Rechercher…',
            'search_results' => 'Résultats de recherche',
            'no_results' => 'Aucun résultat trouvé.',
            'page_not_found' => 'Page introuvable',
            'not_found_message' => 'Aucun contenu n’a été trouvé ici. Essayez l’accueil ou la recherche.',
            'powered_by' => 'Propulsé par WordPress',
            'all_rights_reserved' => 'Tous droits réservés.',
            'comment_name' => 'Nom',
            'comment_email' => 'E-mail',
            'comment_website' => 'Site web',
            'comment_content' => 'Commentaire',
            'comment_submit' => 'Laisser un commentaire',
            'comment_reply' => 'Laisser une réponse',
            'password_message' => 'Cet article est protégé par mot de passe. Saisissez-le pour voir les commentaires.',
            'no_responses' => 'aucune réponse',
            'one_response' => 'une réponse',
            'many_responses' => '% réponses',
            'comments_off' => 'Commentaires désactivés',
        ),
        'ja' => array(
            'read_more' => '続きを読む',
            'edit' => '編集',
            'previous_post' => '前の記事',
            'next_post' => '次の記事',
            'back_to_top' => 'トップへ戻る',
            'search' => '検索…',
            'search_results' => '検索結果',
            'no_results' => '検索結果が見つかりません。',
            'page_not_found' => 'ページが見つかりません',
            'not_found_message' => 'この場所にはコンテンツがありません。ホームページまたは検索をお試しください。',
            'powered_by' => 'WordPress で構築',
            'all_rights_reserved' => '無断転載を禁じます。',
            'comment_name' => '名前',
            'comment_email' => 'メールアドレス',
            'comment_website' => 'ウェブサイト',
            'comment_content' => 'コメント内容',
            'comment_submit' => 'コメントを送信',
            'comment_reply' => 'コメントを残す',
            'password_message' => 'この記事はパスワードで保護されています。コメントを見るにはパスワードを入力してください。',
            'no_responses' => '返信はありません',
            'one_response' => '1件の返信',
            'many_responses' => '%件の返信',
            'comments_off' => 'コメントはオフです',
        ),
    );
    $language = inlineamp_current_language();

    if ( isset($text[$language][$key]) ) {
        return $text[$language][$key];
    }
    return isset($text['en'][$key]) ? $text['en'][$key] : $key;
}

function inlineamp_render_language_switcher() {
    $enabled = inlineamp_publicly_available_languages();
    if ( count($enabled) < 2 ) {
        return;
    }
    $languages = inlineamp_available_languages();
    $current = inlineamp_current_language();
    ?>
    <nav class="inlineamp-language-switcher" aria-label="Languages">
        <?php foreach ( $enabled as $language ) : ?>
            <a class="<?php echo $language === $current ? 'is-active' : ''; ?>"
               lang="<?php echo esc_attr($languages[$language]['iso']); ?>"
               href="<?php echo esc_url(inlineamp_language_url($language)); ?>"
               <?php if ( $language === $current ) : ?>aria-current="page"<?php endif; ?>>
                <?php echo esc_html($languages[$language]['label']); ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php
}

function inlineamp_comment_language_redirect_fields() {
    $language = inlineamp_current_language();
    $redirect = inlineamp_prefix_language_url_for(inlineamp_language_url($language), $language);
    printf(
        '<input type="hidden" name="redirect_to" value="%s" />' .
        '<input type="hidden" name="inlineamp_language" value="%s" />',
        esc_attr($redirect),
        esc_attr($language)
    );
}
add_action('comment_form_top', 'inlineamp_comment_language_redirect_fields');

function inlineamp_comment_post_redirect($location, $comment) {
    if ( ! isset($_POST['inlineamp_language']) ) {
        return $location;
    }
    $language = sanitize_key(wp_unslash($_POST['inlineamp_language']));
    if ( ! in_array($language, inlineamp_enabled_languages(), true) ) {
        return $location;
    }
    return inlineamp_prefix_language_url_for($location, $language);
}
add_filter('comment_post_redirect', 'inlineamp_comment_post_redirect', 20, 2);

function inlineamp_localized_post_date($post = null, $format = '') {
    $post = get_post($post);
    if ( ! $post ) {
        return '';
    }
    if ( '' !== $format ) {
        return get_post_time($format, false, $post, true);
    }

    $language = inlineamp_current_language();
    $month = (int) get_post_time('n', false, $post);
    $months = array(
        'zh' => array('', '一月', '二月', '三月', '四月', '五月', '六月', '七月', '八月', '九月', '十月', '十一月', '十二月'),
        'en' => array('', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'),
        'de' => array('', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'),
        'es' => array('', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'),
        'fr' => array('', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'),
        'ja' => array('', '1月', '2月', '3月', '4月', '5月', '6月', '7月', '8月', '9月', '10月', '11月', '12月'),
    );
    $day = (int) get_post_time('j', false, $post);
    $year = get_post_time('Y', false, $post);
    $month_name = isset($months[$language][$month]) ? $months[$language][$month] : '';
    $formats = array(
        'zh' => $year . '年' . $month . '月' . $day . '日',
        'en' => $month_name . ' ' . $day . ', ' . $year,
        'de' => $day . '. ' . $month_name . ' ' . $year,
        'es' => $day . ' de ' . $month_name . ' de ' . $year,
        'fr' => $day . ' ' . $month_name . ' ' . $year,
        'ja' => $year . '年' . $month . '月' . $day . '日',
    );
    return isset($formats[$language]) ? $formats[$language] : get_post_time(get_option('date_format'), false, $post, true);
}

function inlineamp_localized_post_month($post = null) {
    $post = get_post($post);
    if ( ! $post ) {
        return '';
    }
    if ( inlineamp_current_language() === inlineamp_default_language() ) {
        return get_post_time('M', false, $post, true);
    }
    $month = (int) get_post_time('n', false, $post);
    $months = array(
        'zh' => array('', '1月', '2月', '3月', '4月', '5月', '6月', '7月', '8月', '9月', '10月', '11月', '12月'),
        'en' => array('', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'),
        'de' => array('', 'Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sep.', 'Okt.', 'Nov.', 'Dez.'),
        'es' => array('', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'),
        'fr' => array('', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'),
        'ja' => array('', '1月', '2月', '3月', '4月', '5月', '6月', '7月', '8月', '9月', '10月', '11月', '12月'),
    );
    $language = inlineamp_current_language();
    return isset($months[$language][$month]) ? $months[$language][$month] : get_post_time('M', false, $post, true);
}
