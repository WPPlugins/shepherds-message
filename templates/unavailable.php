<?php
/**
 * The delivery API did not answer for this request.
 *
 * This is not a verdict on the sermon (see router.php's 503 branch), so the
 * page says try again rather than reading as a broken or removed link.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A search that was not answered may have been a search for help, and here
// nobody can say, so the church's crisis line is on the page either way.
$shepmsg_searched = '' === get_query_var( 'shepmsg_sermon' ) && '' !== shepmsg_filters()['q'];
$shepmsg_line     = $shepmsg_searched ? shepmsg_crisis_line() : '';

shepmsg_page_open();
?>
<main class="sm-unavailable<?php echo esc_attr( shepmsg_page_class() ); ?>">
	<?php if ( $shepmsg_searched ) : ?>
		<p>The search is not answering. Please try again in a minute, or <a href="<?php echo esc_url( shepmsg_url() ); ?>">see all sermons</a>.</p>
		<?php if ( '' !== $shepmsg_line ) : ?>
			<p><?php echo esc_html( $shepmsg_line ); ?></p>
		<?php endif; ?>
	<?php else : ?>
		<p>Sermons are temporarily unavailable. Please try again in a minute.</p>
	<?php endif; ?>
</main>
<?php
shepmsg_page_close();
