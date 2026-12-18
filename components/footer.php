<footer>
    <div class="footer-container">
        <div class="footer-menus">
            <?php
                wp_nav_menu(
                    array(
                        'fallback_cb' => function() { return ''; },
                        'container'  => 'nav',
                        'theme_location' => 'footer',
                    )
                );
            ?>
        </div>
        <div class="footer-bottom">
            <?php inlineamp_render_language_switcher(); ?>
            <div class="footer-copyright">
                <p>
                    Copyright &copy;<?php echo esc_html(date_i18n('Y')); ?>
                    <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html(inlineamp_translate_frontend_string(get_theme_mod('blog_title'))); ?></a>.
                    <?php echo esc_html(inlineamp_frontend_text('all_rights_reserved')); ?>
                </p>
                <p>
                    <a href="<?php echo esc_url('https://wordpress.org/'); ?>"><?php echo esc_html(inlineamp_frontend_text('powered_by')); ?></a>
                    <span aria-hidden="true">•</span>
                    <a href="https://github.com/justid/InlineAMP">Theme Inline AMP</a>
                </p>
            </div>
        </div>
    </div>
</footer>
<?php wp_footer(); ?>