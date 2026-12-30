<?php
/**
 * Routing and the document head.
 *
 * Real WordPress URLs with real permalinks, server-rendered into the active
 * theme, which is the whole reason this exists rather than the embed widget:
 * a script tag in a page body gets none of this.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The archive's address on this site, as a path with no slash around it.
 *
 * @return string
 */
function shepmsg_archive_base() {
	$base = trim( (string) get_option( 'shepmsg_base_path', 'sermons' ), '/' );
	return '' === $base ? 'sermons' : $base;
}

/**
 * The full address of the archive, or of one sermon, written the way this
 * site's permalinks are: with a slash at the end or without one, and after
 * `index.php` where the server cannot do without it. Any other spelling is one
 * WordPress redirects, or cannot serve (#3237).
 *
 * @param string $slug Sermon slug, or '' for the archive.
 * @return string
 */
function shepmsg_url( $slug = '' ) {
	global $wp_rewrite;
	$path = trim( shepmsg_sermon_path( shepmsg_archive_base(), $slug ), '/' );
	return home_url( user_trailingslashit( '/' . $wp_rewrite->root . $path ) );
}

/**
 * Register the archive and single routes, once the plugin is connected. Before
 * that it has nothing to show there, and a church may well have a page of its
 * own at /sermons/ already, which activating the plugin must not hide (#3237).
 * Capitals are the same address: people type it from a bulletin.
 *
 * Early on `init`, before another plugin's rules. Where two plugins use one
 * address, the list and the sermons under it then come from the same one.
 */
function shepmsg_add_rewrite_rules() {
	if ( ! shepmsg_is_connected() ) {
		return;
	}
	$base = shepmsg_archive_base();
	add_rewrite_rule( '^(?i:' . $base . ')/?$', 'index.php?shepmsg_archive=1', 'top' );
	add_rewrite_rule( '^(?i:' . $base . ')/([^/]+)/?$', 'index.php?shepmsg_sermon=$matches[1]', 'top' );
}
add_action( 'init', 'shepmsg_add_rewrite_rules', 1 );

/**
 * Declare the query vars the rules set.
 *
 * @param array $vars Existing vars.
 * @return array
 */
function shepmsg_query_vars( $vars ) {
	$vars[] = 'shepmsg_archive';
	$vars[] = 'shepmsg_sermon';
	$vars[] = 'shepmsg_cursor';
	$vars[] = 'shepmsg_q';
	$vars[] = 'shepmsg_speaker';
	$vars[] = 'shepmsg_series';
	return $vars;
}
add_filter( 'query_vars', 'shepmsg_query_vars' );

/**
 * Keep a request of ours to what our addresses can say. Anything else in it,
 * such as `?p=1` or `?feed=rss2`, would have WordPress set up another page
 * around ours (#3237).
 *
 * @param array $vars The request's query vars.
 * @return array
 */
function shepmsg_request( $vars ) {
	// Compared as shepmsg_is_sermon_request() compares them, so that both say
	// the same of a `0`.
	if ( '' === ( $vars['shepmsg_archive'] ?? '' ) && '' === ( $vars['shepmsg_sermon'] ?? '' ) ) {
		return $vars;
	}
	return array_intersect_key( $vars, array_flip( array( 'shepmsg_archive', 'shepmsg_sermon', 'shepmsg_cursor', 'shepmsg_q', 'shepmsg_speaker', 'shepmsg_series' ) ) );
}
add_filter( 'request', 'shepmsg_request' );

/**
 * Rebuild the stored rules when they are not for the address the plugin has
 * now: once after it is connected, disconnected, moved, activated or updated,
 * on each site of a network by itself, and never otherwise. `shepmsg_rules_for`
 * is the version and the address they were last built for, or '' for none. With no note at all they
 * are rebuilt, because before 0.6.3 there was none, and the rules stored then
 * may hide a page of the church's own.
 *
 * On `wp_loaded`, after the rules above are registered and before WordPress
 * matches this request's address against the stored ones. Not on `wp`, which
 * comes after the match, and where the first visit after a change got "Page not
 * found" until 0.5.1. Not on `init`, where WordPress only makes a note to
 * rebuild later in the request, and a request that ends there never does.
 */
function shepmsg_maybe_flush_rewrite() {
	$rules = shepmsg_is_connected() ? SHEPMSG_PLUGIN_VERSION . ' ' . shepmsg_archive_base() : '';
	if ( get_option( 'shepmsg_rules_for', null ) === $rules ) {
		return;
	}
	flush_rewrite_rules( false );
	update_option( 'shepmsg_rules_for', $rules );
}
add_action( 'wp_loaded', 'shepmsg_maybe_flush_rewrite' );

/**
 * True when this request is one of ours. A query var that was not asked for is
 * ''. One can also arrive as an array, from `?shepmsg_sermon[]=x`, so none is
 * cast here: shepmsg_get_sermon() answers an array as not found.
 *
 * WordPress can print a page before it has a request to read, when another
 * plugin stops a visitor or fails, and get_query_var() is fatal then.
 */
function shepmsg_is_sermon_request() {
	if ( ! isset( $GLOBALS['wp_query'] ) ) {
		return false;
	}
	return ( '' !== get_query_var( 'shepmsg_sermon' ) ) || ( '' !== get_query_var( 'shepmsg_archive' ) );
}

/**
 * Say what our routes are not. WordPress takes an address with no query of its
 * own for the blog's home, so a sermon page had the home page's body classes,
 * and a title with the site's tagline in place of its name (#3237).
 *
 * @param WP_Query $query The query just parsed.
 */
function shepmsg_parse_query( $query ) {
	if ( $query->is_main_query() && shepmsg_is_sermon_request() ) {
		$query->is_home = false;
	}
}
add_action( 'parse_query', 'shepmsg_parse_query' );

/**
 * No posts of the blog's behind a page of ours. WordPress would fetch the
 * latest ten and leave the first as the current post, for the theme and for
 * other plugins to describe, and a theme with no 404 page of its own would list
 * them where a sermon is missing.
 *
 * @param array|null $posts Posts to use in place of a query, or null.
 * @param WP_Query   $query The query about to run.
 * @return array|null
 */
function shepmsg_posts_pre_query( $posts, $query ) {
	return $query->is_main_query() && shepmsg_is_sermon_request() ? array() : $posts;
}
add_filter( 'posts_pre_query', 'shepmsg_posts_pre_query', 10, 2 );

/**
 * Keep WordPress from calling a route of ours a 404 because the blog has no
 * posts. shepmsg_resolve_request() gives the verdict.
 *
 * @param bool $handled Whether something else has answered already.
 * @return bool
 */
function shepmsg_pre_handle_404( $handled ) {
	return $handled || shepmsg_is_sermon_request();
}
add_filter( 'pre_handle_404', 'shepmsg_pre_handle_404' );

/**
 * Ask the delivery API for what this address names, before anything prints, and
 * answer with the right status. What came back is kept in `shepmsg_found`,
 * which the template, the title and the head read, so all of them agree.
 */
function shepmsg_resolve_request() {
	if ( ! shepmsg_is_sermon_request() ) {
		return;
	}
	global $wp_query;
	$slug = get_query_var( 'shepmsg_sermon' );
	if ( '' !== $slug ) {
		$found = shepmsg_get_sermon( $slug );
	} else {
		$cursor = get_query_var( 'shepmsg_cursor' );
		// Not a cursor the delivery API could have handed out: the first page.
		$cursor = shepmsg_is_cursor( $cursor ) ? $cursor : '';
		$ask    = shepmsg_known_filters( shepmsg_filters() );
		$found  = shepmsg_find_sermons( $ask, $cursor );
		if ( null === $found && '' !== $cursor && '' !== $ask['q'] ) {
			// Not a page of this search. Its first page is, with the line to
			// call where there is one.
			$found = shepmsg_find_sermons( $ask, '' );
		}
		if ( null === $found && '' === $cursor && shepmsg_is_connected() ) {
			// The first page always exists, so this is a wrong delivery URL.
			$found = false;
		}
		// A cursor belongs to the search as it was asked, so the next page's
		// address says what this one's did.
		if ( null !== $ask ) {
			$ask['next'] = array_intersect_key( $ask, array_flip( array( 'q', 'speaker', 'series' ) ) );
		}
		if ( is_array( $found ) && ! empty( $found['verse'] ) ) {
			// The page says what was done, which is not what was chosen.
			$ask['every']   = '' !== $ask['speaker'] . $ask['series'];
			$ask['speaker'] = '';
			$ask['series']  = '';
		}
		set_query_var( 'shepmsg_ask', $ask );
	}
	set_query_var( 'shepmsg_found', $found );
	if ( shepmsg_is_filtered() ) {
		// The same word as shepmsg_robots(), where an SEO plugin that writes its
		// own robots tag cannot drop it.
		header( 'X-Robots-Tag: noindex, follow' );
	}

	if ( null === $found ) {
		// Not published, or not an address the delivery API could have. It is
		// genuinely missing, so the theme says so as it does for any page.
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	} elseif ( false === $found ) {
		// The delivery API did not answer or answered oddly. That says
		// nothing about whether the sermon exists, so it is not a 404: an
		// indexed permalink must not look permanently gone over a
		// transient outage or a delivery API deploy (#737). Retry-After
		// matches the short error cache in shepmsg_api_get(), so a visitor or
		// crawler that tries again soon gets past it.
		status_header( 503 );
		nocache_headers();
		header( 'Retry-After: ' . SHEPMSG_CACHE_TTL_ERROR );
	}
}
add_action( 'template_redirect', 'shepmsg_resolve_request' );

/**
 * Serve our own template for a route of ours that has an answer, and leave the
 * theme's own 404 to one that is missing.
 *
 * @param string $template Template WordPress chose.
 * @return string
 */
function shepmsg_template_include( $template ) {
	if ( ! shepmsg_is_sermon_request() || is_404() ) {
		return $template;
	}
	if ( ! is_array( get_query_var( 'shepmsg_found' ) ) ) {
		return __DIR__ . '/../templates/unavailable.php';
	}
	if ( '' !== get_query_var( 'shepmsg_sermon' ) ) {
		return __DIR__ . '/../templates/single.php';
	}
	return __DIR__ . '/../templates/archive.php';
}
add_filter( 'template_include', 'shepmsg_template_include' );

/**
 * The page title for our routes.
 *
 * @param array $parts Title parts.
 * @return array
 */
function shepmsg_document_title_parts( $parts ) {
	if ( ! shepmsg_is_sermon_request() || is_404() ) {
		return $parts;
	}
	$sermon         = get_query_var( 'shepmsg_found' );
	$parts['title'] = ( is_array( $sermon ) && ! empty( $sermon['title'] ) ) ? $sermon['title'] : shepmsg_archive_title();
	return $parts;
}
add_filter( 'document_title_parts', 'shepmsg_document_title_parts' );

/**
 * Canonical, description, Open Graph and schema.org.
 *
 * Emitted here rather than in the template so they land in <head> even on a
 * theme that renders its own header markup. A page that is missing, or could
 * not be asked for, has none of them: it is not the archive's address.
 */
function shepmsg_head_meta() {
	$sermon = shepmsg_is_sermon_request() ? get_query_var( 'shepmsg_found' ) : null;
	if ( ! is_array( $sermon ) ) {
		return;
	}
	$cfg    = shepmsg_embed_config();
	$church = isset( $cfg['church']['name'] ) ? (string) $cfg['church']['name'] : '';

	if ( '' === get_query_var( 'shepmsg_sermon' ) ) {
		if ( shepmsg_is_filtered() ) {
			// Not the archive itself, and not for search engines (shepmsg_robots()).
			return;
		}
		echo '<meta property="og:title" content="' . esc_attr( 'Sermons' ) . '" />' . "\n";
		// A later page is not a copy of the first, and saying so would have a
		// search engine pass over the sermons on it.
		if ( ! shepmsg_is_cursor( get_query_var( 'shepmsg_cursor' ) ) ) {
			$url = shepmsg_url();
			echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
			echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
		}
		return;
	}

	$permalink = shepmsg_url( isset( $sermon['slug'] ) ? $sermon['slug'] : '' );
	$desc      = shepmsg_excerpt( isset( $sermon['summary'] ) ? $sermon['summary'] : '', 160 );
	$media     = isset( $cfg['media_base'] ) ? (string) $cfg['media_base'] : '';
	$audio     = shepmsg_media_url( $media, isset( $sermon['audioKey'] ) ? $sermon['audioKey'] : '' );

	echo '<link rel="canonical" href="' . esc_url( $permalink ) . '" />' . "\n";
	if ( '' !== $desc ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
	}
	echo '<meta property="og:type" content="article" />' . "\n";
	echo '<meta property="og:title" content="' . esc_attr( $sermon['title'] ) . '" />' . "\n";
	echo '<meta property="og:url" content="' . esc_url( $permalink ) . '" />' . "\n";
	if ( '' !== $church ) {
		echo '<meta property="og:site_name" content="' . esc_attr( $church ) . '" />' . "\n";
	}

	$ld = shepmsg_schema_org( $sermon, $church, $permalink, $audio );
	// A title or summary is the church's own text, and `<!--<script` in it would
	// keep the closing tag from closing the element. JSON_HEX_TAG writes every
	// `<` and `>` as \u003C and \u003E, so no tag can open or close in here. It
	// is the same hardening the hosted library's JSON-LD has (#1351). WordPress
	// prints the tag.
	wp_print_inline_script_tag( wp_json_encode( $ld, JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
}
add_action( 'wp_head', 'shepmsg_head_meta' );
