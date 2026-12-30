<?php
/**
 * Pure helpers for the Shepherd's Message plugin.
 *
 * Deliberately free of WordPress, the network and globals, so every rule that
 * is easy to get wrong (media URLs, structured data) can be
 * asserted by tests/run.php on a bare PHP binary. The WordPress glue in the
 * sibling files does I/O and calls in here for decisions.
 *
 * PHP 7.4 compatible: WordPress still supports it, so no union types, no
 * match, no nullsafe operator, no constructor promotion.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only https is accepted: a pk_ delivery key travels on every request, and a
 * mistyped http base would put it on the wire in clear text. An empty return
 * means "not configured", which every caller treats as nothing to show.
 *
 * The whole address has to be one: a host name, then at most a port and a plain
 * path. Until 0.6.1 only the `https://` was checked, so a stray quote, a space,
 * a user name or a pasted query string was kept (#2661). A part of the path that
 * is dots alone is not one. `\z` ends the pattern, not `$`, which PCRE also lets
 * match before a trailing newline.
 *
 * @param mixed $url Raw value from the settings screen, or the saved one.
 * @return string Normalized base with no trailing slash, or ''.
 */
function shepmsg_normalize_api_base( $url ) {
	if ( ! is_string( $url ) ) {
		return '';
	}
	$url   = rtrim( trim( $url ), '/' );
	$label = '[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?';
	if ( 1 !== preg_match( '~^https://' . $label . '(?:\.' . $label . ')*(?::[0-9]{1,5})?(?:/(?!\.+(?:/|\z))[A-Za-z0-9._-]+)*\z~', $url ) ) {
		return '';
	}
	return $url;
}

/**
 * Whether a delivery URL is at Shepherd's Message's own domain. The player
 * script is loaded only from there (#2669): the setting takes any https
 * address, and a script must not come from wherever one was typed. Every
 * church's delivery URL is `cdn.` on the service's domain.
 *
 * @param mixed $base A delivery URL.
 * @return bool
 */
function shepmsg_is_service_base( $base ) {
	$base = shepmsg_normalize_api_base( $base );
	if ( 1 !== preg_match( '~^https://([^/:]+)~', $base, $found ) ) {
		return false;
	}
	$host   = strtolower( $found[1] );
	$suffix = '.shepherdsmessage.com';
	return 'shepherdsmessage.com' === $host || substr( $host, -strlen( $suffix ) ) === $suffix;
}

/**
 * Audio keys are stored tenant-scoped as `t/{tenant}/path`; the church's media
 * host serves everything after that prefix. Mirrors the embed widget, which is
 * the proven consumer of the same field.
 *
 * @param string $media_base Media host from /v1/embed, or ''.
 * @param string $audio_key  The record's audioKey.
 * @return string Absolute URL, or '' when either part is missing.
 */
function shepmsg_media_url( $media_base, $audio_key ) {
	$media_base = (string) $media_base;
	$audio_key  = (string) $audio_key;
	if ( '' === $media_base || '' === $audio_key ) {
		return '';
	}
	$path = $audio_key;
	if ( 0 === strpos( $path, 't/' ) ) {
		$parts = explode( '/', $path );
		$path  = implode( '/', array_slice( $parts, 2 ) );
	}
	return rtrim( $media_base, '/' ) . '/' . ltrim( $path, '/' );
}

/**
 * The path a sermon lives at under the configured base.
 *
 * @param string $base Configured archive base, e.g. 'sermons'.
 * @param string $slug Sermon slug, or '' for the archive itself.
 * @return string Path with leading and trailing slash.
 */
function shepmsg_sermon_path( $base, $slug = '' ) {
	$base = trim( (string) $base, '/' );
	if ( '' === $base ) {
		$base = 'sermons';
	}
	$slug = (string) $slug;
	if ( '' === $slug ) {
		return '/' . $base . '/';
	}
	return '/' . $base . '/' . rawurlencode( $slug ) . '/';
}

/**
 * Whether a value could be a sermon slug at all. The platform only ever makes
 * ASCII letters, digits and hyphens: a new sermon gets 8 base58 characters
 * (packages/engine/src/ids.ts), and one migrated from the old archive keeps its
 * `<date>-<title-slug>` name (packages/engine/src/slugify.ts). Anything else is
 * answered as not found without a request, so a made-up address does not spend
 * the church's delivery key or write a cache row (#1352). The rule is wider than
 * both sources on purpose (it also allows underscores, up to 128 characters),
 * because refusing a real slug would 404 a real sermon. `\z` ends it, not `$`,
 * which PCRE also lets match before a trailing newline.
 *
 * @param mixed $slug Raw value from the URL.
 * @return bool
 */
function shepmsg_is_sermon_slug( $slug ) {
	return is_string( $slug ) && 1 === preg_match( '/^[A-Za-z0-9_-]{1,128}\z/', $slug );
}

/**
 * Whether a value could be a cursor the delivery API handed out: URL-safe
 * base64, a dot, and a signature (apps/platform/src/delivery/cursor.ts). The
 * rule is wider than that on purpose, as the slug's is. Anything else is the
 * first page, asked for without the made-up value (#2670). A search's cursor
 * carries the search, which is what the length is for.
 *
 * @param mixed $cursor Raw value from the URL.
 * @return bool
 */
function shepmsg_is_cursor( $cursor ) {
	return is_string( $cursor ) && 1 === preg_match( '/^[A-Za-z0-9._-]{1,4096}\z/', $cursor );
}

/**
 * What a visitor typed to ask for this: a sermon's slug, or a later page of the
 * archive with what the list was narrowed to. Anyone can make up any number of
 * either, so nothing that goes wrong with one is stored under its name (#3565).
 * A search is typed too, and stores nothing at all.
 *
 * @param string $kind  What is asked for, as shepmsg_api_get() takes it.
 * @param string $path  Path beginning with a slash.
 * @param array  $query Query parameters.
 * @return string '' for what only the plugin's own pages ask for.
 */
function shepmsg_typed_name( $kind, $path, $query ) {
	if ( 'sermon' === $kind ) {
		return basename( $path );
	}
	$query += array(
		'series'  => '',
		'speaker' => '',
		'cursor'  => '',
	);
	if ( 'sermons' !== $kind || '' === $query['cursor'] ) {
		return '';
	}
	return $query['series'] . '|' . $query['speaker'] . '|' . $query['cursor'];
}

/**
 * The typed names this site knows are real, after one more answer: the sermon
 * that opened, or a list's sermons and its next page. Nothing a visitor makes up
 * is ever among them, because only an answer adds one (#3565).
 *
 * @param array      $known  Name to 1, the oldest first.
 * @param string     $kind   As shepmsg_typed_name() takes it, and the next two.
 * @param string     $path   Path beginning with a slash.
 * @param array      $query  Query parameters.
 * @param array|null $answer Sanitized answer. Null when there is no such sermon
 *                           or page, so its name is not one to keep.
 * @param int        $most   How many names are kept.
 * @return array
 */
function shepmsg_known_after( $known, $kind, $path, $query, $answer, $most ) {
	$typed = shepmsg_typed_name( $kind, $path, $query );
	if ( null === $answer ) {
		unset( $known[ $typed ] );
		return $known;
	}
	$names = array( $typed );
	if ( isset( $answer['data'] ) ) {
		$names   = array_merge( $names, array_column( $answer['data'], 'slug' ) );
		$names[] = shepmsg_typed_name( $kind, $path, array( 'cursor' => $answer['next_cursor'] ) + $query );
	}
	$known += array_fill_keys( array_filter( $names, 'strlen' ), 1 );
	return array_slice( $known, -$most, null, true );
}

/**
 * Whether a value could be a delivery key. Only a `pk_` key is one: it can read
 * what a church has published and nothing else. Any other kind, such as the
 * service's `sk_` keys, which can change sermons, has no business in a website's
 * settings (#3237).
 *
 * @param mixed $key Raw value from the settings screen.
 * @return bool
 */
function shepmsg_is_delivery_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '/^pk_[A-Za-z0-9_-]{1,200}\z/', $key );
}

/**
 * Whether a value could be a recording's key: a path of plain names, such as
 * `t/{tenant}/audio/k7Qm2xPa.mp3`, which is all the platform ever writes. A
 * name of dots alone is not one, so a key cannot climb out of its folder.
 *
 * @param mixed $key The record's `audioKey`.
 * @return bool
 */
function shepmsg_is_media_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '~^(?!\.+(?:/|\z))[A-Za-z0-9._-]+(?:/(?!\.+(?:/|\z))[A-Za-z0-9._-]+)*\z~', $key );
}

/**
 * Whether a value is a day as the delivery API writes one: YYYY-MM-DD, and a
 * day the calendar has.
 *
 * @param mixed $date The record's `date`.
 * @return bool
 */
function shepmsg_is_date( $date ) {
	return is_string( $date )
		&& 1 === preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $part )
		&& checkdate( (int) $part[2], (int) $part[3], (int) $part[1] );
}

/**
 * The books of the Bible by the code a sermon's record names them with (OSIS),
 * each with its name and how many chapters it has. The platform's own table,
 * held to it by scripts/wordpress-plugin.spec.ts.
 *
 * @return array Code to array( name, chapters ).
 */
function shepmsg_books() {
	return array(
		'Gen'    => array( 'Genesis', 50 ),
		'Exod'   => array( 'Exodus', 40 ),
		'Lev'    => array( 'Leviticus', 27 ),
		'Num'    => array( 'Numbers', 36 ),
		'Deut'   => array( 'Deuteronomy', 34 ),
		'Josh'   => array( 'Joshua', 24 ),
		'Judg'   => array( 'Judges', 21 ),
		'Ruth'   => array( 'Ruth', 4 ),
		'1Sam'   => array( '1 Samuel', 31 ),
		'2Sam'   => array( '2 Samuel', 24 ),
		'1Kgs'   => array( '1 Kings', 22 ),
		'2Kgs'   => array( '2 Kings', 25 ),
		'1Chr'   => array( '1 Chronicles', 29 ),
		'2Chr'   => array( '2 Chronicles', 36 ),
		'Ezra'   => array( 'Ezra', 10 ),
		'Neh'    => array( 'Nehemiah', 13 ),
		'Esth'   => array( 'Esther', 10 ),
		'Job'    => array( 'Job', 42 ),
		'Ps'     => array( 'Psalms', 150 ),
		'Prov'   => array( 'Proverbs', 31 ),
		'Eccl'   => array( 'Ecclesiastes', 12 ),
		'Song'   => array( 'Song of Solomon', 8 ),
		'Isa'    => array( 'Isaiah', 66 ),
		'Jer'    => array( 'Jeremiah', 52 ),
		'Lam'    => array( 'Lamentations', 5 ),
		'Ezek'   => array( 'Ezekiel', 48 ),
		'Dan'    => array( 'Daniel', 12 ),
		'Hos'    => array( 'Hosea', 14 ),
		'Joel'   => array( 'Joel', 3 ),
		'Amos'   => array( 'Amos', 9 ),
		'Obad'   => array( 'Obadiah', 1 ),
		'Jonah'  => array( 'Jonah', 4 ),
		'Mic'    => array( 'Micah', 7 ),
		'Nah'    => array( 'Nahum', 3 ),
		'Hab'    => array( 'Habakkuk', 3 ),
		'Zeph'   => array( 'Zephaniah', 3 ),
		'Hag'    => array( 'Haggai', 2 ),
		'Zech'   => array( 'Zechariah', 14 ),
		'Mal'    => array( 'Malachi', 4 ),
		'Matt'   => array( 'Matthew', 28 ),
		'Mark'   => array( 'Mark', 16 ),
		'Luke'   => array( 'Luke', 24 ),
		'John'   => array( 'John', 21 ),
		'Acts'   => array( 'Acts', 28 ),
		'Rom'    => array( 'Romans', 16 ),
		'1Cor'   => array( '1 Corinthians', 16 ),
		'2Cor'   => array( '2 Corinthians', 13 ),
		'Gal'    => array( 'Galatians', 6 ),
		'Eph'    => array( 'Ephesians', 6 ),
		'Phil'   => array( 'Philippians', 4 ),
		'Col'    => array( 'Colossians', 4 ),
		'1Thess' => array( '1 Thessalonians', 5 ),
		'2Thess' => array( '2 Thessalonians', 3 ),
		'1Tim'   => array( '1 Timothy', 6 ),
		'2Tim'   => array( '2 Timothy', 4 ),
		'Titus'  => array( 'Titus', 3 ),
		'Phlm'   => array( 'Philemon', 1 ),
		'Heb'    => array( 'Hebrews', 13 ),
		'Jas'    => array( 'James', 5 ),
		'1Pet'   => array( '1 Peter', 5 ),
		'2Pet'   => array( '2 Peter', 3 ),
		'1John'  => array( '1 John', 5 ),
		'2John'  => array( '2 John', 1 ),
		'3John'  => array( '3 John', 1 ),
		'Jude'   => array( 'Jude', 1 ),
		'Rev'    => array( 'Revelation', 22 ),
	);
}

/**
 * One passage as a reader knows it: "Rom.8.28-Rom.8.39" is "Romans 8:28–39",
 * "Ps.23" is "Psalm 23", and every chapter of a book is the book's name. The
 * same rules as the hosted library's (passageLabel() in packages/refdata).
 * Until 0.6.2 the plugin read a field the record does not have, so a sermon
 * never showed its passage (#2817).
 *
 * @param mixed $osis The passage's `osis`.
 * @return string The label, or '' for something that is not a passage.
 */
function shepmsg_passage_label( $osis ) {
	if ( ! is_string( $osis ) || 1 !== preg_match( '/^([1-3]?[A-Za-z]+)(?:\.([0-9]+)(?:\.([0-9]+))?)?(?:-([1-3]?[A-Za-z]+)(?:\.([0-9]+)(?:\.([0-9]+))?)?)?\z/', $osis, $m ) ) {
		return '';
	}
	$part  = function ( $i ) use ( $m ) {
		return ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) ? (int) $m[ $i ] : 0;
	};
	$books = shepmsg_books();
	if ( ! isset( $books[ $m[1] ] ) ) {
		return '';
	}
	list( $name, $chapters ) = $books[ $m[1] ];

	$ranged = isset( $m[4] ) && '' !== $m[4];
	$from   = $part( 2 );
	$verse  = $part( 3 );
	$to     = $ranged ? $part( 5 ) : $from;
	$last   = $ranged ? $part( 6 ) : $verse;

	if ( $ranged && $m[4] !== $m[1] ) {
		if ( ! isset( $books[ $m[4] ] ) ) {
			return '';
		}
		return shepmsg_place( $name, $from, $verse ) . '–' . shepmsg_place( $books[ $m[4] ][0], $to, $last );
	}
	if ( 0 === $from ) {
		return $name;
	}
	if ( 0 === $to ) {
		$to = $chapters;
	}
	if ( 0 === $verse && 1 === $from && $chapters === $to ) {
		return $name;
	}
	if ( 'Ps' === $m[1] && $from === $to ) {
		$name = 'Psalm';
	}
	$label = shepmsg_place( $name, $from, $verse );
	if ( 0 === $verse ) {
		return $from === $to ? $label : $label . '–' . $to;
	}
	if ( 0 === $last ) {
		$last = $verse;
	}
	if ( $from === $to ) {
		return $last === $verse ? $label : $label . '–' . $last;
	}
	return $label . '–' . $to . ':' . $last;
}

/**
 * A book, chapter and verse, leaving out what is not known (0).
 *
 * @param string $name    The book's name.
 * @param int    $chapter Chapter, or 0.
 * @param int    $verse   Verse, or 0.
 * @return string
 */
function shepmsg_place( $name, $chapter, $verse ) {
	if ( 0 === $chapter ) {
		return $name;
	}
	return $name . ' ' . $chapter . ( 0 === $verse ? '' : ':' . $verse );
}

/**
 * The passages a sermon is preached from. A sermon that marks none of its own
 * shows none: the rest are only passages it mentions, and the church may have
 * left its own blank on purpose (#2813).
 *
 * @param mixed $passages The record's `passages`.
 * @return array
 */
function shepmsg_passage_labels( $passages ) {
	if ( ! is_array( $passages ) ) {
		return array();
	}
	$out = array();
	foreach ( $passages as $p ) {
		if ( ! is_array( $p ) || empty( $p['primary'] ) || empty( $p['osis'] ) ) {
			continue;
		}
		$label = shepmsg_passage_label( $p['osis'] );
		if ( '' !== $label ) {
			$out[] = $label;
		}
	}
	return $out;
}

/**
 * A plain length, or '' when the duration is unknown or nonsense. Until 0.6.2
 * the plugin read minutes from a field the record does not have, so no length
 * showed (#2824).
 *
 * @param mixed $seconds The record's `durationSec`.
 * @return string
 */
function shepmsg_duration_label( $seconds ) {
	if ( ! is_numeric( $seconds ) || $seconds <= 0 ) {
		return '';
	}
	$m = max( 1, (int) round( (float) $seconds / 60 ) );
	return $m . ( 1 === $m ? ' minute' : ' minutes' );
}

/**
 * What a list says of a sermon under its title, in two lines: when, who and how
 * long, then its passage, its series and whether there is a video.
 *
 * @param array  $sermon A sermon as shepmsg_sanitize_sermon() leaves it.
 * @param string $day    Its date as the site writes dates, or ''.
 * @param array  $series Series titles by slug.
 * @return array Lines of text, none of them empty.
 */
function shepmsg_item_lines( $sermon, $day, $series ) {
	$about = shepmsg_passage_labels( isset( $sermon['passages'] ) ? $sermon['passages'] : null );
	$about = array( implode( ', ', $about ) );
	if ( ! empty( $sermon['series'] ) && isset( $series[ $sermon['series'] ] ) ) {
		$about[] = 'Series: ' . $series[ $sermon['series'] ];
	}
	if ( null !== shepmsg_record_video( $sermon ) ) {
		$about[] = 'Video';
	}
	$lines = array(
		array( $day, isset( $sermon['speaker'] ) ? $sermon['speaker'] : '', shepmsg_duration_label( isset( $sermon['durationSec'] ) ? $sermon['durationSec'] : null ) ),
		$about,
	);
	return array_values(
		array_filter(
			array_map(
				function ( $line ) {
					return implode( ' · ', array_filter( $line, 'strlen' ) );
				},
				$lines
			),
			'strlen'
		)
	);
}

/**
 * A transcript's paragraphs, from its sentences. The delivery API says which
 * paragraph each sentence is in, and a run of sentences with the same number is
 * one. A sentence with no number stands alone (#3239).
 *
 * @param mixed $segments {text, para} for each sentence, in order.
 * @return array The paragraphs' text.
 */
function shepmsg_paragraphs( $segments ) {
	$out  = array();
	$last = -1;
	foreach ( is_array( $segments ) ? $segments : array() as $segment ) {
		if ( empty( $segment['text'] ) ) {
			continue;
		}
		$para = isset( $segment['para'] ) ? (int) $segment['para'] : -1;
		if ( $para >= 0 && $para === $last ) {
			$out[ count( $out ) - 1 ] .= ' ' . $segment['text'];
		} else {
			$out[] = $segment['text'];
		}
		$last = $para;
	}
	return $out;
}

/**
 * A meta description: one sentence-ish, never cut mid-word.
 *
 * @param mixed $text  Source text.
 * @param int   $limit Maximum characters.
 * @return string
 */
function shepmsg_excerpt( $text, $limit = 160 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
	if ( '' === $text || mb_strlen( $text ) <= $limit ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $limit );
	// WordPress polyfills mb_substr and mb_strlen for a host without mbstring,
	// but not mb_strrpos, which was a fatal error there (#1350). A space is one
	// byte in UTF-8 and never part of a multibyte sequence, so its byte offset is
	// always a character boundary and the plain string functions cut safely here.
	$space = strrpos( $cut, ' ' );
	if ( false !== $space && $space > 0 ) {
		$cut = substr( $cut, 0, $space );
	}
	return rtrim( $cut, ' ,.;:' ) . '…';
}

/**
 * The note under a summary: how it was made, and who stands behind it (#1238).
 *
 * The owner's wording of 2026-10-26, the same line the hosted library and the
 * embed widget draw (summaryNote() in apps/platform/src/ui/summary-note.ts;
 * change all of them together). A church with no name reads "the church".
 *
 * @param mixed $church_name The church's name, `church.name` from /v1/embed.
 * @return string
 */
function shepmsg_summary_note( $church_name ) {
	$church = trim( (string) $church_name );
	if ( '' === $church ) {
		$church = 'the church';
	}
	return 'Written with AI, and published by ' . $church . '.';
}

/**
 * What a failed delivery request means for the caller.
 *
 * A genuine 404 is the delivery API's own verdict that a slug is not
 * published (apps/platform/src/delivery/app.ts returns exactly that status
 * for a missing or unpublished sermon). Anything else, a network failure, a
 * timeout, a 5xx, a rate limit, is the upstream being unreachable or
 * misbehaving, which says nothing about whether the sermon exists. Collapsing
 * both to the same outcome left a church's real sermon pages 404ing during a
 * transient outage or a delivery API deploy (#737). A 400 is a verdict too: the
 * API will never have a page for what was asked, such as a made-up cursor.
 *
 * Until 0.4.0 a third kind, 'plan', read a 403 `upgrade_required` as the
 * church's plan not including the plugin (#1306). The plugin now comes with
 * every plan (#2185), so the delivery API never refuses it that way, and a 403
 * is unavailable like any other failure.
 *
 * @param bool $is_wp_error True when the HTTP request itself failed
 *                          (wp_remote_get() returned a WP_Error), so no
 *                          status code was ever received.
 * @param int  $status      HTTP status code. Ignored when $is_wp_error.
 * @return string 'not_found' for a genuine 404 or a 400, 'unavailable' otherwise.
 */
function shepmsg_api_failure_kind( $is_wp_error, $status ) {
	if ( $is_wp_error ) {
		return 'unavailable';
	}
	if ( in_array( (int) $status, array( 400, 404 ), true ) ) {
		return 'not_found';
	}
	return 'unavailable';
}

/**
 * The headers every delivery request carries.
 *
 * The `x-sm-client` header names this plugin and its version to the delivery
 * API, so its requests can be told from any other caller's. The plugin comes
 * with every plan (#2185), so nothing is refused on it.
 *
 * @param string $key     The pk_ delivery key.
 * @param string $version The plugin version, SHEPMSG_PLUGIN_VERSION.
 * @return array Header name to value, lowercase names as WordPress sends them.
 */
function shepmsg_client_headers( $key, $version ) {
	return array(
		'authorization' => 'Bearer ' . $key,
		'accept'        => 'application/json',
		'x-sm-client'   => 'wordpress/' . $version,
	);
}

/**
 * Structured data (schema.org) for one sermon: an AudioObject, the recording it
 * can stand behind, as the hosted library describes a sermon (SSM-112). Until
 * 0.3.0 a linked YouTube video made it a VideoObject. A hosted video (0.5.0) is not described
 * here: its links carry a token that lapses in 12 hours, and structured data is
 * kept by search engines far longer than that.
 *
 * @param array  $sermon      Record from /v1/sermons/{slug}.
 * @param string $church_name Publisher name from /v1/embed.
 * @param string $permalink   Absolute URL of this page.
 * @param string $audio_url   Absolute audio URL, or ''.
 * @return array
 */
function shepmsg_schema_org( $sermon, $church_name, $permalink, $audio_url ) {
	$ld = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'AudioObject',
		'name'       => isset( $sermon['title'] ) ? (string) $sermon['title'] : '',
		'uploadDate' => isset( $sermon['date'] ) ? (string) $sermon['date'] : '',
		'url'        => (string) $permalink,
	);
	if ( ! empty( $sermon['summary'] ) ) {
		$ld['description'] = shepmsg_excerpt( $sermon['summary'], 300 );
	}
	if ( '' !== (string) $audio_url ) {
		$ld['contentUrl'] = (string) $audio_url;
	}
	if ( '' !== (string) $church_name ) {
		$ld['publisher'] = array(
			'@type' => 'Organization',
			'name'  => (string) $church_name,
		);
	}
	return $ld;
}

/**
 * Whether a sermon record says it has a video to play (#2528), and the
 * picture's shape. The record carries the video's length and size, never a
 * link: the widget fetches the links in the visitor's browser (#2532).
 *
 * @param mixed $sermon A sermon record from `GET /v1/sermons/{slug}`.
 * @return array|null {aspect: `width / height`, or '' when its size is not known}, or null.
 */
function shepmsg_record_video( $sermon ) {
	if ( ! is_array( $sermon ) || ! isset( $sermon['video'] ) || ! is_array( $sermon['video'] ) ) {
		return null;
	}
	$video  = $sermon['video'];
	$width  = ( isset( $video['width'] ) && is_numeric( $video['width'] ) ) ? (int) $video['width'] : 0;
	$height = ( isset( $video['height'] ) && is_numeric( $video['height'] ) ) ? (int) $video['height'] : 0;
	return array( 'aspect' => ( $width > 0 && $height > 0 ) ? $width . ' / ' . $height : '' );
}

/**
 * Whether `GET /v1/live` says the church is live now. Its links are not read
 * here: the widget asks for its own in the visitor's browser (#2532).
 *
 * @param mixed $body Decoded body.
 * @return bool
 */
function shepmsg_is_live( $body ) {
	return is_array( $body ) && isset( $body['state'] ) && 'live' === $body['state'];
}

/**
 * The heading level, as a number, for a heading tag the shortcode was given:
 * 2, 3 or 4, and 2 for anything else.
 *
 * @param mixed $level 'h2', 'h3' or 'h4'.
 * @return int
 */
function shepmsg_heading_level( $level ) {
	$levels = array(
		'h2' => 2,
		'h3' => 3,
		'h4' => 4,
	);
	return ( is_string( $level ) && isset( $levels[ $level ] ) ) ? $levels[ $level ] : 2;
}

/**
 * A script tag WordPress wrote, made a module that names where hls.js is. Any
 * `type` it carries goes, because WordPress writes `text/javascript` for a
 * classic theme and the first of two would win; `type="module"` and `data-hls`
 * go in before its `src`. A tag with no `src` is returned as it was.
 *
 * @param string $tag The tag.
 * @param string $hls The hls.js address, already escaped for an attribute.
 * @return string
 */
function shepmsg_module_tag( $tag, $hls ) {
	$tag = (string) $tag;
	if ( false === strpos( $tag, ' src=' ) ) {
		return $tag;
	}
	$tag = (string) preg_replace( '/\stype=(["\'])[^"\']*\1/', '', $tag );
	$at  = strpos( $tag, ' src=' );
	return substr( $tag, 0, $at ) . ' type="module" data-hls="' . $hls . '"' . substr( $tag, $at );
}
