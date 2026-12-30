<?php
/**
 * Settings screen: the whole authentication story is a pk_ delivery key.
 *
 * An administrator pastes the delivery URL and the key, and chooses where the
 * sermons live on the site.
 *
 * @package ShepherdsMessage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Register the options page. */
function shepmsg_settings_menu() {
	add_options_page(
		"Shepherd's Message",
		"Shepherd's Message",
		'manage_options',
		'shepherds-message',
		'shepmsg_settings_page'
	);
}
add_action( 'admin_menu', 'shepmsg_settings_menu' );

/** Register the three options. */
function shepmsg_settings_init() {
	register_setting(
		'shepmsg_settings',
		'shepmsg_api_base',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'shepmsg_sanitize_api_base_option',
			'default'           => '',
		)
	);
	register_setting(
		'shepmsg_settings',
		'shepmsg_api_key',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'shepmsg_sanitize_api_key_option',
			'default'           => '',
		)
	);
	register_setting(
		'shepmsg_settings',
		'shepmsg_base_path',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'shepmsg_sanitize_base_path_option',
			'default'           => 'sermons',
		)
	);
}
add_action( 'admin_init', 'shepmsg_settings_init' );

/**
 * Refuse anything but a well-formed https address, and say so rather than
 * silently blanking it.
 *
 * Checked before it is sanitized, not after: esc_url_raw() drops the characters
 * it does not allow, so a mistyped address would come out as a different one
 * that looks fine, and be saved.
 *
 * A refused address leaves the saved one where it is (#2670). Until 0.6.1 it
 * was replaced with nothing, so a typo while editing a working setting
 * disconnected the site. Emptying the field still clears it.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function shepmsg_sanitize_api_base_option( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( '' === $value ) {
		return '';
	}
	$clean = esc_url_raw( shepmsg_normalize_api_base( $value ), array( 'https' ) );
	if ( '' === $clean ) {
		add_settings_error(
			'shepmsg_api_base',
			'shepmsg_api_base_invalid',
			"The delivery URL was not saved. Copy it from your Shepherd's Message dashboard, under Settings, Developers. It is a web address that starts with https://."
		);
		return shepmsg_normalize_api_base( get_option( 'shepmsg_api_base', '' ) );
	}
	return $clean;
}

/**
 * Refuse anything but a read-only delivery key, and say so. Checked before it is
 * sanitized, as the address is, or a mistyped key would come out as a different
 * one that looks fine, and be saved. A refused key leaves the saved one where it
 * is, as a refused address does. Emptying the field clears it.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function shepmsg_sanitize_api_key_option( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( '' === $value || shepmsg_is_delivery_key( $value ) ) {
		return sanitize_text_field( $value );
	}
	add_settings_error(
		'shepmsg_api_key',
		'shepmsg_api_key_invalid',
		"The delivery key was not saved. Create a read-only key in your Shepherd's Message dashboard, under Settings, Developers, API keys. It starts with pk_."
	);
	$saved = get_option( 'shepmsg_api_key', '' );
	return shepmsg_is_delivery_key( $saved ) ? $saved : '';
}

/**
 * Whether an address is one WordPress serves something at itself, such as the
 * site's feed or its posts of one year. The archive would take its place.
 *
 * @param string $path An address, as a plain slug.
 * @return bool
 */
function shepmsg_is_core_address( $path ) {
	global $wp_rewrite;
	$core = array_merge(
		$wp_rewrite->feeds,
		array(
			$wp_rewrite->pagination_base,
			$wp_rewrite->comments_base,
			$wp_rewrite->comments_pagination_base,
			$wp_rewrite->author_base,
			$wp_rewrite->search_base,
			rest_get_url_prefix(),
			'category',
			'tag',
			'embed',
			'wp-admin',
			'wp-content',
			'wp-includes',
			'wp-login',
		)
	);
	return ctype_digit( $path ) || in_array( $path, $core, true );
}

/**
 * The archive base, as a plain slug. One of WordPress's own addresses is
 * refused, and the saved one stays.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function shepmsg_sanitize_base_path_option( $value ) {
	$clean = is_string( $value ) ? sanitize_title( trim( $value, '/' ) ) : '';
	if ( '' === $clean ) {
		return 'sermons';
	}
	if ( shepmsg_is_core_address( $clean ) ) {
		add_settings_error(
			'shepmsg_base_path',
			'shepmsg_base_path_invalid',
			'The page address was not saved, because WordPress uses that one itself. Choose another, such as sermons.'
		);
		return shepmsg_archive_base();
	}
	return $clean;
}

/**
 * Whether this site has something of its own at the archive's address, which
 * the archive would hide: a page, a post or a category's posts, or what another
 * plugin or the theme publishes there, as other sermon plugins do.
 *
 * @param string $path The archive's address, with no slash around it.
 * @return bool
 */
function shepmsg_address_is_taken( $path ) {
	global $wp_rewrite;
	// Without the `index.php` some servers need. A post is at `/its-name/`, and a
	// category at `/its-name/`, only where the site's permalinks start with one,
	// and every post is under the archive where they start with its address.
	$shape = preg_replace( '~^/index\.php~', '', (string) get_option( 'permalink_structure', '' ) );
	$front = trim( preg_replace( '~^/index\.php~', '', $wp_rewrite->front ), '/' );
	if ( 0 === strpos( $shape, '/' . $path . '/%' ) ) {
		return true;
	}
	$kinds = 0 === strpos( $shape, '/%postname%' ) ? array( 'page', 'post' ) : array( 'page' );
	$page  = get_page_by_path( $path, OBJECT, $kinds );
	if ( null !== $page && 'publish' === $page->post_status ) {
		return true;
	}
	if ( 0 === strpos( $shape, '/%category%' ) && get_category_by_slug( $path ) ) {
		return true;
	}
	$made = array_merge(
		array_values( get_post_types( array( 'publicly_queryable' => true ), 'objects' ) ),
		array_values( get_taxonomies( array( 'publicly_queryable' => true ), 'objects' ) )
	);
	foreach ( $made as $type ) {
		$at   = array(
			isset( $type->rewrite['slug'] ) ? $type->rewrite['slug'] : '',
			isset( $type->has_archive ) && is_string( $type->has_archive ) ? $type->has_archive : '',
		);
		$lead = empty( $type->rewrite['with_front'] ) || '' === $front ? '' : $front . '/';
		foreach ( $at as $slug ) {
			if ( trim( $lead . trim( $slug, '/' ), '/' ) === $path ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Render the page. It prints no notices of its own: WordPress prints them on
 * every page under Settings, so settings_errors() here showed each one twice.
 */
function shepmsg_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$base   = (string) get_option( 'shepmsg_api_base', '' );
	$key    = (string) get_option( 'shepmsg_api_key', '' );
	$path   = (string) get_option( 'shepmsg_base_path', 'sermons' );
	$ready  = shepmsg_is_connected();
	$church = $ready ? shepmsg_embed_config() : array();
	// Empty for plain addresses (?p=1), which no rewrite rule can serve.
	$permalinks = (string) get_option( 'permalink_structure', '' );
	?>
	<div class="wrap">
		<h1>Shepherd's Message</h1>
		<p>Show your sermons, with their transcripts, on this site. Visits to those pages, and plays on them, count in your Shepherd's Message figures. What a visitor types in the archive's search box is sent to Shepherd's Message, which uses Cloudflare's AI service to find sermons that match. <a href="https://www.shepherdsmessage.com/legal/privacy">Privacy policy</a></p>
		<?php if ( ! $ready ) : ?>
			<p>This plugin needs an account with Shepherd's Message, a paid service that transcribes your sermons and publishes them. <a href="https://www.shepherdsmessage.com/pricing">See the plans</a>, or <a href="https://dash.shepherdsmessage.com/sign-up">sign up, or ask to be told when new accounts open</a>.</p>
		<?php endif; ?>
		<?php if ( shepmsg_address_is_taken( $path ) ) : ?>
			<div class="notice notice-warning inline">
				<p>This site already has something at <code>/<?php echo esc_html( $path ); ?>/</code>. While this plugin is connected, your sermon archive is shown there instead. To keep what is there now, choose another page address below.</p>
			</div>
		<?php endif; ?>
		<?php if ( is_dir( get_home_path() . $path ) ) : ?>
			<div class="notice notice-warning inline">
				<p>Your web server has a folder named <code><?php echo esc_html( $path ); ?></code>, and visitors get that in place of your sermons. Choose another page address below.</p>
			</div>
		<?php endif; ?>
		<?php if ( $ready ) : ?>
			<?php if ( empty( $permalinks ) ) : ?>
				<div class="notice notice-warning inline">
					<p>Sermon pages need addresses with words in them, and this site uses plain ones. Choose any other kind under <a href="<?php echo esc_url( admin_url( 'options-permalink.php' ) ); ?>">Settings, Permalinks</a>.</p>
				</div>
			<?php endif; ?>
			<?php if ( ! empty( $church['church']['name'] ) ) : ?>
				<div class="notice notice-success inline">
					<p>Connected to <strong><?php echo esc_html( $church['church']['name'] ); ?></strong>.
					<?php if ( ! empty( $permalinks ) ) : ?>
						Your sermons are at <a href="<?php echo esc_url( shepmsg_url() ); ?>"><?php echo esc_html( shepmsg_url() ); ?></a>.
					<?php endif; ?>
					</p>
				</div>
			<?php else : ?>
				<div class="notice notice-error inline">
					<p>Shepherd's Message did not accept those details, or did not answer. Check the delivery URL and the key. If they are right, reload this page in a minute.</p>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<form action="options.php" method="post">
			<?php settings_fields( 'shepmsg_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="shepmsg_api_base">Delivery URL</label></th>
					<td>
						<input name="shepmsg_api_base" id="shepmsg_api_base" type="url" class="regular-text"
							value="<?php echo esc_attr( $base ); ?>" placeholder="https://cdn.shepherdsmessage.com" />
						<p class="description">From your Shepherd's Message dashboard, under Settings, Developers.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="shepmsg_api_key">Delivery key</label></th>
					<td>
						<input name="shepmsg_api_key" id="shepmsg_api_key" type="password" class="regular-text"
							value="<?php echo esc_attr( $key ); ?>" autocomplete="off" placeholder="pk_..." />
						<p class="description">Create a read-only key in the same place, under API keys. It begins with <code>pk_</code>, and can only read what you have published.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="shepmsg_base_path">Page address</label></th>
					<td>
						<code><?php echo esc_html( home_url( '/' ) ); ?></code>
						<input name="shepmsg_base_path" id="shepmsg_base_path" type="text" size="24"
							value="<?php echo esc_attr( $path ); ?>" />
						<code>/</code>
						<p class="description">Where your sermons live on this site.</p>
					</td>
				</tr>
			</table>
			<?php submit_button( 'Save' ); ?>
		</form>
	</div>
	<?php
}
