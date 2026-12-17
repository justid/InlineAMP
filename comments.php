<div id="comments" class="comments content">
    <?php if (post_password_required()) : ?>
    <p><?php echo esc_html(inlineamp_frontend_text('password_message')); ?></p>
    <?php else: ?>
        <?php if (have_comments()) : ?>
            <h2><?php comments_number(
                inlineamp_frontend_text('no_responses'),
                inlineamp_frontend_text('one_response'),
                inlineamp_frontend_text('many_responses')
            ); ?></h2>
            <ul>
                <?php echo wp_list_comments(['echo'=>false]);?>
            </ul>
            <?php if (get_comment_pages_count() > 1): ?>
                <nav class="nav-links">
                <?php paginate_comments_links(
                        array(
                            'show_all' => true,
                            'prev_next' => false,
                        )
                ) ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ( !comments_open() && post_type_supports( get_post_type(), 'comments' ) ) : ?>
			<p>
			<?php 
				$comments_closed = inlineamp_frontend_text('comments_off');
				echo $comments_closed;
			?>
			</p>
        <?php else: ?>
            <?php my_comment_form(); ?>
        <?php endif; ?>
    <?php endif; ?>
</div>