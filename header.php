<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
<?php
    if ($icon = wp_get_attachment_url(get_theme_mod('favicon'))) {
        echo '<link rel="icon" href="' . esc_url( $icon ) . '">';
    }
?>

<?php
echo get_theme_mod('header_js', '');
?>
