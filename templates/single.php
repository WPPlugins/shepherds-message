<?php
/**
 * One sermon: what it was about, how to hear it, and the whole text.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The sermon this address names (shepmsg_resolve_request()).
$shepmsg_sermon   = get_query_var( 'shepmsg_found' );
$shepmsg_cfg      = shepmsg_embed_config();
$shepmsg_media    = isset( $shepmsg_cfg['media_base'] ) ? (string) $shepmsg_cfg['media_base'] : '';
$shepmsg_audio    = shepmsg_media_url( $shepmsg_media, isset( $shepmsg_sermon['audioKey'] ) ? $shepmsg_sermon['audioKey'] : '' );
$shepmsg_passages = shepmsg_passage_labels( isset( $shepmsg_sermon['passages'] ) ? $shepmsg_sermon['passages'] : null );
$shepmsg_words    = shepmsg_paragraphs( shepmsg_get_transcript( isset( $shepmsg_sermon['slug'] ) ? $shepmsg_sermon['slug'] : '' ) );
$shepmsg_slug     = isset( $shepmsg_sermon['slug'] ) ? (string) $shepmsg_sermon['slug'] : '';
$shepmsg_video    = shepmsg_record_video( $shepmsg_sermon );

// The visit is counted from the visitor's browser, and the video plays in the
// widget, which fetches its links there too (player.php), so this page carries
// no link that lapses and may be cached like any other.
shepmsg_enqueue_player( $shepmsg_slug );
$shepmsg_live = shepmsg_live_html( 'h2' );

$shepmsg_meta = array();
if ( ! empty( $shepmsg_sermon['date'] ) ) {
	$shepmsg_meta[] = date_i18n( get_option( 'date_format' ), strtotime( $shepmsg_sermon['date'] ) );
}
if ( ! empty( $shepmsg_sermon['speaker'] ) ) {
	$shepmsg_meta[] = $shepmsg_sermon['speaker'];
}
$shepmsg_length = shepmsg_duration_label( isset( $shepmsg_sermon['durationSec'] ) ? $shepmsg_sermon['durationSec'] : null );
if ( '' !== $shepmsg_length ) {
	$shepmsg_meta[] = $shepmsg_length;
}

// Its series, and up to three others of it, newest first.
$shepmsg_names = (array) shepmsg_choices( 'series' );
$shepmsg_part  = isset( $shepmsg_names[ $shepmsg_sermon['series'] ] ) ? $shepmsg_names[ $shepmsg_sermon['series'] ] : '';
$shepmsg_more  = array();
if ( '' !== $shepmsg_part ) {
	$shepmsg_list = shepmsg_list_sermons(
		array(
			'limit'  => 4,
			'series' => $shepmsg_sermon['series'],
		),
		'more'
	);
	foreach ( is_array( $shepmsg_list ) ? $shepmsg_list['data'] : array() as $shepmsg_s ) {
		if ( $shepmsg_s['slug'] !== $shepmsg_slug && count( $shepmsg_more ) < 3 ) {
			$shepmsg_more[] = $shepmsg_s;
		}
	}
}

if ( empty( $shepmsg_cfg ) ) {
	// Where its recording is could not be asked for, so the page has no player.
	// It is still worth reading, and not worth keeping: a page cache would show
	// it without one for hours.
	status_header( 503 );
	nocache_headers();
}

shepmsg_page_open();
?>
<main class="sm-single<?php echo esc_attr( shepmsg_page_class() ); ?>">
	<?php echo wp_kses( $shepmsg_live, shepmsg_player_tags() ); ?>
	<nav class="sm-nav">
		<a href="<?php echo esc_url( shepmsg_url() ); ?>">All sermons</a>
	</nav>

	<h1><?php echo esc_html( $shepmsg_sermon['title'] ); ?></h1>
	<?php if ( ! empty( $shepmsg_meta ) ) : ?>
		<p class="sm-meta"><?php echo esc_html( implode( ' · ', $shepmsg_meta ) ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $shepmsg_passages ) ) : ?>
		<p class="sm-meta"><?php echo esc_html( implode( ', ', $shepmsg_passages ) ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $shepmsg_part ) : ?>
		<p class="sm-meta">Series: <a rel="nofollow" href="<?php echo esc_url( shepmsg_filtered_url( array( 'series' => $shepmsg_sermon['series'] ) ) ); ?>"><?php echo esc_html( $shepmsg_part ); ?></a></p>
	<?php endif; ?>

	<?php if ( null !== $shepmsg_video ) : ?>
		<?php echo wp_kses( shepmsg_video_html( $shepmsg_slug, $shepmsg_sermon['title'], $shepmsg_video['aspect'] ), shepmsg_player_tags() ); ?>
	<?php endif; ?>

	<?php if ( '' !== $shepmsg_audio ) : ?>
		<audio class="sm-audio" controls preload="metadata" src="<?php echo esc_url( $shepmsg_audio ); ?>"></audio>
	<?php endif; ?>

	<?php if ( ! empty( $shepmsg_sermon['summary'] ) ) : ?>
		<?php
		/*
		 * The summary is written by AI, so a visitor asks for it: a closed
		 * disclosure, the same fold the library draws. No script needed. The
		 * note under it says how it was made and who approved it (#1238).
		 */
		?>
		<details class="sm-summary">
			<summary>Read a summary</summary>
			<p><?php echo esc_html( $shepmsg_sermon['summary'] ); ?></p>
			<p class="sm-note"><?php echo esc_html( shepmsg_summary_note( isset( $shepmsg_cfg['church']['name'] ) ? $shepmsg_cfg['church']['name'] : '' ) ); ?></p>
		</details>
	<?php endif; ?>

	<?php if ( ! empty( $shepmsg_words ) ) : ?>
		<h2>Transcript</h2>
		<div class="sm-transcript">
			<?php foreach ( $shepmsg_words as $shepmsg_paragraph ) : ?>
				<p><?php echo esc_html( $shepmsg_paragraph ); ?></p>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $shepmsg_more ) ) : ?>
		<h2>More from <?php echo esc_html( $shepmsg_part ); ?></h2>
		<ul class="sm-list">
			<?php foreach ( $shepmsg_more as $shepmsg_s ) : ?>
				<li class="sm-item">
					<a href="<?php echo esc_url( shepmsg_url( $shepmsg_s['slug'] ) ); ?>"><?php echo esc_html( $shepmsg_s['title'] ); ?></a>
					<?php foreach ( shepmsg_item_lines( $shepmsg_s, shepmsg_day( $shepmsg_s['date'] ), array() ) as $shepmsg_line ) : ?>
						<div class="sm-meta"><?php echo esc_html( $shepmsg_line ); ?></div>
					<?php endforeach; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</main>
<?php
shepmsg_page_close();
