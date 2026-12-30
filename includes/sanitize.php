<?php
/**
 * What the plugin keeps from the delivery API's answers.
 *
 * An answer from another server is input like any other, so it is validated and
 * sanitized here before it is stored in the cache (shepmsg_api_get()), and
 * escaped again where a page prints it. Each function builds a new array from
 * the fields the plugin uses, every one through the sanitizer that fits what it
 * should hold. Anything else in the answer is left out, and so never stored
 * (#3236).
 *
 * An answer that is not the shape it should be is null, which the caller treats
 * as the delivery API misbehaving, never as a sermon that does not exist.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One decoded answer, sanitized for the kind of answer it is.
 *
 * @param string $kind 'church', 'live', 'sermons', 'more', 'search',
 *                     'series', 'speakers', 'sermon' or 'transcript'.
 * @param mixed  $body Decoded JSON body.
 * @return array|null
 */
function shepmsg_sanitize_response( $kind, $body ) {
	if ( ! is_array( $body ) ) {
		return null;
	}
	switch ( $kind ) {
		case 'church':
			return shepmsg_sanitize_church( $body );
		case 'live':
			return shepmsg_sanitize_live( $body );
		case 'sermons':
		case 'more':
			return shepmsg_sanitize_sermons( $body );
		case 'search':
			return shepmsg_sanitize_search( $body );
		case 'series':
			return shepmsg_sanitize_names( $body, 'slug', 'title' );
		case 'speakers':
			return shepmsg_sanitize_names( $body, 'id', 'display_name' );
		case 'sermon':
			return shepmsg_sanitize_sermon( $body );
		case 'transcript':
			return shepmsg_sanitize_transcript( $body );
	}
	return null;
}

/**
 * One line of plain text from an answer, or ''. An array or an object where
 * text should be is nothing, rather than the word "Array". WordPress's own
 * function leaves null bytes and other control characters in, so they go first.
 *
 * @param array  $from  Decoded object.
 * @param string $field Field name.
 * @return string
 */
function shepmsg_sanitize_text( $from, $field ) {
	return isset( $from[ $field ] ) && is_string( $from[ $field ] ) ? sanitize_text_field( wp_kses_no_null( $from[ $field ] ) ) : '';
}

/**
 * A whole number of at least 1 from an answer, or 0.
 *
 * @param array  $from  Decoded object.
 * @param string $field Field name.
 * @return int
 */
function shepmsg_sanitize_count( $from, $field ) {
	return isset( $from[ $field ] ) && is_numeric( $from[ $field ] ) && $from[ $field ] > 0 ? absint( $from[ $field ] ) : 0;
}

/**
 * `GET /v1/embed`: the church's name, and where its recordings are served.
 *
 * @param array $body Decoded body.
 * @return array|null
 */
function shepmsg_sanitize_church( $body ) {
	if ( ! isset( $body['church'] ) || ! is_array( $body['church'] ) ) {
		return null;
	}
	return array(
		'church'      => array( 'name' => shepmsg_sanitize_text( $body['church'], 'name' ) ),
		'crisis_line' => shepmsg_sanitize_text( $body, 'crisis_line' ),
		// An https address with a host and at most a port and a plain path, the
		// same rule as the delivery URL's.
		'media_base'  => esc_url_raw( shepmsg_normalize_api_base( isset( $body['media_base'] ) ? $body['media_base'] : '' ), array( 'https' ) ),
	);
}

/**
 * `GET /v1/live`: whether the church is live. Its links are not kept, because
 * the player asks for its own in the visitor's browser.
 *
 * @param array $body Decoded body.
 * @return array|null
 */
function shepmsg_sanitize_live( $body ) {
	$state = sanitize_key( shepmsg_sanitize_text( $body, 'state' ) );
	return in_array( $state, array( 'live', 'ended', 'none' ), true ) ? array( 'state' => $state ) : null;
}

/**
 * `GET /v1/sermons`: one page of sermons, and the cursor for the next.
 *
 * @param array $body Decoded body.
 * @return array|null
 */
function shepmsg_sanitize_sermons( $body ) {
	if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
		return null;
	}
	$sermons = array();
	foreach ( $body['data'] as $item ) {
		$sermon = is_array( $item ) ? shepmsg_sanitize_sermon( $item ) : null;
		if ( null !== $sermon ) {
			$sermons[] = $sermon;
		}
	}
	if ( array() === $sermons && array() !== $body['data'] ) {
		// A list with something in it and no sermon is not an empty archive.
		return null;
	}
	$cursor = shepmsg_sanitize_text( $body, 'next_cursor' );
	return array(
		'data'        => $sermons,
		'next_cursor' => shepmsg_is_cursor( $cursor ) ? $cursor : '',
	);
}

/**
 * `GET /v1/series` and `GET /v1/speakers`: what each is called, by the value
 * that filters the sermons to it, in order of name. The service lists one with
 * no published sermon too, because a church sets those up ahead. It is left
 * out, so that nobody is named here before the church has published them (#3240).
 *
 * @param array  $body  Decoded body.
 * @param string $value Field that holds the value.
 * @param string $name  Field that holds the name.
 * @return array|null
 */
function shepmsg_sanitize_names( $body, $value, $name ) {
	if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
		return null;
	}
	$names = array();
	foreach ( $body['data'] as $item ) {
		$key  = is_array( $item ) ? shepmsg_sanitize_text( $item, $value ) : '';
		$text = is_array( $item ) ? shepmsg_sanitize_text( $item, $name ) : '';
		if ( shepmsg_is_sermon_slug( $key ) && '' !== $text && shepmsg_sanitize_count( $item, 'published_count' ) > 0 ) {
			$names[ $key ] = $text;
		}
	}
	asort( $names, SORT_NATURAL | SORT_FLAG_CASE );
	return array( 'names' => $names );
}

/**
 * `GET /v1/search`: the sermons found, each in the shape a list has them, with
 * the words that were said. `said` is HTML with no tag but <mark>, around what
 * matched.
 *
 * @param array $body Decoded body.
 * @return array|null
 */
function shepmsg_sanitize_search( $body ) {
	// Read first, because the line to call is shown whatever became of the rest.
	$crisis = ! empty( $body['crisis'] );
	$items  = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : null;
	if ( null === $items && ! $crisis ) {
		return null;
	}
	$found = array();
	foreach ( (array) $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$passage = shepmsg_sanitize_text( $item, 'passage' );
		$sermon  = shepmsg_sanitize_sermon(
			array(
				'slug'        => isset( $item['slug'] ) ? $item['slug'] : null,
				'title'       => isset( $item['title'] ) ? $item['title'] : null,
				'date'        => isset( $item['date'] ) ? $item['date'] : null,
				'speaker'     => isset( $item['speaker_name'] ) ? $item['speaker_name'] : null,
				'series'      => array( 'ref' => isset( $item['series'] ) ? $item['series'] : null ),
				'durationSec' => 60 * (float) ( isset( $item['minutes'] ) && is_numeric( $item['minutes'] ) ? $item['minutes'] : 0 ),
				'passages'    => array(
					array(
						'osis'    => $passage,
						'primary' => ! empty( $item['passage_primary'] ),
					),
				),
			)
		);
		if ( null === $sermon ) {
			continue;
		}
		$said = '';
		if ( ! $crisis ) {
			$said = isset( $item['moment'] ) && is_array( $item['moment'] ) && isset( $item['moment']['html'] ) ? $item['moment']['html'] : '';
			$said = '' === $said && isset( $item['snippet_html'] ) ? $item['snippet_html'] : $said;
		}
		$sermon['said'] = is_string( $said ) ? force_balance_tags( wp_kses( $said, array( 'mark' => array() ) ) ) : '';
		$found[]        = $sermon;
	}
	if ( array() === $found && array() !== $items && ! $crisis ) {
		return null;
	}
	$cursor = shepmsg_sanitize_text( $body, 'next_cursor' );
	return array(
		'data'        => $found,
		'next_cursor' => shepmsg_is_cursor( $cursor ) ? $cursor : '',
		'total'       => shepmsg_sanitize_count( $body, 'total' ),
		'sentence'    => shepmsg_sanitize_text( $body, 'sentence' ),
		'spelling'    => shepmsg_sanitize_text( $body, 'spelling' ),
		// Set when what was typed is a passage of the Bible, which the service
		// looks up in every sermon, whatever else was chosen.
		'verse'       => isset( $body['passage'] ) && is_array( $body['passage'] ),
		// For somebody searching about harming themselves: the line to call in the
		// church's region. The service decides, by the rule its own library has.
		'crisis_line' => $crisis ? shepmsg_sanitize_text( $body, 'crisis_line' ) : '',
	);
}

/**
 * `GET /v1/sermons/{slug}`, or one sermon of a list. A record whose slug could
 * not be a sermon's, or with no title, is not a sermon.
 *
 * @param array $body Decoded record.
 * @return array|null
 */
function shepmsg_sanitize_sermon( $body ) {
	$slug  = shepmsg_sanitize_text( $body, 'slug' );
	$title = shepmsg_sanitize_text( $body, 'title' );
	if ( ! shepmsg_is_sermon_slug( $slug ) || '' === $title ) {
		return null;
	}
	$date  = shepmsg_sanitize_text( $body, 'date' );
	$audio = shepmsg_sanitize_text( $body, 'audioKey' );
	$part  = isset( $body['series'] ) && is_array( $body['series'] ) ? shepmsg_sanitize_text( $body['series'], 'ref' ) : '';

	$passages = array();
	if ( isset( $body['passages'] ) && is_array( $body['passages'] ) ) {
		foreach ( $body['passages'] as $passage ) {
			$osis = is_array( $passage ) ? shepmsg_sanitize_text( $passage, 'osis' ) : '';
			// Only a passage the sermon is preached from is shown, so only that
			// one is kept, and only when it names a book of the Bible.
			if ( ! empty( $passage['primary'] ) && '' !== shepmsg_passage_label( $osis ) ) {
				$passages[] = array(
					'osis'    => $osis,
					'primary' => true,
				);
			}
		}
	}

	$video = null;
	if ( isset( $body['video'] ) && is_array( $body['video'] ) ) {
		$video = array(
			'width'  => shepmsg_sanitize_count( $body['video'], 'width' ),
			'height' => shepmsg_sanitize_count( $body['video'], 'height' ),
		);
	}

	return array(
		'slug'        => $slug,
		'title'       => $title,
		'date'        => shepmsg_is_date( $date ) ? $date : '',
		'speaker'     => shepmsg_sanitize_text( $body, 'speaker' ),
		'series'      => shepmsg_is_sermon_slug( $part ) ? $part : '',
		'summary'     => isset( $body['summary'] ) && is_string( $body['summary'] ) ? sanitize_textarea_field( wp_kses_no_null( $body['summary'] ) ) : '',
		'audioKey'    => shepmsg_is_media_key( $audio ) ? $audio : '',
		'durationSec' => shepmsg_sanitize_count( $body, 'durationSec' ),
		'passages'    => $passages,
		'video'       => $video,
	);
}

/**
 * `GET /v1/sermons/{slug}/transcript`: the sentences, in order, each with the
 * number of its paragraph, or -1.
 *
 * @param array $body Decoded body.
 * @return array|null
 */
function shepmsg_sanitize_transcript( $body ) {
	if ( ! isset( $body['segments'] ) || ! is_array( $body['segments'] ) ) {
		return null;
	}
	$segments = array();
	foreach ( $body['segments'] as $segment ) {
		$text = is_array( $segment ) ? shepmsg_sanitize_text( $segment, 'text' ) : '';
		if ( '' !== $text ) {
			$segments[] = array(
				'text' => $text,
				// Counted from 0, so a missing one is not the first paragraph.
				'para' => isset( $segment['para'] ) && is_numeric( $segment['para'] ) ? absint( $segment['para'] ) : -1,
			);
		}
	}
	return array( 'segments' => $segments );
}
