<?php
/**
 * A sermon's video, the live stream, and what a church's own site counts.
 *
 * Both play in Shepherd's Message's own player, the embed widget's `<sm-video>`
 * and `<sm-live>` (#2532): the library's controls and captions, and for a live
 * service the library's Sunday behavior (picking up after a dropped stream, the
 * rewind window, the waiting and ended states, renewing its links). The widget
 * is the service's own script, loaded from the church's delivery URL and only
 * when that is at the service's own domain (shepmsg_is_service_base()), which
 * WordPress.org's guideline 8 allows for a service's code. hls.js is not
 * the service's, so the plugin keeps shipping it (#2239): the widget's script
 * tag names this plugin's `js/hls.js` with `data-hls`, and a browser loads it
 * once a player comes near the screen (#3509).
 *
 * The page carries no video links, which are signed and lapse: the widget asks
 * for them in the visitor's browser. So a page with a video or the stream may
 * be cached like any other. The widget counts a video's plays and watching
 * itself; a small footer script, `js/player.js`, counts the visit to a sermon
 * page and a play of its audio, from the visitor's browser, because the
 * delivery API counts people and not servers.
 *
 * Without JavaScript the audio player stays and the video draws nothing, so a
 * sermon is never left with a player that does nothing.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the widget once per request, from the delivery URL, as a module, with
 * this plugin's hls.js named on its script tag.
 *
 * @return bool Whether it is on the page: false until the plugin has a URL and a
 *              key, and for a URL that is not at the service's own domain.
 */
function shepmsg_enqueue_widget() {
	static $done = false;
	if ( $done ) {
		return true;
	}
	$base = shepmsg_normalize_api_base( get_option( 'shepmsg_api_base', '' ) );
	$key  = trim( (string) get_option( 'shepmsg_api_key', '' ) );
	if ( '' === $base || '' === $key || ! shepmsg_is_service_base( $base ) ) {
		return false;
	}
	$done = true;
	wp_enqueue_script( 'shepherds-message-widget', $base . '/widget/sm-widget.js', array(), SHEPMSG_PLUGIN_VERSION, true );
	add_filter( 'script_loader_tag', 'shepmsg_widget_tag', 10, 2 );
	return true;
}

/**
 * The widget's script tag as a module, naming this plugin's copy of hls.js.
 *
 * WordPress 6.0, the plugin's floor, has no way to enqueue a module, so the
 * tag WordPress writes is changed here: any `type` it carries goes (a classic
 * theme gets `text/javascript`, and the first of two would win), and the
 * module's type and `data-hls` go in its place.
 *
 * @param string $tag    The tag WordPress wrote.
 * @param string $handle Its script handle.
 * @return string
 */
function shepmsg_widget_tag( $tag, $handle ) {
	if ( 'shepherds-message-widget' !== $handle ) {
		return $tag;
	}
	// The version keeps a browser from an older copy.
	$hls = add_query_arg( 'ver', SHEPMSG_PLUGIN_VERSION, plugins_url( 'js/hls.js', SHEPMSG_PLUGIN_FILE ) );
	return shepmsg_module_tag( $tag, esc_url( $hls ) );
}

/**
 * Loads the footer script once per request: the visit to a sermon page, a play
 * of its audio, and the audio player stepping aside for a video. The key is the
 * church's read-only pk_ key, which the widget puts in a church's page in the
 * same way.
 *
 * @param string $visit_slug Sermon whose page this is, to count its visit and
 *                           plays, or ''.
 */
function shepmsg_enqueue_player( $visit_slug = '' ) {
	static $done = false;
	if ( $done ) {
		return;
	}
	$base = shepmsg_normalize_api_base( get_option( 'shepmsg_api_base', '' ) );
	$key  = trim( (string) get_option( 'shepmsg_api_key', '' ) );
	if ( '' === $base || '' === $key ) {
		return;
	}
	$done = true;
	wp_enqueue_script( 'shepherds-message-player', plugins_url( 'js/player.js', SHEPMSG_PLUGIN_FILE ), array(), SHEPMSG_PLUGIN_VERSION, true );
	$config = array(
		'base'  => $base,
		'key'   => $key,
		'visit' => (string) $visit_slug,
	);
	// What the script reads, set just before it runs.
	wp_add_inline_script(
		'shepherds-message-player',
		'window.shepmsgPlayer=' . wp_json_encode( $config, JSON_HEX_TAG ) . ';',
		'before'
	);
}

/**
 * The sermon's video, in the widget's `<sm-video>`. The audio player beside it
 * stays until the widget is running, stays if the visitor has started it, and
 * comes back if the sermon turns out to have no video, or it cannot play here
 * (the footer script).
 *
 * @param string $slug   Sermon slug.
 * @param string $title  Sermon title, to name the video.
 * @param string $aspect The picture's shape, `width / height`, or ''.
 * @return string HTML, escaped, or '' when the widget is not on the page.
 */
function shepmsg_video_html( $slug, $title, $aspect ) {
	if ( ! shepmsg_enqueue_widget() ) {
		return '';
	}
	$key  = trim( (string) get_option( 'shepmsg_api_key', '' ) );
	$out  = '<sm-video class="sm-video" data-shepmsg-video';
	$out .= ' key="' . esc_attr( $key ) . '"';
	$out .= ' slug="' . esc_attr( $slug ) . '"';
	$out .= ' label="' . esc_attr( 'Video of ' . $title ) . '"';
	if ( '' !== $aspect ) {
		$out .= ' aspect="' . esc_attr( $aspect ) . '"';
	}
	$out .= '></sm-video>';
	return $out;
}

/**
 * The live stream, in the widget's `<sm-live>`, or '' when nothing is live now.
 *
 * The server still asks whether the church is live, through the plugin's
 * half-minute cache, so a page view costs no request of its own while nothing
 * is: the widget then asks once in the visitor's browser and draws the
 * service's name, the stream and the library's live controls, and says when
 * the service has ended, so a page cached during a service stays right.
 *
 * @param string $level Heading tag for the service's name, 'h2' by default.
 * @return string HTML, escaped.
 */
function shepmsg_live_html( $level = 'h2' ) {
	if ( ! shepmsg_is_live_now() || ! shepmsg_enqueue_widget() ) {
		return '';
	}
	$key = trim( (string) get_option( 'shepmsg_api_key', '' ) );
	return '<sm-live class="sm-live" key="' . esc_attr( $key ) . '" heading-level="' . esc_attr( (string) shepmsg_heading_level( $level ) ) . '"></sm-live>';
}

/**
 * The elements this file builds and every attribute it gives them, for
 * wp_kses() where a template prints one.
 *
 * @return array
 */
function shepmsg_player_tags() {
	return array(
		'sm-video' => array(
			'class'              => true,
			'data-shepmsg-video' => true,
			'key'                => true,
			'slug'               => true,
			'label'              => true,
			'aspect'             => true,
		),
		'sm-live'  => array(
			'class'         => true,
			'key'           => true,
			'heading-level' => true,
		),
	);
}
