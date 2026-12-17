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
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta">&#xe643;</span><?php the_time( get_option( 'date_format' ) ); ?></span>
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta">&#xe630;</span><?php comments_number('0', '1', '%'); ?></span>
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta">&#xe62e;</span><?php echo (int)get_post_meta(get_the_ID(), 'views', true); ?></span>
                                <span class="post-meta" ><span class="iconfont icon-mr-postmeta icon-like-sp">&#xe64a;</span><span class="post-like-count"><?php echo (int)get_post_meta(get_the_ID(),'likes',true); ?></span></span>
                                <?php if ($edit_link = get_edit_post_link(get_the_ID())): ?>
                                    <a class="post-meta edit-link" href="<?php echo esc_url($edit_link);?>"><span class="iconfont icon-mr-postmeta">&#xe633;</span><?php _e('Edit','default')?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="content"> 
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
                            <a class="post-nav-link-active" title="<?php echo $prev_post->post_title;?>" href="<?php echo get_permalink($prev_post->ID); ?>"><?php _e('Previous Post','default')?></a>
                        <?php else: ?>
                            <a><?php _e('Previous Post','default')?></a>
                        <?php endif; ?>      
                    </div>
                    <div class="nav-next">
                        <?php if (!empty($next_post)): ?>
                            <a class="post-nav-link-active" title="<?php echo $next_post->post_title;?>" href="<?php echo get_permalink($next_post->ID);?>"><?php _e('Next Post','default')?></a>
                        <?php else: ?>
                            <a><?php _e('Next Post','default')?></a>
                        <?php endif; ?>
                    </div>
                </nav>
                <?php
                    $share_url = rawurlencode( get_permalink() );
                    $share_title = rawurlencode( get_the_title() );
                    $share_image = rawurlencode( (string) get_the_post_thumbnail_url( get_the_ID(), 'full' ) );
                ?>
                <div class="social-share">
                    <div class="social-share-box">
                        <a class="rounded" href="<?php echo esc_url( 'mailto:?subject=' . $share_title . '&body=' . $share_url ); ?>" aria-label="<?php esc_attr_e( 'Share by email', 'default' ); ?>">Email</a>
                    </div>
                    <div class="social-share-box">
                        <a class="rounded" href="<?php echo esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . $share_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on LinkedIn', 'default' ); ?>">in</a>
                    </div>
                    <div class="social-share-box">
                        <a class="rounded" href="<?php echo esc_url( 'https://pinterest.com/pin/create/button/?url=' . $share_url . '&description=' . $share_title . '&media=' . $share_image ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on Pinterest', 'default' ); ?>">P</a>
                    </div>
                    <div class="social-share-box">
                        <a class="rounded" href="<?php echo esc_url( 'https://www.tumblr.com/widgets/share/tool?canonicalUrl=' . $share_url . '&title=' . $share_title ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on Tumblr', 'default' ); ?>">t</a>
                    </div>
                    <div class="social-share-box">
                        <a class="rounded" href="<?php echo esc_url( 'https://twitter.com/intent/tweet?url=' . $share_url . '&text=' . $share_title ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on X', 'default' ); ?>">X</a>
                    </div>
                    <div class="social-share-box">
                        <a class="rounded" href="<?php echo esc_url( 'https://wa.me/?text=' . $share_title . '%20' . $share_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on WhatsApp', 'default' ); ?>">W</a>
                    </div>
                    <div class="social-share-box">
                        <a class="rounded" href="<?php echo esc_url( 'https://social-plugins.line.me/lineit/share?url=' . $share_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Share on LINE', 'default' ); ?>">L</a>
                    </div>
                </div>
                <div class="post-tags">
                    <?php if ( get_the_tags() ) { the_tags('', '', ''); } ?>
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