<div class="flex-box meta-category">
<?php $category = get_the_category();
    foreach($category as $cate) {
        echo '<a class="post-cate" href="'.esc_url(get_category_link($cate->term_id)).'">'.esc_html(inlineamp_translate_term_name($cate->cat_name)).'</a>';
    }
?>
<?php if (is_sticky()):?>
    <div class="sticky-tag">
        <span class="sticky-text"></span>
    </div>
<?php endif; ?>
</div>