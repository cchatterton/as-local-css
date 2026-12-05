<?php
/**
 * JavaScript delivery settings and generated bundles.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function aslc_js_timing_choices() {
	return array(
		'normal' => __( 'Normal', 'custom-css-js' ),
		'defer'  => __( 'Defer', 'custom-css-js' ),
		'async'  => __( 'Async', 'custom-css-js' ),
	);
}

function aslc_js_timing( $value ) {
	return in_array( $value, array( 'normal', 'defer', 'async' ), true ) ? $value : 'normal';
}

function aslc_register_js_delivery_page() {
	add_submenu_page( 'edit.php?post_type=custom-css-js', __( 'JS Delivery', 'custom-css-js' ), __( 'JS Delivery', 'custom-css-js' ), 'manage_options', 'aslc-js-delivery', 'aslc_render_js_delivery_page' );
}
add_action( 'admin_menu', 'aslc_register_js_delivery_page', 18 );

function aslc_js_delivery_url() {
	return add_query_arg( array( 'post_type' => 'custom-css-js', 'page' => 'aslc-js-delivery' ), admin_url( 'edit.php' ) );
}

function aslc_render_js_delivery_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$mode = get_option( 'aslc_js_delivery_mode', 'inline' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'JS Delivery', 'custom-css-js' ); ?></h1>
		<?php if ( isset( $_GET['updated'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'JS delivery settings saved.', 'custom-css-js' ); ?></p></div>
		<?php endif; ?>
		<?php if ( 'file' === $mode && get_option( 'aslc_js_inline_groups', array() ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Some groups still use their original delivery because they contain scripts that could not be combined.', 'custom-css-js' ); ?></p></div>
		<?php endif; ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="aslc_save_js_delivery">
			<?php wp_nonce_field( 'aslc_save_js_delivery' ); ?>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'JS delivery mode', 'custom-css-js' ); ?></legend>
				<p><label><input type="radio" name="mode" value="inline" <?php checked( 'inline', $mode ); ?>> <?php esc_html_e( 'Run inline (legacy)', 'custom-css-js' ); ?></label></p>
				<p><label><input type="radio" name="mode" value="file" <?php checked( 'file', $mode ); ?>> <?php esc_html_e( 'Run as combined files', 'custom-css-js' ); ?></label></p>
			</fieldset>
			<?php submit_button( __( 'Save JS Delivery', 'custom-css-js' ) ); ?>
		</form>
	</div>
	<?php
}

function aslc_save_js_delivery() {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( esc_html__( 'You cannot change JS delivery settings.', 'custom-css-js' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'aslc_save_js_delivery' );
	$mode = 'file' === ( $_POST['mode'] ?? '' ) ? 'file' : 'inline';
	update_option( 'aslc_js_delivery_mode', $mode, false );
	aslc_rebuild_js_delivery( get_option( 'custom-css-js-tree', array() ) );
	wp_safe_redirect( add_query_arg( 'updated', '1', aslc_js_delivery_url() ) );
	exit;
}
add_action( 'admin_post_aslc_save_js_delivery', 'aslc_save_js_delivery' );

function aslc_rebuild_js_delivery( $tree ) {
	if ( 'file' !== get_option( 'aslc_js_delivery_mode', 'inline' ) ) {
		return;
	}
	$bundles = array();
	$fallbacks = array();
	foreach ( (array) $tree as $branch => $priorities ) {
		if ( ! preg_match( '/^(frontend|admin|login)-js-(header|footer)-internal$/D', $branch ) ) {
			continue;
		}
		$files = aslc_build_js_delivery_group( $priorities );
		if ( false === $files ) {
			$fallbacks[] = $branch;
		} else {
			$bundles[ $branch ] = $files;
		}
	}
	update_option( 'aslc_js_delivery_bundles', $bundles, false );
	update_option( 'aslc_js_inline_groups', $fallbacks, false );
}

function aslc_build_js_delivery_group( $priorities ) {
	aslc_sort_css_priority_groups( $priorities );
	$sources = array();
	foreach ( $priorities as $files ) {
		foreach ( $files as $file ) {
			if ( ! preg_match( '/^(\d+)\.js$/D', $file, $matches ) ) {
				return false;
			}
			$post = get_post( (int) $matches[1] );
			if ( ! $post || 'custom-css-js' !== $post->post_type || 'publish' !== $post->post_status
				|| preg_match( '~</?script\b|^\xEF\xBB\xBF~i', $post->post_content ) ) {
				return false;
			}
			$options = (array) get_post_meta( $post->ID, 'options', true );
			$timing = aslc_js_timing( $options['timing'] ?? '' );
			$sources[ $timing ][] = $post->post_content;
		}
	}
	$bundles = array();
	foreach ( $sources as $timing => $records ) {
		$code = implode( "\n;\n", $records ) . "\n";
		$file = aslc_write_js_delivery_bundle( $code );
		if ( false === $file ) {
			return false;
		}
		$bundles[ $timing ] = $file;
	}
	return $bundles;
}

function aslc_write_js_delivery_bundle( $code ) {
	if ( ! wp_mkdir_p( CCJ_UPLOAD_DIR ) ) {
		return false;
	}
	$file = 'as-local-js-' . hash( 'sha256', $code ) . '.js';
	$path = trailingslashit( CCJ_UPLOAD_DIR ) . $file;
	if ( is_file( $path ) ) {
		return $file;
	}
	$temp = tempnam( CCJ_UPLOAD_DIR, '.aslc-js-' );
	if ( false === $temp ) {
		return false;
	}
	if ( strlen( $code ) !== file_put_contents( $temp, $code ) || ! rename( $temp, $path ) ) {
		unlink( $temp );
		return false;
	}
	chmod( $path, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
	return $file;
}

function aslc_print_js_delivery( $branch ) {
	if ( ! preg_match( '/^(frontend|admin|login)-js-(header|footer)-internal$/D', $branch )
		|| 'file' !== get_option( 'aslc_js_delivery_mode', 'inline' ) ) {
		return false;
	}
	$bundles = get_option( 'aslc_js_delivery_bundles', array() );
	$group = $bundles[ $branch ] ?? array();
	if ( ! $group ) {
		return false;
	}
	foreach ( $group as $file ) {
		if ( ! preg_match( '/^as-local-js-[a-f0-9]{64}\.js$/D', $file ) || ! is_readable( trailingslashit( CCJ_UPLOAD_DIR ) . $file ) ) {
			return false;
		}
	}
	foreach ( aslc_js_timing_choices() as $timing => $label ) {
		if ( isset( $group[ $timing ] ) ) {
			wp_print_script_tag( array(
				'src' => trailingslashit( CCJ_UPLOAD_URL ) . $group[ $timing ],
			) + ( 'normal' === $timing ? array() : array( $timing => true ) ) );
		}
	}
	return true;
}
