<?php
/**
 * Plugin Name:       CV Retyper KPI:Health
 * Description:       Retypes clinical CVs (doctors and nurses) onto KPI:Health branding, removes contact details, keeps the full CV and flags employment gaps in the tool only. Add the shortcode [kpi_cv_retyper] to any page.
 * Version:           1.0.0
 * Author:            Astwood Consult
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           MIT
 * Text Domain:       kpi-cvr
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KPI_CVR_VERSION', '1.0.0' );
define( 'KPI_CVR_DEFAULT_MODEL', 'claude-sonnet-5-5' );

/* -------------------------------------------------------------------------
 * Settings helpers
 * ---------------------------------------------------------------------- */

/**
 * The Anthropic API key. A constant in wp-config.php wins over the settings page:
 *   define( 'KPI_CVR_API_KEY', 'sk-ant-...' );
 */
function kpi_cvr_api_key() {
	if ( defined( 'KPI_CVR_API_KEY' ) && KPI_CVR_API_KEY ) {
		return (string) KPI_CVR_API_KEY;
	}
	return trim( (string) get_option( 'kpi_cvr_api_key', '' ) );
}

function kpi_cvr_model() {
	$model = trim( (string) get_option( 'kpi_cvr_model', '' ) );
	return $model ? $model : KPI_CVR_DEFAULT_MODEL;
}

/**
 * Who may use the tool. Defaults to anyone who can edit posts (Contributor and up).
 * Change with: add_filter( 'kpi_cvr_capability', fn() => 'manage_options' );
 */
function kpi_cvr_capability() {
	return apply_filters( 'kpi_cvr_capability', 'edit_posts' );
}

/* -------------------------------------------------------------------------
 * Front end
 * The shortcode shows the tool in a frame. The frame loads a full page served
 * by this plugin, so the site's theme can't restyle the tool and the tool
 * can't restyle the site.
 * ---------------------------------------------------------------------- */

function kpi_cvr_app_url() {
	return add_query_arg( 'kpi_cvr_app', '1', home_url( '/' ) );
}

function kpi_cvr_shortcode( $atts ) {
	if ( ! is_user_logged_in() ) {
		return '<p>Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to use the CV retyper.</p>';
	}
	if ( ! current_user_can( kpi_cvr_capability() ) ) {
		return '<p>Your account doesn’t have access to the CV retyper. Ask a site admin.</p>';
	}
	$atts   = shortcode_atts( array( 'height' => '900' ), $atts, 'kpi_cv_retyper' );
	$height = max( 500, (int) $atts['height'] );
	$url    = kpi_cvr_app_url();
	return '<div class="kpi-cvr-embed" style="width:100%;margin:0 0 1em">'
		. '<iframe src="' . esc_url( $url ) . '" title="CV Retyper KPI:Health" style="display:block;width:100%;height:' . $height . 'px;border:0;border-radius:8px;background:#E3E7E2" loading="eager"></iframe>'
		. '<p style="margin:.5em 0 0;font-size:13px"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Open the CV retyper full screen</a></p>'
		. '</div>';
}
add_shortcode( 'kpi_cv_retyper', 'kpi_cvr_shortcode' );

/* Serve the tool's own page at /?kpi_cvr_app=1 */
function kpi_cvr_serve_app() {
	if ( ! isset( $_GET['kpi_cvr_app'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	nocache_headers();
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( kpi_cvr_app_url() ) );
		exit;
	}
	if ( ! current_user_can( kpi_cvr_capability() ) ) {
		wp_die( 'Your account doesn’t have access to the CV retyper. Ask a site admin.', 'CV Retyper', array( 'response' => 403 ) );
	}
	$html = file_get_contents( __DIR__ . '/templates/app.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( false === $html ) {
		wp_die( 'The CV retyper files are missing. Reinstall the plugin.', 'CV Retyper', array( 'response' => 500 ) );
	}
	$config = array(
		'endpoint' => esc_url_raw( rest_url( 'kpi-cvr/v1/complete' ) ),
		'nonce'    => wp_create_nonce( 'wp_rest' ),
	);
	$assets = untrailingslashit( plugin_dir_url( __FILE__ ) . 'assets' );
	$html   = str_replace(
		array( '{{CONFIG}}', '{{ASSETS}}', '{{VERSION}}' ),
		array( wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ), esc_url( $assets ), rawurlencode( KPI_CVR_VERSION ) ),
		$html
	);
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}
add_action( 'template_redirect', 'kpi_cvr_serve_app', 0 );

/* -------------------------------------------------------------------------
 * Secure endpoint: the browser sends the CV text here, WordPress calls Claude.
 * The API key never leaves the server. Nothing about the CV is stored.
 * ---------------------------------------------------------------------- */

function kpi_cvr_register_route() {
	register_rest_route(
		'kpi-cvr/v1',
		'/complete',
		array(
			'methods'             => 'POST',
			'callback'            => 'kpi_cvr_complete',
			'permission_callback' => function () {
				return current_user_can( kpi_cvr_capability() );
			},
		)
	);
}
add_action( 'rest_api_init', 'kpi_cvr_register_route' );

function kpi_cvr_complete( WP_REST_Request $request ) {
	$key = kpi_cvr_api_key();
	if ( '' === $key ) {
		return new WP_Error( 'no_api_key', 'No Anthropic API key is set. Add it under Settings → CV Retyper.', array( 'status' => 500 ) );
	}

	$prompt = (string) $request->get_param( 'prompt' );
	if ( '' === trim( $prompt ) ) {
		return new WP_Error( 'server_error', 'Nothing was sent to retype.', array( 'status' => 400 ) );
	}
	if ( strlen( $prompt ) > 250000 ) {
		return new WP_Error( 'prompt_too_large', 'This CV is too long to send in one go.', array( 'status' => 413 ) );
	}

	$content = array();
	$images  = $request->get_param( 'images' );
	if ( is_array( $images ) ) {
		foreach ( array_slice( $images, 0, 4 ) as $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}
			$type = isset( $image['media_type'] ) && in_array( $image['media_type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ? $image['media_type'] : 'image/jpeg';
			$data = preg_replace( '/[^A-Za-z0-9+\/=]/', '', (string) ( isset( $image['data'] ) ? $image['data'] : '' ) );
			if ( '' !== $data ) {
				$content[] = array(
					'type'   => 'image',
					'source' => array( 'type' => 'base64', 'media_type' => $type, 'data' => $data ),
				);
			}
		}
	}
	$content[] = array( 'type' => 'text', 'text' => $prompt );

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 330 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	$response = wp_remote_post(
		'https://api.anthropic.com/v1/messages',
		array(
			'timeout' => 300,
			'headers' => array(
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
				'content-type'      => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'model'      => kpi_cvr_model(),
					'max_tokens' => 24000,
					'messages'   => array(
						array( 'role' => 'user', 'content' => $content ),
					),
				)
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		$msg = $response->get_error_message();
		$code = ( false !== stripos( $msg, 'timed out' ) ) ? 'timeout' : 'network';
		return new WP_Error( $code, 'Couldn’t reach Claude: ' . $msg, array( 'status' => 502 ) );
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$body   = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 !== $status ) {
		$message = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : 'Claude returned an error.';
		$map     = array( 401 => 'bad_key', 403 => 'bad_key', 413 => 'prompt_too_large', 429 => 'rate_limited', 529 => 'server_busy' );
		$code    = isset( $map[ $status ] ) ? $map[ $status ] : ( $status >= 500 ? 'server_busy' : 'server_error' );
		if ( 400 === $status && false !== stripos( $message, 'too long' ) ) {
			$code = 'prompt_too_large';
		}
		return new WP_Error( $code, $message, array( 'status' => 429 === $status ? 429 : 502 ) );
	}

	$text = '';
	if ( isset( $body['content'] ) && is_array( $body['content'] ) ) {
		foreach ( $body['content'] as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			}
		}
	}

	return rest_ensure_response(
		array(
			'text'        => $text,
			'stop_reason' => isset( $body['stop_reason'] ) ? $body['stop_reason'] : null,
		)
	);
}

/* -------------------------------------------------------------------------
 * Settings → CV Retyper
 * ---------------------------------------------------------------------- */

function kpi_cvr_admin_menu() {
	add_options_page( 'CV Retyper', 'CV Retyper', 'manage_options', 'kpi-cvr', 'kpi_cvr_settings_page' );
}
add_action( 'admin_menu', 'kpi_cvr_admin_menu' );

function kpi_cvr_register_settings() {
	register_setting(
		'kpi_cvr',
		'kpi_cvr_api_key',
		array(
			'type'              => 'string',
			'sanitize_callback' => function ( $value ) {
				$value = trim( (string) $value );
				// Leaving the box blank keeps the saved key.
				return '' === $value ? (string) get_option( 'kpi_cvr_api_key', '' ) : sanitize_text_field( $value );
			},
		)
	);
	register_setting(
		'kpi_cvr',
		'kpi_cvr_model',
		array(
			'type'              => 'string',
			'sanitize_callback' => function ( $value ) {
				return preg_replace( '/[^a-z0-9.\-]/', '', strtolower( (string) $value ) );
			},
		)
	);
}
add_action( 'admin_init', 'kpi_cvr_register_settings' );

function kpi_cvr_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$from_config = defined( 'KPI_CVR_API_KEY' ) && KPI_CVR_API_KEY;
	$has_key     = '' !== kpi_cvr_api_key();
	?>
	<div class="wrap">
		<h1>CV Retyper</h1>
		<p>Add <code>[kpi_cv_retyper]</code> to any page to show the tool. Only logged-in users who can edit posts can see or use it.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'kpi_cvr' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="kpi_cvr_api_key">Anthropic API key</label></th>
					<td>
						<?php if ( $from_config ) : ?>
							<p><strong>Set in wp-config.php.</strong> To change it, edit <code>KPI_CVR_API_KEY</code> there.</p>
						<?php else : ?>
							<input type="password" id="kpi_cvr_api_key" name="kpi_cvr_api_key" class="regular-text" value="" autocomplete="off" placeholder="<?php echo $has_key ? esc_attr__( 'Saved. Leave blank to keep it.', 'kpi-cvr' ) : 'sk-ant-…'; ?>">
							<p class="description">Create one at console.anthropic.com. It stays on this server and is never sent to the browser.</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="kpi_cvr_model">Claude model</label></th>
					<td>
						<input type="text" id="kpi_cvr_model" name="kpi_cvr_model" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'kpi_cvr_model', '' ) ); ?>" placeholder="<?php echo esc_attr( KPI_CVR_DEFAULT_MODEL ); ?>">
						<p class="description">Leave blank to use <code><?php echo esc_html( KPI_CVR_DEFAULT_MODEL ); ?></code>.</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<p>Status: <?php echo $has_key ? '<strong style="color:#1e6b47">API key set, ready to use.</strong>' : '<strong style="color:#b4231a">No API key yet.</strong>'; ?></p>
	</div>
	<?php
}

function kpi_cvr_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=kpi-cvr' ) ) . '">Settings</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'kpi_cvr_action_links' );
