<?php
/**
 * Delivery API client: WordPress HTTP plus the transient cache.
 *
 * Rendered on request, never synced. The plugin owns no copy of a sermon, so
 * there is no second source of truth to drift and nothing to reconcile when a
 * church corrects a title. The cache is a short read-through, not storage, and
 * holds only what includes/sanitize.php made of an answer, never the answer.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a delivery response is reused. Short: a church publishes and looks. */
define( 'SHEPMSG_CACHE_TTL', 5 * MINUTE_IN_SECONDS );
/**
 * How long the live stream's answer is reused. `/v1/live` is never cached by
 * the delivery API, because the state moves as a service starts and ends; the
 * plugin keeps it for half a minute so a busy page is not one request a view.
 */
define( 'SHEPMSG_CACHE_TTL_LIVE', 30 );
/** A failed upstream is cached far more briefly, so an outage self-heals. */
define( 'SHEPMSG_CACHE_TTL_ERROR', 30 );
/**
 * Searches a site's visitors can make in a minute, all of them together. Well
 * under what the smallest plan allows a key, because visitors who search at the
 * same moment can be counted as one.
 */
define( 'SHEPMSG_SEARCHES_A_MINUTE', 60 );
/**
 * Sermons and later pages of the archive that this site does not know, asked
 * for in a minute, all visitors together. Such an address may be made up. With
 * the searches, it leaves most of the smallest plan's minute to the real ones.
 */
define( 'SHEPMSG_UNKNOWN_A_MINUTE', 60 );
/** How many sermons and pages the site knows (shepmsg_known_after()), in one row. */
define( 'SHEPMSG_KNOWN_MOST', 2000 );

/**
 * Whether the plugin has an address to ask and a key to ask with. Until it
 * does, it takes no address on the site and shows nothing (#3237).
 *
 * @return bool
 */
function shepmsg_is_connected() {
	return '' !== shepmsg_normalize_api_base( get_option( 'shepmsg_api_base', '' ) )
		&& '' !== trim( (string) get_option( 'shepmsg_api_key', '' ) );
}

/**
 * No verdict from the delivery API, so this page may say sermons are
 * unavailable. That is over in a minute, but WP Fastest Cache keeps any page
 * that is not a 404, and would go on showing this one, as a good page, long
 * after. Its own function tells it not to. The other page caches tried leave a
 * 503 alone.
 *
 * @return false For shepmsg_api_get() to answer with.
 */
function shepmsg_no_verdict() {
	if ( function_exists( 'wpfc_exclude_current_page' ) ) {
		wpfc_exclude_current_page();
	}
	return false;
}

/**
 * GET a delivery path, decode it, and sanitize it before it is cached.
 *
 * Every request carries `x-sm-client: wordpress/<version>` (see
 * shepmsg_client_headers()), which names this plugin to the delivery API. The
 * plugin comes with every plan (#2185), so no plan is refused.
 *
 * @param string $kind  What the path answers with, for
 *                      shepmsg_sanitize_response().
 * @param string $path  Path beginning with a slash, e.g. '/v1/sermons'.
 * @param array  $query Query parameters.
 * @param int    $ttl   Seconds a good answer is reused. Defaults to
 *                      SHEPMSG_CACHE_TTL. 0 stores nothing, good or bad: a
 *                      search is whatever a visitor typed, and a row for each
 *                      would fill the site's database.
 * @return array|null|false Sanitized body on success. Null when the delivery
 *                           API gave a genuine 404 (this path really does not
 *                           exist). False when the upstream is unreachable or
 *                           misbehaving and the caller has no verdict, e.g. a
 *                           timeout, a 5xx, or a 200 body that is not what
 *                           was asked for.
 */
function shepmsg_api_get( $kind, $path, $query = array(), $ttl = SHEPMSG_CACHE_TTL ) {
	$base = shepmsg_normalize_api_base( get_option( 'shepmsg_api_base', '' ) );
	$key  = trim( (string) get_option( 'shepmsg_api_key', '' ) );
	if ( '' === $base || '' === $key ) {
		return null;
	}

	$url = $base . $path;
	if ( ! empty( $query ) ) {
		$url .= '?' . http_build_query( $query );
	}

	// The key is part of the identity of a response, so it is part of the cache
	// key: rotating it must not serve the old tenant's rows. So is the plugin's
	// version: an update must not read what an older version stored, which until
	// 0.6.3 was the answer as it came (#3236).
	$cache_key = 'shepmsg_' . md5( SHEPMSG_PLUGIN_VERSION . '|' . $url . '|' . $key );
	$cached    = $ttl > 0 ? get_transient( $cache_key ) : false;
	// What this page has waited for already. WordPress loses a row that two
	// visitors write at the same moment, and each would then wait again.
	static $waited = array();
	if ( isset( $waited[ $cache_key ] ) ) {
		return shepmsg_no_verdict();
	}
	if ( false !== $cached ) {
		if ( is_array( $cached ) ) {
			return $cached;
		}
		// A cached miss keeps the kind it was recorded as, so a request that
		// lands inside the short error TTL below still gets the right
		// verdict instead of reading back as "not found" either way (#737).
		return 'not_found' === $cached ? null : shepmsg_no_verdict();
	}

	// A page asks up to six things, one after another. Where a sermon has been
	// waited for and the service did not answer at all, nothing else is asked
	// for until this runs out. Only a sermon, or a list of them, says so for the
	// rest: a slow answer to something beside them must not hide a sermon. A
	// search has one of its own, so that nothing but a search holds one back.
	// Named for the address and the key, so that a corrected one is tried at once.
	$no_answer = ( 'search' === $kind ? 'shepmsg_no_search_' : 'shepmsg_no_answer_' ) . md5( $base . '|' . $key );
	if ( isset( $waited[ $no_answer ] ) || false !== get_transient( $no_answer ) ) {
		return shepmsg_no_verdict();
	}
	// Whatever is beside the sermons is waited for once by a page, not once each.
	$beside = ! in_array( $kind, array( 'sermon', 'sermons', 'search' ), true );
	if ( $beside && isset( $waited['beside'] ) ) {
		return shepmsg_no_verdict();
	}

	// Anyone can make up a sermon's address, and each one asked for spends the
	// key's minute, which the real ones need.
	$typed = shepmsg_typed_name( $kind, $path, $query );
	if ( '' !== $typed && ! shepmsg_may_ask_for( $typed ) ) {
		return shepmsg_no_verdict();
	}

	// The address is a setting, so the request goes through the function for an
	// address someone typed: WordPress refuses one on the site's own network.
	$res      = wp_safe_remote_get(
		$url,
		array(
			'timeout' => 5,
			'headers' => shepmsg_client_headers( $key, SHEPMSG_PLUGIN_VERSION ),
		)
	);
	$is_error = is_wp_error( $res );
	$status   = $is_error ? 0 : (int) wp_remote_retrieve_response_code( $res );

	if ( $is_error || 200 !== $status ) {
		$failure = shepmsg_api_failure_kind( $is_error, $status );
		if ( $is_error ) {
			$waited[ $beside ? 'beside' : $cache_key ] = true;
		}
		if ( $is_error && ! $beside ) {
			$waited[ $no_answer ] = true;
			set_transient( $no_answer, 1, SHEPMSG_CACHE_TTL_ERROR );
		} elseif ( $ttl > 0 && '' === $typed ) {
			// Kept briefly, so a page that cannot be had is not asked for on
			// every view. Not for a sermon or a later page of the archive,
			// whatever went wrong: anyone can make up any number of those, and
			// each would leave a row in the site's database (#3565).
			set_transient( $cache_key, $failure, SHEPMSG_CACHE_TTL_ERROR );
		}
		if ( 'not_found' !== $failure ) {
			return shepmsg_no_verdict();
		}
		shepmsg_remember( $kind, $path, $query, null );
		return null;
	}

	// Only the fields the plugin uses are kept, each one validated and sanitized
	// before anything is stored.
	$clean = shepmsg_sanitize_response( $kind, json_decode( wp_remote_retrieve_body( $res ), true ) );
	if ( null === $clean ) {
		// A 200 that is not what was asked for is never a 404, so it is
		// unavailable too.
		if ( $ttl > 0 && '' === $typed ) {
			set_transient( $cache_key, 'unavailable', SHEPMSG_CACHE_TTL_ERROR );
		}
		return shepmsg_no_verdict();
	}

	if ( $ttl > 0 ) {
		set_transient( $cache_key, $clean, $ttl );
	}
	shepmsg_remember( $kind, $path, $query, $clean );
	return $clean;
}

/**
 * Whether a sermon or a later page may be asked for: always where this site has
 * shown it or linked to it, and only so many of the others in a minute. Past
 * that, it is the unknown address that says to try again, and never a sermon in
 * the archive (#3565).
 *
 * @param string $typed From shepmsg_typed_name().
 * @return bool
 */
function shepmsg_may_ask_for( $typed ) {
	$known = shepmsg_known();
	if ( isset( $known[ $typed ] ) ) {
		return true;
	}
	// Counted before the answer is waited for, as a search is, or whoever asks
	// for many at once would have them counted as one.
	$minute = (int) floor( time() / MINUTE_IN_SECONDS );
	$seen   = get_transient( 'shepmsg_unknown' );
	$count  = is_array( $seen ) && isset( $seen[ $minute ] ) ? (int) $seen[ $minute ] : 0;
	if ( $count >= SHEPMSG_UNKNOWN_A_MINUTE ) {
		return false;
	}
	set_transient( 'shepmsg_unknown', array( $minute => $count + 1 ), MINUTE_IN_SECONDS );
	return true;
}

/**
 * The sermons and later pages this site knows, by typed name.
 *
 * @return array
 */
function shepmsg_known() {
	$known = get_transient( 'shepmsg_known' );
	return is_array( $known ) ? $known : array();
}

/**
 * Learn from an answer which addresses are real, or that one no longer is. It is
 * a month's memory, and one that is lost comes back with the next list.
 *
 * @param string     $kind   As shepmsg_known_after() takes it, and the rest.
 * @param string     $path   Path beginning with a slash.
 * @param array      $query  Query parameters.
 * @param array|null $answer Sanitized answer, or null.
 */
function shepmsg_remember( $kind, $path, $query, $answer ) {
	$known = shepmsg_known();
	$after = shepmsg_known_after( $known, $kind, $path, $query, $answer, SHEPMSG_KNOWN_MOST );
	if ( $after !== $known ) {
		set_transient( 'shepmsg_known', $after, MONTH_IN_SECONDS );
	}
}

/**
 * The church's own identity, for the page's publisher and its media host.
 *
 * @return array
 */
function shepmsg_embed_config() {
	$cfg = shepmsg_api_get( 'church', '/v1/embed' );
	if ( ! is_array( $cfg ) ) {
		return array();
	}
	// Kept past the cache, for the day nothing answers (shepmsg_crisis_line()).
	$line = sanitize_text_field( $cfg['crisis_line'] );
	if ( get_option( 'shepmsg_crisis_line', '' ) !== $line ) {
		update_option( 'shepmsg_crisis_line', $line );
	}
	return $cfg;
}

/**
 * One page of sermons.
 *
 * @param array  $args cursor, limit, series, speaker.
 * @param string $kind 'sermons', or 'more' for a list beside a sermon, which
 *                     never holds up the sermons themselves.
 * @return array|null|false {data, next_cursor}. Null for a page the delivery
 *                           API says there is not, false when it could not be
 *                           reached. See shepmsg_api_get().
 */
function shepmsg_list_sermons( $args = array(), $kind = 'sermons' ) {
	return shepmsg_api_get( $kind, '/v1/sermons', shepmsg_list_query( $args, array( 'limit', 'cursor', 'series', 'speaker' ) ) );
}

/**
 * One page of the library's own search. It is never kept (see shepmsg_api_get()).
 *
 * @param array $args q, cursor, limit, series, speaker.
 * @return array|null|false {data, next_cursor, total, sentence, spelling,
 *                           crisis_line}, or as shepmsg_list_sermons().
 */
function shepmsg_search( $args ) {
	// Every search is a request, and the key has so many a minute for the whole
	// site. Past this, it is the search that says to try again and never the
	// sermon pages.
	$minute = (int) floor( time() / MINUTE_IN_SECONDS );
	$seen   = get_transient( 'shepmsg_searches' );
	$count  = is_array( $seen ) && isset( $seen[ $minute ] ) ? (int) $seen[ $minute ] : 0;
	if ( $count >= SHEPMSG_SEARCHES_A_MINUTE ) {
		return shepmsg_no_verdict();
	}
	set_transient( 'shepmsg_searches', array( $minute => $count + 1 ), MINUTE_IN_SECONDS );
	return shepmsg_api_get( 'search', '/v1/search', shepmsg_list_query( $args, array( 'q', 'limit', 'cursor', 'series', 'speaker' ) ), 0 );
}

/**
 * The query of a list, without what was not asked for.
 *
 * @param array $args  What was asked for.
 * @param array $names What this list takes.
 * @return array
 */
function shepmsg_list_query( $args, $names ) {
	$query = array_intersect_key( $args, array_flip( $names ) );
	return array_filter(
		$query,
		function ( $v ) {
			return null !== $v && '' !== $v;
		}
	);
}

/**
 * What the archive can be narrowed to: the series, or the people who preach, of
 * the sermons that are published, by name.
 *
 * @param string $kind 'series' or 'speaker'.
 * @return array|null Value to name. Null when the list could not be read.
 */
function shepmsg_choices( $kind ) {
	$list = 'series' === $kind ? shepmsg_api_get( 'series', '/v1/series' ) : shepmsg_api_get( 'speakers', '/v1/speakers' );
	return is_array( $list ) ? $list['names'] : null;
}

/**
 * The church's crisis line, or ''. A search for self-harm is answered with it.
 * This is for a search that is not answered, when nobody can say what it was
 * for (#3240).
 *
 * @return string
 */
function shepmsg_crisis_line() {
	$church = shepmsg_embed_config();
	return isset( $church['crisis_line'] ) ? $church['crisis_line'] : (string) get_option( 'shepmsg_crisis_line', '' );
}

/**
 * One sermon record.
 *
 * @param mixed $slug Sermon slug, as it came from the URL.
 * @return array|null|false Sermon on success, null when genuinely not found
 *                           or when the value could not be a slug, false when
 *                           the delivery API could not be reached. See
 *                           shepmsg_api_get().
 */
function shepmsg_get_sermon( $slug ) {
	// A value no sermon could have is not found, answered without asking, so a
	// made-up address does not spend the church's delivery key or write a cache
	// row (#1352). Checked before any cast, which turns an array into "Array".
	if ( ! shepmsg_is_sermon_slug( $slug ) ) {
		return null;
	}
	return shepmsg_api_get( 'sermon', '/v1/sermons/' . rawurlencode( $slug ) );
}

/**
 * A sermon's transcript segments.
 *
 * @param string $slug Sermon slug.
 * @return array
 */
function shepmsg_get_transcript( $slug ) {
	$body = shepmsg_api_get( 'transcript', '/v1/sermons/' . rawurlencode( (string) $slug ) . '/transcript' );
	return is_array( $body ) ? $body['segments'] : array();
}

/**
 * Whether the church is live now.
 *
 * @return bool
 */
function shepmsg_is_live_now() {
	return shepmsg_is_live( shepmsg_api_get( 'live', '/v1/live', array(), SHEPMSG_CACHE_TTL_LIVE ) );
}
