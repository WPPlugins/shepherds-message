<?php
/**
 * Finding a sermon in the archive: a search, a speaker and a series (#3240).
 *
 * They are a plain form that asks for the archive's own address again, so they
 * work without a script and with the browser's Back button. No filter is ever
 * a link on the archive, so a crawler has no combinations of them to walk.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What this address asks for. Whatever is not text is not asked for.
 *
 * @return array {q, speaker, series}, each '' when it was not asked for.
 */
function shepmsg_filters() {
	$text = function ( $name ) {
		$value = get_query_var( $name );
		return is_string( $value ) ? trim( sanitize_text_field( wp_unslash( $value ) ) ) : '';
	};
	return array(
		// The delivery API reads no more than 200 characters.
		'q'       => trim( mb_substr( $text( 'shepmsg_q' ), 0, 200 ) ),
		'speaker' => $text( 'shepmsg_speaker' ),
		'series'  => $text( 'shepmsg_series' ),
	);
}

/**
 * Whether this address asks for a part of the archive.
 *
 * @return bool
 */
function shepmsg_is_filtered() {
	return '' !== implode( '', shepmsg_filters() );
}

/**
 * What this address asks for, without a speaker or a series the church does not
 * have. An old link to one is a visitor who wants sermons, so they get the
 * archive and are told, not "Page not found". A made-up one is never asked for.
 *
 * @param array $ask From shepmsg_filters().
 * @return array|null The same, and `gone`: whether something was left out. Null
 *                    when the church's list could not be read, so nobody can
 *                    say, and there is no search to go on with.
 */
function shepmsg_known_filters( $ask ) {
	$ask['gone'] = false;
	foreach ( array( 'speaker', 'series' ) as $name ) {
		if ( '' === $ask[ $name ] ) {
			continue;
		}
		$known = shepmsg_choices( $name );
		if ( null === $known ) {
			// A search goes on, with what was chosen: it may be one for help.
			if ( '' !== $ask['q'] && shepmsg_is_sermon_slug( $ask[ $name ] ) ) {
				continue;
			}
			return null;
		}
		if ( ! isset( $known[ $ask[ $name ] ] ) ) {
			$ask[ $name ] = '';
			$ask['gone']  = true;
		}
	}
	return $ask;
}

/**
 * The sermons an address asks for.
 *
 * @param array|null $ask    From shepmsg_known_filters().
 * @param string     $cursor The page, or '' for the first.
 * @return array|null|false As shepmsg_list_sermons() answers.
 */
function shepmsg_find_sermons( $ask, $cursor ) {
	if ( null === $ask ) {
		return false;
	}
	$args = array_merge(
		$ask,
		array(
			'limit'  => 20,
			'cursor' => $cursor,
		)
	);
	return '' === $ask['q'] ? shepmsg_list_sermons( $args ) : shepmsg_search( $args );
}

/**
 * The archive's title, with what it was narrowed to.
 *
 * @return string
 */
function shepmsg_archive_title() {
	$ask  = get_query_var( 'shepmsg_ask' );
	$said = array();
	if ( is_array( $ask ) ) {
		$said[] = '' === $ask['q'] ? '' : '“' . $ask['q'] . '”';
		foreach ( array( 'speaker', 'series' ) as $name ) {
			$known  = '' === $ask[ $name ] ? array() : shepmsg_choices( $name );
			$said[] = isset( $known[ $ask[ $name ] ] ) ? $known[ $ask[ $name ] ] : '';
		}
	}
	$said = implode( ', ', array_filter( $said, 'strlen' ) );
	return '' === $said ? 'Sermons' : 'Sermons: ' . $said;
}

/**
 * The archive's address with these filters, for a link to its next page.
 *
 * @param array $ask  {q, speaker, series}, any of them left out.
 * @param array $more Further query arguments.
 * @return string Not escaped.
 */
function shepmsg_filtered_url( $ask, $more = array() ) {
	$args = $more;
	foreach ( array( 'q', 'speaker', 'series' ) as $name ) {
		if ( isset( $ask[ $name ] ) && '' !== $ask[ $name ] ) {
			$args[ 'shepmsg_' . $name ] = $ask[ $name ];
		}
	}
	return add_query_arg( array_map( 'rawurlencode', $args ), shepmsg_url() );
}

/**
 * Keep a search or a filter out of search engines. The sermons in it are in the
 * archive already, at one address each.
 *
 * @param array $robots Directives for the robots tag.
 * @return array
 */
function shepmsg_robots( $robots ) {
	if ( shepmsg_is_sermon_request() && shepmsg_is_filtered() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'shepmsg_robots' );

/**
 * One choice of the form, printed. Nothing when there is only one thing to
 * choose, because choosing it would change nothing.
 *
 * @param string $name    'speaker' or 'series'.
 * @param string $label   What it is.
 * @param string $all     The first choice, which filters nothing.
 * @param array  $choices Value to name.
 * @param string $chosen  The value in force, or ''.
 */
function shepmsg_filter_choice( $name, $label, $all, $choices, $chosen ) {
	if ( count( $choices ) < 2 ) {
		return;
	}
	?>
	<label class="sm-filter">
		<span><?php echo esc_html( $label ); ?></span>
		<select name="<?php echo esc_attr( 'shepmsg_' . $name ); ?>">
			<option value=""><?php echo esc_html( $all ); ?></option>
			<?php foreach ( $choices as $shepmsg_value => $shepmsg_text ) : ?>
				<option value="<?php echo esc_attr( $shepmsg_value ); ?>"<?php selected( $chosen, (string) $shepmsg_value ); ?>><?php echo esc_html( $shepmsg_text ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php
}
