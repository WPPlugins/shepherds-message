<?php
/**
 * The sermon archive, rendered into the active theme.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The page of sermons this address names (shepmsg_resolve_request()).
$shepmsg_list   = get_query_var( 'shepmsg_found' );
$shepmsg_live   = shepmsg_live_html( 'h2' );
$shepmsg_ask    = get_query_var( 'shepmsg_ask' );
$shepmsg_narrow = '' !== $shepmsg_ask['q'] . $shepmsg_ask['speaker'] . $shepmsg_ask['series'];
$shepmsg_names  = (array) shepmsg_choices( 'series' );

shepmsg_page_open();
?>
<main class="sm-archive<?php echo esc_attr( shepmsg_page_class() ); ?>">
	<?php echo wp_kses( $shepmsg_live, shepmsg_player_tags() ); ?>
	<h1>Sermons</h1>

	<?php if ( $shepmsg_narrow || $shepmsg_ask['gone'] || ! empty( $shepmsg_list['data'] ) ) : ?>
		<form class="sm-filters" role="search" method="get" action="<?php echo esc_url( shepmsg_url() ); ?>">
			<label class="sm-filter sm-find">
				<span>Search</span>
				<input type="search" name="shepmsg_q" maxlength="200" value="<?php echo esc_attr( $shepmsg_ask['q'] ); ?>" placeholder="A word, a phrase or a verse" />
			</label>
			<?php
			shepmsg_filter_choice( 'speaker', 'Speaker', 'All speakers', (array) shepmsg_choices( 'speaker' ), $shepmsg_ask['speaker'] );
			shepmsg_filter_choice( 'series', 'Series', 'All series', $shepmsg_names, $shepmsg_ask['series'] );
			?>
			<?php // On a block theme this class is the theme's button. On a classic one WordPress colors it itself, over the theme's. ?>
			<button type="submit" class="<?php echo esc_attr( shepmsg_is_block_theme() ? 'wp-element-button' : 'sm-show' ); ?>">Show</button>
		</form>
	<?php endif; ?>

	<?php if ( ! empty( $shepmsg_list['crisis_line'] ) ) : ?>
		<p class="sm-crisis" role="status"><?php echo esc_html( $shepmsg_list['crisis_line'] ); ?></p>
	<?php endif; ?>

	<?php if ( $shepmsg_ask['gone'] ) : ?>
		<p class="sm-found">The speaker or series you asked for is not listed now.<?php echo esc_html( $shepmsg_narrow ? '' : ' Showing all sermons.' ); ?></p>
	<?php endif; ?>

	<?php if ( $shepmsg_narrow ) : ?>
		<p class="sm-found">
			<?php if ( '' !== $shepmsg_ask['q'] && ! empty( $shepmsg_list['total'] ) ) : ?>
				<?php echo esc_html( number_format_i18n( $shepmsg_list['total'] ) . ( 1 === $shepmsg_list['total'] ? ' sermon' : ' sermons' ) . ' for “' . $shepmsg_ask['q'] . '”.' ); ?>
			<?php elseif ( empty( $shepmsg_list['data'] ) ) : ?>
				No sermons match.
			<?php endif; ?>
			<?php if ( ! empty( $shepmsg_ask['every'] ) ) : ?>
				A verse is looked up in every sermon, not only the speaker or series you chose.
			<?php endif; ?>
			<?php if ( ! empty( $shepmsg_list['sentence'] ) ) : ?>
				<?php echo esc_html( $shepmsg_list['sentence'] ); ?>
			<?php endif; ?>
			<?php if ( ! empty( $shepmsg_list['spelling'] ) ) : ?>
				Did you mean <a rel="nofollow" href="<?php echo esc_url( shepmsg_filtered_url( array_merge( $shepmsg_ask, array( 'q' => $shepmsg_list['spelling'] ) ) ) ); ?>"><?php echo esc_html( $shepmsg_list['spelling'] ); ?></a>?
			<?php endif; ?>
			<a href="<?php echo esc_url( shepmsg_url() ); ?>">Show all sermons</a>
		</p>
	<?php elseif ( empty( $shepmsg_list['data'] ) ) : ?>
		<p>There are no sermons here yet.</p>
	<?php endif; ?>

	<?php if ( ! empty( $shepmsg_list['data'] ) ) : ?>
		<ul class="sm-list">
			<?php foreach ( $shepmsg_list['data'] as $shepmsg_s ) : ?>
				<li class="sm-item">
					<h2 class="sm-title"><a href="<?php echo esc_url( shepmsg_url( $shepmsg_s['slug'] ) ); ?>"><?php echo esc_html( $shepmsg_s['title'] ); ?></a></h2>
					<?php foreach ( shepmsg_item_lines( $shepmsg_s, shepmsg_day( $shepmsg_s['date'] ), $shepmsg_names ) as $shepmsg_line ) : ?>
						<div class="sm-meta"><?php echo esc_html( $shepmsg_line ); ?></div>
					<?php endforeach; ?>
					<?php if ( ! empty( $shepmsg_s['said'] ) ) : ?>
						<p class="sm-said"><?php echo wp_kses( $shepmsg_s['said'], array( 'mark' => array() ) ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php if ( ! empty( $shepmsg_list['next_cursor'] ) ) : ?>
			<nav class="sm-nav">
				<a rel="<?php echo esc_attr( $shepmsg_narrow ? 'nofollow' : 'next' ); ?>" href="<?php echo esc_url( shepmsg_filtered_url( $shepmsg_ask['next'], array( 'shepmsg_cursor' => $shepmsg_list['next_cursor'] ) ) ); ?>"><?php echo esc_html( '' === $shepmsg_ask['q'] ? 'Earlier sermons' : 'More sermons' ); ?></a>
			</nav>
		<?php endif; ?>
	<?php endif; ?>
</main>
<?php
shepmsg_page_close();
