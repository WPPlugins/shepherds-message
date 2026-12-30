<?php
/**
 * Shortcodes, for a church that wants sermons inside a page it already has
 * rather than at their own address.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [shepherds_message_sermons limit="5"] lists the most recent sermons as links.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function shepmsg_shortcode_sermons( $atts ) {
	$atts = shortcode_atts(
		array(
			'limit'  => 5,
			'series' => '',
		),
		$atts,
		'shepherds_message_sermons'
	);

	$list = shepmsg_list_sermons(
		array(
			'limit'  => max( 1, min( 50, (int) $atts['limit'] ) ),
			'series' => sanitize_text_field( $atts['series'] ),
		)
	);
	if ( false === $list ) {
		// The service did not answer. A page cache may keep this page for hours,
		// so it has the way to the sermons in it rather than a gap.
		return '<p><a href="' . esc_url( shepmsg_url() ) . '">See our sermons</a></p>';
	}
	if ( empty( $list['data'] ) ) {
		return '';
	}
	// For a list placed where shepmsg_enqueue_styles() could not see it, such as
	// a widget: WordPress then prints the stylesheet at the end of the page.
	wp_enqueue_style( 'shepherds-message' );

	$out = '<ul class="sm-list">';
	foreach ( $list['data'] as $s ) {
		if ( empty( $s['slug'] ) || empty( $s['title'] ) ) {
			continue;
		}
		$url  = shepmsg_url( $s['slug'] );
		$meta = array();
		if ( ! empty( $s['date'] ) ) {
			$meta[] = date_i18n( get_option( 'date_format' ), strtotime( $s['date'] ) );
		}
		if ( ! empty( $s['speaker'] ) ) {
			$meta[] = $s['speaker'];
		}
		$out .= '<li class="sm-item">';
		$out .= '<a href="' . esc_url( $url ) . '">' . esc_html( $s['title'] ) . '</a>';
		if ( ! empty( $meta ) ) {
			$out .= '<div class="sm-meta">' . esc_html( implode( ' · ', $meta ) ) . '</div>';
		}
		$out .= '</li>';
	}
	$out .= '</ul>';
	return $out;
}
add_shortcode( 'shepherds_message_sermons', 'shepmsg_shortcode_sermons' );

/**
 * [shepherds_message_live] shows the live stream where it is placed, when the
 * church is live now, and nothing otherwise.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function shepmsg_shortcode_live( $atts ) {
	$atts = shortcode_atts(
		array(
			'heading' => 'h2',
		),
		$atts,
		'shepherds_message_live'
	);
	return shepmsg_live_html( (string) $atts['heading'] );
}
add_shortcode( 'shepherds_message_live', 'shepmsg_shortcode_live' );
