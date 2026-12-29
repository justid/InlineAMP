<?php
if ( ! isset( $content_width ) ) $content_width = 1680;

require_once get_template_directory() . '/inc/inlineamp-i18n.php';
require_once get_template_directory() . '/inc/inlineamp-translations.php';
require_once get_template_directory() . '/inc/inlineamp-translation-admin.php';
require_once get_template_directory() . '/inc/inlineamp-inline-images.php';

function theme_support() {
	add_theme_support('post-thumbnails');
	add_theme_support('automatic-feed-links');
	add_theme_support( 'title-tag' );
    remove_theme_support('widgets-block-editor');

	add_theme_support(
		'custom-header',
		apply_filters(
			'my_custom_header_args',
			array(
				'default-image'    => '',
				'header-text' => false,
				'width'            => 2000,
				'height'           => 1200,
				'flex-height'      => true,
				'video'            => false,
			)
		)
	);
}


add_action( 'after_setup_theme', 'theme_support' );

function inlineamp_enqueue_assets() {
	$script_path = get_template_directory() . '/js/theme.js';

	wp_enqueue_script(
		'inlineamp-theme',
		get_template_directory_uri() . '/js/theme.js',
		array(),
		file_exists( $script_path ) ? filemtime( $script_path ) : null,
		true
	);

	wp_localize_script(
		'inlineamp-theme',
		'inlineampTheme',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'likeNonce' => wp_create_nonce( 'inlineamp-like' ),
		)
	);

	if ( is_singular() && ! post_password_required() ) {
		$syntax_highlighting_path = get_template_directory() . '/js/syntax-highlighting.js';

		wp_enqueue_script(
			'inlineamp-syntax-highlighting',
			get_template_directory_uri() . '/js/syntax-highlighting.js',
			array(),
			file_exists( $syntax_highlighting_path ) ? filemtime( $syntax_highlighting_path ) : null,
			true
		);

		wp_localize_script(
			'inlineamp-syntax-highlighting',
			'inlineampSyntaxHighlighting',
			array(
				'coreUrl' => get_template_directory_uri() . '/js/vendor/speed-highlight/index.js',
				'detectUrl' => get_template_directory_uri() . '/js/vendor/speed-highlight/detect.js',
				'languagesUrl' => get_template_directory_uri() . '/js/vendor/speed-highlight/languages/',
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'inlineamp_enqueue_assets' );

function my_post_thumbnail() {
    $img_url = wp_get_attachment_url(get_post_thumbnail_id());
    
    return $img_url;
}

// Customizer
function do_nothing($str) {
	return $str;
}

function inlineamp_sanitize_checkbox($value) {
	return filter_var($value, FILTER_VALIDATE_BOOLEAN);
}

function my_customize_register($wp_customize) {
    // remove default section
    $wp_customize->remove_section('title_tagline');
    $wp_customize->remove_section('static_front_page');
    $wp_customize->remove_section('custom_css');
    
    $wp_customize->add_section( 'header_setting' , array(
        'title'      => __( 'Header Setting','default'),
        'priority'   => 10,
    ) );

    $wp_customize->add_setting( 'blog_title' , array(
        'default'   => get_bloginfo('name'),
		'transport' => 'refresh',
		'sanitize_callback' => 'do_nothing',
    ) );
    $wp_customize->add_setting( 'main_tagline' , array(
        'default'   => 'Free the Internet',
		'transport' => 'refresh',
		'sanitize_callback' => 'do_nothing',
    ) );
    $wp_customize->add_setting( 'sub_tagline' , array(
        'default'   => 'Across the Great Wall we can reach every corner in the world',
		'transport' => 'refresh',
		'sanitize_callback' => 'do_nothing',
    ) );
    $wp_customize->add_setting( 'favicon' , array(
        'default'   => '',
        'transport' => 'refresh',
        'sanitize_callback' => 'absint',
    ) );

    $wp_customize->add_section( 'article_setting' , array(
        'title'      => __( 'Article Setting','default'),
        'priority'   => 20,
    ) );
    $wp_customize->add_setting( 'show_featured_image_in_single' , array(
        'default'   => false,
        'transport' => 'refresh',
        'sanitize_callback' => 'inlineamp_sanitize_checkbox',
    ) );

    /* Addtional JS */
    $wp_customize->add_section( 'more_js' , array(
        'title'      => __( 'Additional JS','default'),
        'description' => __('You can paste your additional JavaScript code here, such as Google AdSense or Google Analytics code.','default'),
    ) );
    $wp_customize->add_setting( 'header_js' , array(
        'default'   => '',
		'transport' => 'refresh',
		'sanitize_callback' => 'do_nothing',
    ) );

    $wp_customize->add_setting( 'body_js' , array(
        'default'   => '',
		'transport' => 'refresh',
		'sanitize_callback' => 'do_nothing',
    ) );

    $wp_customize->add_control(
        'input_header_js', 
        array(
            'label'    => __( 'Insert to Header','default'),
            'section'  => 'more_js',
            'settings' => 'header_js',
            'type'     => 'textarea',
        )
    );

    $wp_customize->add_control(
        'input_body_js', 
        array(
            'label'    => __( 'Insert to Body','default'),
            'section'  => 'more_js',
            'settings' => 'body_js',
            'type'     => 'textarea',
        )
    );   

    /* Addtional CSS */
    $wp_customize->add_section( 'more_css' , array(
        'title'      => __( 'Additional CSS','default'),
        'description' => __('You can paste your additional css code here.','default'),
    ) );

    $wp_customize->add_setting( 'header_css' , array(
        'default'   => '',
		'transport' => 'refresh',
		'sanitize_callback' => 'do_nothing',
    ) );

    $wp_customize->add_control(
        'input_header_css', 
        array(
            'label'    => __( 'Insert to Header','default'),
            'section'  => 'more_css',
            'settings' => 'header_css',
            'type'     => 'textarea',
        )
    );
    
    $wp_customize->add_control(
        'input_blog_title', 
        array(
            'label'    => __( 'Blog Title','default'),
            'section'  => 'header_setting',
            'settings' => 'blog_title',
            'type'     => 'text',
        )
    );

    $wp_customize->add_control(
        'input_main_tagline', 
        array(
            'label'    => __( 'Main tagline','default'),
            'section'  => 'header_setting',
            'settings' => 'main_tagline',
            'type'     => 'text',
        )
    );

    $wp_customize->add_control(
        'input_sub_tagline', 
        array(
            'label'    => __( 'Sub tagline','default'),
            'section'  => 'header_setting',
            'settings' => 'sub_tagline',
            'type'     => 'textarea',
        )
    );

    $wp_customize->add_control( new WP_Customize_Site_Icon_Control( $wp_customize, 'set_favicon',
        array(
            'label' => __( 'Favicon' ,'default'),
            'description' => __( 'Favicon is what you see in <strong>browser tabs</strong>, bookmark bars','default'),
            'section' => 'header_setting',
            'settings' => 'favicon',
            'width' => 32, 
            'height' => 32, 
        )
    ) );

    $wp_customize->add_control(
        'show_featured_image_in_single',
        array(
            'label'    => __( 'Show featured image above article content','default'),
            'section'  => 'article_setting',
            'settings' => 'show_featured_image_in_single',
            'type'     => 'checkbox',
        )
    );
    
};

add_action( 'customize_register', 'my_customize_register' );

function my_menus() {
	$locations = array(
		'primary'  => __( 'Top Header Menu','default'),
		'footer'   => __( 'Footer Menu','default'),
	);

	register_nav_menus( $locations );
}

add_action( 'init', 'my_menus' );


// setting excerpt
add_filter('excerpt_more', function(){
    return '...';
});

// check if spider
function is_spider() {
    $agent= strtolower($_SERVER['HTTP_USER_AGENT']);
    if (!empty($agent)) {
            $spiders= array(
                'Googlebot', 'Baiduspider', 'ia_archiver', 
                'R6_FeedFetcher', 'NetcraftSurveyAgent', 
                'Sogou web spider', 'bingbot', 'Yahoo! Slurp', 
                'facebookexternalhit', 'PrintfulBot', 'msnbot', 
                'Twitterbot', 'UnwindFetchor', 'urlresolver'
            );
            foreach($spiders as $val) {
                if (strpos($agent, strtolower($val)) !== false) {
                    return true;
                }
            }
    } else {
            return false;
    }
}

// add views
function set_post_views()
{
    if (is_singular() && !is_spider())
    {
        $post_id = get_the_ID();
        if($post_id)
        {
            $post_views = (int)get_post_meta($post_id, 'views', true);
            update_post_meta($post_id, 'views', ($post_views+1));
        }
    }
}

add_action('the_post', 'set_post_views');

// add likes
function set_post_likes()
{
    check_ajax_referer( 'inlineamp-like' );

    $id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( ! $id || 'publish' !== get_post_status( $id ) ) {
        wp_send_json_error( array( 'message' => 'Invalid post.' ), 400 );
    }

    $raters = (int)get_post_meta($id,'likes',true);
    if (!isset($_COOKIE['likes_'.$id])) {
        $raters += 1;
        setcookie('likes_'.$id,$id,time() + 99999999,'/',false,false);
        update_post_meta($id, 'likes', $raters);
    }

    wp_send_json(['likes'=>$raters, 'class'=>'likes-button-active likes-button']);
}

add_action('wp_ajax_nopriv_likes', 'set_post_likes');
add_action('wp_ajax_likes', 'set_post_likes');

// sidebar

function follow_scheme_replace($url) {
    return preg_replace('/^(http|https):\/\//', '//', $url, 1);
}

// search
class my_search extends WP_Widget {
	public function __construct() {
		$widget_ops = array(
			'classname'                   => 'widget_search',
			'description'                 => __( 'A search form for your site.' ,'default'),
			'customize_selective_refresh' => true,
		);
		parent::__construct( 'search', _x( 'Search', 'Search widget','default' ), $widget_ops );
	}

	public function widget( $args, $instance ) {
		$title = ! empty( $instance['title'] ) ? $instance['title'] : '';

		$title = apply_filters( 'widget_title', $title, $instance, $this->id_base );

		echo $args['before_widget'];
		if ( $title ) {
			echo $args['before_title'] . $title . $args['after_title'];
		}

        echo 
        '<form target="_top" role="search" method="get" class="search-form" action="'.esc_url(home_url('/')).'">
            <input required type="text" class="search-field" placeholder="' . esc_attr(inlineamp_frontend_text('search')) . '" value="' . esc_attr(get_search_query()) . '" name="s" />
            <button type="submit" class="search-submit"></button>
        </form>';

        echo $args['after_widget'];
	}

	public function form( $instance ) {
		$instance = wp_parse_args( (array) $instance, array( 'title' => '' ) );
		$title    = $instance['title'];
		?>
		<p><label for="<?php echo $this->get_field_id( 'title' ); ?>"><?php _e( 'Title:','default' ); ?> <input class="widefat" id="<?php echo $this->get_field_id( 'title' ); ?>" name="<?php echo $this->get_field_name( 'title' ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" /></label></p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		$instance          = $old_instance;
		$new_instance      = wp_parse_args( (array) $new_instance, array( 'title' => '' ) );
		$instance['title'] = sanitize_text_field( $new_instance['title'] );
		return $instance;
	}

}

function my_sidebar_registration() {
	global $wp_widget_factory; 

    unregister_widget('WP_Widget_Media_Audio');   // remove audio
    unregister_widget('WP_Widget_Media_Video');   // remove video
    unregister_widget('WP_Widget_Media_Image');   // remove image
    unregister_widget('WP_Widget_Media_Gallery');   // remove galley
    unregister_widget('WP_Widget_Calendar');   // remove calendar
    unregister_widget('WP_Nav_Menu_Widget');   // remove nav menu
    unregister_widget('WP_Widget_Pages');   // remove pages menu
    unregister_widget('WP_Widget_RSS');   // remove rss
    unregister_widget('WP_Widget_Text');   // remove text
    unregister_widget('WP_Widget_Tag_Cloud');   // remove tag cloud
    unregister_widget('WP_Widget_Search');   // remove search
    
    register_widget('my_search');

    register_sidebar(array(
        'name' => __( 'Sidebar','default'),
        'id' => 'my-sidebar',
        'before_widget' => '<aside id="%1$s" class="widget %2$s">',
        'after_widget' => '</aside>',
        'before_title' => '<h4 class="widget-title">',
        'after_title' => '</h4>'
	));
	// remove hard core css
	remove_action( 'wp_head', array( $wp_widget_factory->widgets['WP_Widget_Recent_Comments'], 'recent_comments_style' ) );
}

add_action( 'widgets_init', 'my_sidebar_registration' );

// comments form
remove_action( 'comment_form', 'wp_comment_form_unfiltered_html_nonce' );

function my_comment_form() 
{
    $commenter = wp_get_current_commenter();
    comment_form(
        array('format'=>"html5", 
              'fields' => array(
                'author' => sprintf(
                    '<p class="comment-form-author">%s</p>',
                    sprintf(
                        '<input id="author" name="author" type="text" value="%s" size="30" maxlength="245"  placeholder="%s" />',
                        esc_attr( $commenter['comment_author'] ),
                        esc_html(inlineamp_frontend_text('comment_name')).'*'
                    )
                ),
                'email'  => sprintf(
                    '<p class="comment-form-email">%s</p>',
                    sprintf(
                        '<input id="email" name="email" type="email" value="%s" size="30" maxlength="100" aria-describedby="email-notes"  placeholder="%s" />',
                        esc_attr( $commenter['comment_author_email'] ),
                        esc_html(inlineamp_frontend_text('comment_email')).'*'
                    )
                ),
                'url'    => sprintf(
                    '<p class="comment-form-url">%s</p>',
                    sprintf(
                        '<input id="url" name="url" type="url" value="%s" size="30" maxlength="200" placeholder="%s" />',
                        esc_attr( $commenter['comment_author_url'] ),
                        esc_html(inlineamp_frontend_text('comment_website'))
                    )
                ),
              ),
              'comment_notes_before' => '',
              'label_submit' => inlineamp_frontend_text('comment_submit'),
              'title_reply' => inlineamp_frontend_text('comment_reply'),
              'comment_field' =>
              '<div class="comment-error" aria-live="polite"></div>
              <p class="comment-form-comment">
              <textarea id="comment" class="comment-content" name="comment" maxlength="65525" placeholder="'.esc_attr(inlineamp_frontend_text('comment_content')).'*"></textarea>
              </p>',
    ));
}

// load minify css
function load_css($slug, $name = null)
{
    get_template_part($slug, $name);
}

// more excerpt
function reset_excerpt_length($length) {
	$new_length = 150;
    return $new_length;
}
add_filter('excerpt_length', 'reset_excerpt_length');

function inlineamp_avatar_query_vars($query_vars) {
    $query_vars[] = 'inlineamp_avatar';
    return $query_vars;
}
add_filter('query_vars', 'inlineamp_avatar_query_vars');

function inlineamp_local_avatar_url($url) {
    $url_parts = wp_parse_url($url);
    $gravatar_hosts = array(
        'secure.gravatar.com',
        'gravatar.com',
        'www.gravatar.com',
        '0.gravatar.com',
        '1.gravatar.com',
        '2.gravatar.com',
    );

    if ( empty($url_parts['host']) || ! in_array(strtolower($url_parts['host']), $gravatar_hosts, true) ) {
        return $url;
    }

    if ( empty($url_parts['path']) || ! preg_match('#^/avatar(?:/([a-f0-9]{32}|[a-f0-9]{64}))?/?$#i', $url_parts['path'], $matches) ) {
        return $url;
    }

    $avatar_args = array(
        'inlineamp_avatar' => empty($matches[1]) ? 'anonymous' : strtolower($matches[1]),
    );
    parse_str(isset($url_parts['query']) ? $url_parts['query'] : '', $original_args);

    foreach ( array('s', 'd', 'r', 'f') as $parameter ) {
        if ( isset($original_args[$parameter]) && is_scalar($original_args[$parameter]) ) {
            $avatar_args[$parameter] = (string) $original_args[$parameter];
        }
    }

    return add_query_arg($avatar_args, home_url('/'));
}
add_filter('get_avatar_url', 'inlineamp_local_avatar_url');

function inlineamp_serve_avatar() {
    $hash = get_query_var('inlineamp_avatar');
    if ( empty($hash) ) {
        return;
    }

    $request_method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ( ! in_array($request_method, array('GET', 'HEAD'), true) ) {
        status_header(405);
        header('Allow: GET, HEAD');
        header('Cache-Control: no-store');
        exit;
    }

    $avatar_id = strtolower(sanitize_key($hash));
    $is_anonymous = 'anonymous' === $avatar_id;
    if ( ! $is_anonymous && ! preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{64})$/', $avatar_id) ) {
        status_header(400);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Invalid avatar hash.';
        exit;
    }

    $upstream_args = array();
    foreach ( array('s', 'd', 'r', 'f') as $parameter ) {
        if ( ! isset($_GET[$parameter]) || is_array($_GET[$parameter]) ) {
            continue;
        }

        $value = sanitize_text_field(wp_unslash($_GET[$parameter]));
        if ( 's' === $parameter ) {
            if ( ! preg_match('/^\d+$/D', $value) ) {
                continue;
            }
            $value = (string) min(512, max(1, (int) $value));
        }
        if ( 'r' === $parameter ) {
            $value = strtolower($value);
            if ( ! in_array($value, array('g', 'pg', 'r', 'x'), true) ) {
                continue;
            }
        }
        if ( 'f' === $parameter ) {
            $value = strtolower($value);
            if ( 'y' !== $value ) {
                continue;
            }
        }
        if ( '' !== $value && strlen($value) <= 2048 ) {
            $upstream_args[$parameter] = $value;
        }
    }

    $upstream_url = add_query_arg(
        $upstream_args,
        'https://secure.gravatar.com/avatar/' . ( $is_anonymous ? '' : $avatar_id )
    );
    $response = wp_safe_remote_get(
        $upstream_url,
        array(
            'timeout' => 10,
            'redirection' => 3,
            'headers' => array(
                'Accept' => 'image/*',
            ),
            'limit_response_size' => 1048576,
        )
    );

    if ( is_wp_error($response) ) {
        status_header(502);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        echo 'Avatar service unavailable.';
        exit;
    }

    $status_code = (int) wp_remote_retrieve_response_code($response);
    $content_type = wp_remote_retrieve_header($response, 'content-type');
    $body = wp_remote_retrieve_body($response);

    if ( 0 !== strpos((string) $content_type, 'image/') ) {
        status_header(502);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        echo 'Invalid avatar response.';
        exit;
    }

    status_header($status_code);
    header('Content-Type: ' . sanitize_text_field($content_type));
    header('Content-Length: ' . strlen($body));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400, s-maxage=86400');

    if ( 'HEAD' !== $request_method ) {
        echo $body;
    }
    exit;
}
add_action('template_redirect', 'inlineamp_serve_avatar');

// disable block editor
add_filter('use_block_editor_for_post', '__return_false', 10);

// add editor style for theme
function editor_styles() {
    add_editor_style("style-editor.css");
}
add_action( "init", "editor_styles");

function do_cron()
{
    // This trick takes me 24 hours. sigh...
    $microtime = sprintf( '%.22F', microtime( true ) );
    $cron_url = site_url("wp-cron.php?doing_wp_cron={$microtime}");
    set_transient('doing_cron', $microtime);

    $curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL => $cron_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_ENCODING => "",
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_POSTFIELDS => "",
        CURLOPT_NOSIGNAL => 1,
        CURLOPT_TIMEOUT_MS => 100,
    ]);

    curl_exec($curl);
    curl_close($curl);
}

// disable wptexturize
remove_filter('the_content', 'wptexturize');

// 允许子站点管理员使用未过滤的 HTML
add_filter( 'map_meta_cap', function( $caps, $cap, $user_id, $args ) {
    if ( 'unfiltered_html' !== $cap ) {
        return $caps;
    }

    $user = get_userdata( $user_id );
    if ( $user && in_array( 'administrator', (array) $user->roles, true ) ) {
        return [ 'unfiltered_html' ];
    }

    return $caps;
}, 1, 4 );

// 禁止编辑器可视模式
add_filter( 'user_can_richedit', '__return_false' );


