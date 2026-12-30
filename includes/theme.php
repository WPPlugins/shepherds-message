<?php
/**
 * The page around a sermon template: the active theme's header and footer.
 *
 * A classic theme has header.php and footer.php, and get_header() and
 * get_footer() print them. A block theme has neither: its header and footer
 * are template parts, and WordPress builds the document itself
 * (wp-includes/template-canvas.php). Calling get_header() there falls back to
 * WordPress's deprecated theme-compat files, which print a bare document with
 * none of the theme in it, so before 0.5.1 a sermon page on a block theme had
 * no site header, no navigation, no footer and no layout (#2232).
 *
 * So on a block theme the templates are wrapped the way the canvas wraps a
 * block template: the theme's own header and footer parts, inside
 * `wp-site-blocks`, with the content in the theme's content width.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * True when the active theme is a block theme.
 *
 * @return bool
 */
function shepmsg_is_block_theme() {
	return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
}

/**
 * The header or footer a template uses, by whatever name the theme gives it. A
 * theme can have several, for a landing page or a shop, and the one its own
 * pages have is the one ours should.
 *
 * @param array  $blocks Parsed blocks of the template.
 * @param string $area   'header' or 'footer'.
 * @return string The part's slug, or ''.
 */
function shepmsg_part_used( $blocks, $area ) {
	foreach ( $blocks as $block ) {
		if ( 'core/template-part' === $block['blockName'] && isset( $block['attrs']['slug'] ) ) {
			$slug = (string) $block['attrs']['slug'];
			$part = get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' );
			$tag  = isset( $block['attrs']['tagName'] ) ? $block['attrs']['tagName'] : '';
			if ( $area === $tag || false !== strpos( $slug, $area ) || ( null !== $part && $area === $part->area ) ) {
				return $slug;
			}
		}
		$inside = shepmsg_part_used( $block['innerBlocks'], $area );
		if ( '' !== $inside ) {
			return $inside;
		}
	}
	return '';
}

/**
 * One of the theme's template parts, rendered.
 *
 * A theme without a part of that name gives an empty string, and the page
 * goes without it. The theme is named because WordPress before 6.4 finds no part
 * for a block that does not name one (#3237).
 *
 * @param string $slug Header or footer: the part's slug, or else its area.
 * @return string
 */
function shepmsg_template_part( $slug ) {
	$index = get_block_template( get_stylesheet() . '//index', 'wp_template' );
	$name  = null === $index ? '' : shepmsg_part_used( parse_blocks( $index->content ), $slug );
	if ( '' === $name ) {
		// Not in that template itself: the part of the usual name, or the first
		// that says it is one.
		$parts = null === get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' )
			? get_block_templates( array( 'area' => $slug ), 'wp_template_part' )
			: array();
		$name  = empty( $parts ) ? $slug : $parts[0]->slug;
	}
	$part = array(
		'slug'    => $name,
		'theme'   => get_stylesheet(),
		'tagName' => $slug,
	);
	return (string) do_blocks( '<!-- wp:template-part ' . serialize_block_attributes( $part ) . ' /-->' );
}

/**
 * The class that gives a page of ours its margin and its column, on a site
 * whose theme does not (#3239). Most classic themes do not: their container is
 * in their page templates, and get_header() opens none. A block theme does, by
 * the layout classes shepmsg_page_open() gives it, from WordPress 6.1.
 *
 * @return string A space and the class, or ''.
 */
function shepmsg_page_class() {
	return shepmsg_is_block_theme() && is_wp_version_compatible( '6.1' ) ? '' : ' sm-page';
}

/**
 * A sermon's date as this site writes dates.
 *
 * @param string $date YYYY-MM-DD, or ''.
 * @return string
 */
function shepmsg_day( $date ) {
	return '' === (string) $date ? '' : date_i18n( get_option( 'date_format' ), strtotime( $date ) );
}

/** Opens the page: everything before a template's own content. */
function shepmsg_page_open() {
	if ( ! shepmsg_is_block_theme() ) {
		get_header();
		return;
	}

	// Both parts are built before wp_head() runs, so the styles and scripts
	// their blocks ask for are enqueued in time to be printed in the head.
	// The canvas keeps the same order, for the same reason.
	$header                         = shepmsg_template_part( 'header' );
	$GLOBALS['shepmsg_footer_part'] = shepmsg_template_part( 'footer' );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<?php
	// WordPress adds the viewport tag itself once it has resolved a block
	// template for the request, which it has by now on a block theme. This is
	// for the case where it has not.
	if ( false === has_action( 'wp_head', '_block_template_viewport_meta_tag' ) ) {
		echo '<meta name="viewport" content="width=device-width, initial-scale=1" />' . "\n";
	}
	wp_head();
	?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the theme's own header part, rendered by do_blocks(). ?>
	<div class="wp-block-group has-global-padding is-layout-constrained">
	<?php
}

/** Closes the page: everything after a template's own content. */
function shepmsg_page_close() {
	if ( ! shepmsg_is_block_theme() ) {
		get_footer();
		return;
	}
	$footer = isset( $GLOBALS['shepmsg_footer_part'] ) ? (string) $GLOBALS['shepmsg_footer_part'] : '';
	?>
	</div>
	<?php echo $footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the theme's own footer part, rendered by do_blocks(). ?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
}
