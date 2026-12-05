<?php
/**
 * JavaScript quality report.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ASLC_JS_Quality_List_Table extends ASLC_CSS_Errors_List_Table {
	protected $code_type = 'js';
}

function aslc_get_js_quality_results() {
	return wp_parse_args( get_option( 'aslc_js_quality_results', array() ), array( 'findings' => array(), 'scanned_at' => 0 ) );
}

function aslc_js_quality_rules() {
	return array(
		'syntax'         => array( 'error', __( 'JavaScript syntax could not be parsed.', 'custom-css-js' ), __( 'Use balanced delimiters and close strings and comments. This example parses as a complete script.', 'custom-css-js' ), "(() => {\n  const label = 'Open';\n  console.log(label);\n})();" ),
		'global'         => array( 'warning', __( 'Top-level declaration. Keep standalone declarations inside the wrapper.', 'custom-css-js' ), __( 'Keep names used by one record inside its wrapper so other records can use the same names independently.', 'custom-css-js' ), "(() => {\n  const button = document.querySelector('.menu-toggle');\n  if (button) button.hidden = false;\n})();" ),
		'wrapper'        => array( 'warning', __( 'Standalone code should use an immediately invoked arrow function.', 'custom-css-js' ), __( 'Use one immediately invoked arrow function around standalone code.', 'custom-css-js' ), "(() => {\n  console.log('Menu script ready');\n})();" ),
		'dom_ready'      => array( 'warning', __( 'A deferred or async record listens for DOMContentLoaded without checking document.readyState.', 'custom-css-js' ), __( 'Run initialization immediately when the document is ready. Otherwise listen once for DOMContentLoaded.', 'custom-css-js' ), "(() => {\n  function init() {\n    const button = document.querySelector('.menu-toggle');\n    if (button) button.hidden = false;\n  }\n\n  if (document.readyState === 'loading') {\n    document.addEventListener('DOMContentLoaded', init, { once: true });\n  } else {\n    init();\n  }\n})();" ),
		'legacy_wrapper' => array( 'information', __( 'This record uses a function expression wrapper. New records use an arrow function wrapper.', 'custom-css-js' ), __( 'Prefer the arrow wrapper for new standalone records. Keep the function wrapper when its own this or arguments binding matters.', 'custom-css-js' ), "(() => {\n  console.log('Ready');\n})();" ),
	);
}

function aslc_register_js_quality_page() {
	$count = count( aslc_get_js_quality_results()['findings'] );
	$title = __( 'JS Quality', 'custom-css-js' );
	if ( $count ) {
		$title .= sprintf( ' <span class="update-plugins count-%1$d"><span class="plugin-count">%1$d</span></span>', $count );
	}
	$hook = add_submenu_page( 'edit.php?post_type=custom-css-js', __( 'JS Quality', 'custom-css-js' ), $title, 'manage_options', 'aslc-js-quality', 'aslc_render_js_quality_page' );
	if ( $hook ) {
		add_action( 'load-' . $hook, 'aslc_load_js_quality_page' );
	}
}
add_action( 'admin_menu', 'aslc_register_js_quality_page', 19 );
add_filter( 'set_screen_option_aslc_js_errors_per_page', 'aslc_save_css_errors_per_page', 10, 3 );

function aslc_load_js_quality_page() {
	add_screen_option( 'per_page', array(
		'label' => __( 'Findings per page', 'custom-css-js' ),
		'default' => 20,
		'option' => 'aslc_js_errors_per_page',
	) );
	$screen = get_current_screen();
	foreach ( ASLC_JS_Quality_List_Table::severity_labels() as $severity => $label ) {
		$rules = array_filter( aslc_js_quality_rules(), static function ( $rule ) use ( $severity ) {
			return $severity === $rule[0];
		} );
		$content = aslc_render_quality_help_rules( array_map( static function ( $rule ) {
			return array_slice( $rule, 1 );
		}, $rules ) );
		$screen->add_help_tab( array( 'id' => 'aslc-js-quality-' . $severity, 'title' => $label, 'content' => $content ) );
	}
	add_action( 'admin_enqueue_scripts', 'aslc_enqueue_js_quality_assets' );
}

function aslc_js_quality_records() {
	$records = array();
	foreach ( aslc_transfer_posts() as $post ) {
		$options = (array) get_post_meta( $post->ID, 'options', true );
		if ( 'js' === ( $options['language'] ?? '' ) && current_user_can( 'edit_post', $post->ID ) ) {
			$records[ $post->ID ] = array(
				'id'     => $post->ID,
				'source' => $post->post_content,
				'timing' => aslc_js_timing( $options['timing'] ?? '' ),
			);
		}
	}
	return $records;
}

function aslc_enqueue_js_quality_assets() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_enqueue_script( 'aslc-acorn', ASLC_PLUGIN_URL . 'assets/acorn/dist/acorn.js', array(), '8.19.0', true );
	wp_enqueue_script( 'aslc-js-quality', ASLC_PLUGIN_URL . 'assets/aslc-js-quality.js', array( 'aslc-acorn' ), ASLC_VERSION, true );
	wp_localize_script( 'aslc-js-quality', 'aslcJsQuality', array(
		'records' => array_values( aslc_js_quality_records() ),
		'failure' => __( 'The JavaScript scan could not run.', 'custom-css-js' ),
	) );
}

function aslc_render_js_quality_page() {
	aslc_render_quality_page( 'js' );
}

function aslc_run_manual_js_scan() {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( esc_html__( 'You are not allowed to scan JS records.', 'custom-css-js' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'aslc_run_js_scan' );
	$json = $_POST['aslc_js_findings'] ?? '';
	$rows = is_string( $json ) ? json_decode( wp_unslash( $json ), true ) : null;
	if ( ! is_array( $rows ) ) {
		wp_die( esc_html__( 'The JavaScript scan did not return results.', 'custom-css-js' ), '', array( 'back_link' => true ) );
	}

	$records = aslc_js_quality_records();
	$rules = aslc_js_quality_rules();
	$findings = array();
	foreach ( $rows as $row ) {
		$id = $row['id'] ?? null;
		$rule = $row['rule'] ?? null;
		if ( ! is_int( $id ) || ! isset( $records[ $id ] ) || ! is_string( $rule ) || ! isset( $rules[ $rule ] ) ) {
			continue;
		}
		$message = $rules[ $rule ][1];
		if ( 'syntax' === $rule && is_string( $row['detail'] ?? null ) ) {
			$message .= ' ' . sanitize_text_field( $row['detail'] );
		}
		$findings[ $id . ':' . $rule ] = array(
			'post_id'  => $id,
			'severity' => $rules[ $rule ][0],
			'line'     => absint( $row['line'] ?? 0 ),
			'message'  => $message,
		);
	}
	update_option( 'aslc_js_quality_results', array( 'findings' => array_values( $findings ), 'scanned_at' => time() ), false );
	wp_safe_redirect( add_query_arg( array( 'post_type' => 'custom-css-js', 'page' => 'aslc-js-quality' ), admin_url( 'edit.php' ) ) );
	exit;
}
add_action( 'admin_post_aslc_run_js_scan', 'aslc_run_manual_js_scan' );
