<!doctype html>
<html <?php language_attributes(); ?>>
    <head>
        <?php get_header() ?>
        <style>
<?php load_css("css/global") ?>
<?php load_css("css/head",'common') ?>
<?php load_css("css/head",'menu') ?>            
<?php load_css("css/main",'body') ?>  
<?php load_css("css/main", 'sidebar') ?>  
<?php load_css("css/footer", 'common') ?>

<?php load_css("css/singular", 'singular') ?>
<?php load_css("css/content") ?>

        </style>
    </head>
    <body <?php body_class(); ?>>
        <?php wp_body_open(); ?>
        <?php
        echo get_theme_mod('body_js', '');
        ?>
        <?php if (has_nav_menu('primary')):?>
        <input type="checkbox" id="header-menu-button"/>
        <?php endif; ?>
        <header id="commonTop"
        <?php if ( get_header_image() ) : ?>
			style="background: url('<?php header_image(); ?>') 100% / cover no-repeat;"
		<?php endif; ?>>
            <div class="top-container">
                <?php get_template_part('components/title-menus'); ?>
                <?php get_template_part('components/tagline'); ?>
            </div>
        </header>
        <main>
            <div class="main-container">
                <?php while (have_posts()): ?>
                    <?php the_post(); ?>
                    
                    <div class="article-info">
                        <?php get_template_part('components/meta-category'); ?>
                        <h2 class="article-title">
                            <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                        </h2>
                        <div class="flex-box"> 
                            <div class="flex-box post-meta-box">
                                <a class="post-meta" href="<?php echo esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ) ?>"><span class="iconfont icon-mr-postmeta">&#xe644;</span><?php esc_html(the_author()); ?></a>
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta">&#xe643;</span><?php echo esc_html(inlineamp_localized_post_date()); ?></span>
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta">&#xe630;</span><?php comments_number('0', '1', '%'); ?></span>
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta">&#xe62e;</span><?php echo (int)get_post_meta(get_the_ID(), 'views', true); ?></span>
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta icon-like-sp">&#xe64a;</span><span class="post-like-count"><?php echo (int)get_post_meta(get_the_ID(),'likes',true); ?></span></span>
                                <?php if ($edit_link = get_edit_post_link(get_the_ID())): ?>
                                    <a class="post-meta edit-link" href="<?php echo esc_url($edit_link);?>"><span class="iconfont icon-mr-postmeta">&#xe633;</span><?php echo esc_html(inlineamp_frontend_text('edit')); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php if ( get_theme_mod( 'show_featured_image_in_single', false ) && has_post_thumbnail() ): ?>
                        <figure class="post-featured-image">
                            <?php the_post_thumbnail( 'large', array( 'class' => 'post-featured-image-img' ) ); ?>
                        </figure>
                    <?php endif; ?>
                    <div class="<?php echo post_password_required() ? 'content' : 'article-content'; ?>">
                        <?php 
                            if (post_password_required()) {
                                echo get_the_password_form();
                            } else {
                                the_content();
                            }
                        ?>
                        <?php
                        wp_link_pages(
                            array(
                                'before'      => '<nav class="nav-links">',
                                'after'       => '</nav>',
                            )
                        );
                        ?>                    
                    </div>
                <?php endwhile; ?>
                <form
                class="likes-form"
                method="post"
                action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
                >
                    <input type="hidden" name="post_id" value="<?php echo get_the_ID() ?>" />
                    <input type="hidden" name="action" value="likes" />
                    <button type="submit" class="likes-button <?php if (isset($_COOKIE['likes_'.get_the_ID()])) echo 'likes-button-active';?>">
                    <?php echo (int)get_post_meta(get_the_ID(),'likes',true); ?>
                    </button>
                </form>
                <nav class="post-nav">
                    <?php
                    $prev_post = get_previous_post();
                    $next_post = get_next_post();
                    ?>
                    <div class="nav-previous">
                        <?php if (!empty($prev_post)): ?>
                            <a class="post-nav-link-active" title="<?php echo esc_attr(get_the_title($prev_post->ID)); ?>" href="<?php echo esc_url(get_permalink($prev_post->ID)); ?>"><?php echo esc_html(inlineamp_frontend_text('previous_post')); ?></a>
                        <?php else: ?>
                            <a><?php echo esc_html(inlineamp_frontend_text('previous_post')); ?></a>
                        <?php endif; ?>      
                    </div>
                    <div class="nav-next">
                        <?php if (!empty($next_post)): ?>
                            <a class="post-nav-link-active" title="<?php echo esc_attr(get_the_title($next_post->ID)); ?>" href="<?php echo esc_url(get_permalink($next_post->ID));?>"><?php echo esc_html(inlineamp_frontend_text('next_post')); ?></a>
                        <?php else: ?>
                            <a><?php echo esc_html(inlineamp_frontend_text('next_post')); ?></a>
                        <?php endif; ?>
                    </div>
                </nav>
                <div class="post-tags">
                    <?php
                    $post_tags = get_the_tags();
                    if ( $post_tags ) {
                        foreach ( $post_tags as $post_tag ) {
                            printf(
                                '<a href="%s">%s</a> ',
                                esc_url(get_tag_link($post_tag->term_id)),
                                esc_html(inlineamp_translate_term_name($post_tag->name))
                            );
                        }
                    }
                    ?>
                </div>
                <?php comments_template(); ?>
            </div>
            <div class="sidebar">
                <?php dynamic_sidebar('my-sidebar'); ?>
            </div>
            <?php get_template_part('components/scrolltop'); ?>
        </main> 
        <?php get_template_part('components/footer'); ?>
    </body>
</html>