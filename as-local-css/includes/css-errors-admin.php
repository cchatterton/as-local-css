<?php
/**
 * WordPress admin table for CSS scan findings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Native WordPress list table for CSS errors.
 */
class ASLC_CSS_Errors_List_Table extends WP_List_Table {
	protected $code_type = 'css';
	public const SEVERITY_GROUPS = array(
		'critical'    => 'critical',
		'error'       => 'error',
		'warning'     => 'warning',
		'information' => 'information',
	);

	public static function severity_labels() {
		return array(
			'critical'    => __( 'Critical', 'custom-css-js' ),
			'error'       => __( 'Errors', 'custom-css-js' ),
			'warning'     => __( 'Warnings', 'custom-css-js' ),
			'information' => __( 'Information', 'custom-css-js' ),
		);
	}

	public static function selected_severities() {
		$allowed = array_keys( self::SEVERITY_GROUPS );
		if ( ! isset( $_GET['aslc_filter'] ) ) {
			return $allowed;
		}

		$selected = isset( $_GET['aslc_severity'] ) ? wp_unslash( (array) $_GET['aslc_severity'] ) : array();
		return array_values( array_filter( $allowed, static function ( $severity ) use ( $selected ) {
			return in_array( $severity, $selected, true );
		} ) );
	}

	/**
	 * Configure columns and rows.
	 */
	public function prepare_items() {
		$selected = self::selected_severities();
		$groups   = array_fill_keys( array_keys( self::SEVERITY_GROUPS ), array() );
		$records  = 'js' === $this->code_type ? aslc_get_js_quality_results()['findings'] : aslc_get_css_scan_findings();
		foreach ( $records as $finding ) {
			$severity = $finding['severity'] ?? 'information';
			if ( ! isset( $groups[ $severity ] ) ) {
				$severity = 'information';
			}
			if ( in_array( self::SEVERITY_GROUPS[ $severity ], $selected, true ) ) {
				$groups[ $severity ][] = $finding;
			}
		}
		$findings = array_merge( ...array_values( $groups ) );
		$per_page = $this->get_items_per_page( 'aslc_' . $this->code_type . '_errors_per_page', 20 );

		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => count( $findings ),
				'per_page'    => $per_page,
			)
		);
		$this->items = array_slice( $findings, ( $this->get_pagenum() - 1 ) * $per_page, $per_page );
	}

	public function no_items() {
		esc_html_e( 'No findings match the selected severities.', 'custom-css-js' );
	}

	/**
	 * Return table columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'record'      => __( 'CSS record', 'custom-css-js' ),
			'id'          => __( 'ID', 'custom-css-js' ),
			'severity'    => __( 'Severity', 'custom-css-js' ),
			'section'     => __( 'Section', 'custom-css-js' ),
			'line'        => __( 'Line', 'custom-css-js' ),
			'description' => __( 'Description', 'custom-css-js' ),
			'action'      => __( 'Action', 'custom-css-js' ),
		);
		if ( 'js' === $this->code_type ) {
			$columns['record'] = __( 'JS record', 'custom-css-js' );
			unset( $columns['section'] );
		}
		return $columns;
	}

	/**
	 * Render the CSS record column.
	 *
	 * @param array $item Finding row.
	 * @return string
	 */
	public function column_record( $item ) {
		$title = get_the_title( $item['post_id'] );
		if ( '' === $title ) {
			$title = __( '(no title)', 'custom-css-js' );
		}
		return sprintf( '<strong title="%1$s">%2$s</strong>', esc_attr( $title ), esc_html( $title ) );
	}

	/**
	 * Render uncustomized columns.
	 *
	 * @param array  $item        Finding row.
	 * @param string $column_name Column key.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		if ( 'id' === $column_name ) {
			return '<code>' . (int) $item['post_id'] . '</code>';
		}
		if ( 'severity' === $column_name ) {
			return esc_html( ucfirst( $item['severity'] ) );
		}
		if ( 'section' === $column_name ) {
			return ! empty( $item['section'] ) ? '<code>' . esc_html( $item['section'] ) . '</code>' : '&mdash;';
		}
		if ( 'line' === $column_name ) {
			return $item['line'] ? (string) (int) $item['line'] : '&mdash;';
		}
		if ( 'description' === $column_name ) {
			return sprintf(
				'<span class="aslc-finding-description" title="%1$s">%2$s</span>',
				esc_attr( $item['message'] ),
				esc_html( $item['message'] )
			);
		}
		if ( 'action' === $column_name ) {
			$edit_link = get_edit_post_link( $item['post_id'], '' );
			if ( $edit_link && ! empty( $item['section'] ) ) {
				$rows = function_exists( 'aslc_get_css_breakpoint_rows' ) ? aslc_get_css_breakpoint_rows() : array();
				$hash = 'aslc-css-section-base';
				foreach ( $rows as $row ) {
					if ( $row['token'] === $item['section'] ) {
						$hash = 'aslc-css-section-' . $row['id'];
						break;
					}
				}
				$edit_link .= '#' . $hash;
			}
			return $edit_link
				? sprintf( '<a class="button button-secondary button-small aslc-edit-css" href="%s">%s</a>', esc_url( $edit_link ), esc_html__( 'Edit', 'custom-css-js' ) )
				: '&mdash;';
		}
		return '';
	}
}

/**
 * Register the CSS Errors submenu and its update-style counter.
 */
function aslc_register_css_errors_page() {
	$count      = count( aslc_get_css_scan_findings() );
	$menu_title = __( 'CSS Quality', 'custom-css-js' );
	if ( $count > 0 ) {
		$menu_title .= sprintf(
			' <span class="update-plugins count-%1$d"><span class="plugin-count">%1$d</span></span>',
			$count
		);
	}

	$hook = add_submenu_page(
		'edit.php?post_type=custom-css-js',
		__( 'CSS Quality', 'custom-css-js' ),
		$menu_title,
		'manage_options',
		'aslc-css-errors',
		'aslc_render_css_errors_page'
	);
	add_action( 'load-' . $hook, 'aslc_scan_css_errors_on_page_load' );
	add_action( 'load-' . $hook, 'aslc_add_css_errors_help' );
	add_action( 'load-' . $hook, 'aslc_add_css_errors_screen_options' );
}
add_action( 'admin_menu', 'aslc_register_css_errors_page', 21 );

function aslc_add_css_errors_screen_options() {
	add_screen_option( 'per_page', array(
		'label'   => __( 'Findings per page', 'custom-css-js' ),
		'default' => 20,
		'option'  => 'aslc_css_errors_per_page',
	) );
}

function aslc_save_css_errors_per_page( $status, $option, $value ) {
	return max( 1, min( 999, (int) $value ) );
}
add_filter( 'set_screen_option_aslc_css_errors_per_page', 'aslc_save_css_errors_per_page', 10, 3 );

/** Refresh CSS findings whenever the CSS Errors screen is opened. */
function aslc_scan_css_errors_on_page_load() {
	if ( current_user_can( 'manage_options' ) ) {
		aslc_scan_css_records();
	}
}

/** Add native contextual guidance to the CSS Errors screen. */
function aslc_add_css_errors_help() {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}

	$rules = array(
		'critical' => array(
			array( __( 'Missing or unreadable generated CSS file.', 'custom-css-js' ), __( 'A saved CSS record has a readable generated file. Re-save the record to regenerate it. If it still fails, check that WordPress can write to its uploads directory.', 'custom-css-js' ) ),
			array( __( 'Extra closing brace or unclosed opening brace.', 'custom-css-js' ), __( 'Each rule opens and closes exactly once.', 'custom-css-js' ), ".card {\n  color: navy;\n}" ),
			array( __( 'Unclosed CSS comment or quoted value.', 'custom-css-js' ), __( 'Close comments with */ and end quoted values with the same quote that opened them.', 'custom-css-js' ), "/* Badge label */\n.badge::before {\n  content: \"New\";\n}" ),
			array( __( 'Unresolved CSS breakpoint token.', 'custom-css-js' ), __( 'Use a token listed under CSS Breakpoints. For example, use %MD% only when it maps to a configured width such as 68rem.', 'custom-css-js' ) ),
		),
		'error' => array(
			array( __( 'Top-level & without a parent rule.', 'custom-css-js' ), __( 'Use & inside a parent selector, or inside a section with a configured target scope.', 'custom-css-js' ), ".card {\n  color: navy;\n  &:hover { color: teal; }\n}" ),
			array( __( 'Space after a nested class dot.', 'custom-css-js' ), __( 'Keep the dot next to the class name.', 'custom-css-js' ), ".card {\n  color: navy;\n  & .title { font-weight: 600; }\n}" ),
			array( __( 'Malformed :not(:has(...)) selector.', 'custom-css-js' ), __( 'Close the inner :has() before closing :not().', 'custom-css-js' ), ".card:not(:has(img)) { padding: 1rem; }" ),
			array( __( 'Comma used as a decimal separator.', 'custom-css-js' ), __( 'Use a period between the whole and fractional parts.', 'custom-css-js' ), ".muted { opacity: 0.5; }" ),
			array( __( 'Declaration without a selector.', 'custom-css-js' ), __( 'Put declarations inside a selector block. A section with a configured target scope already has a parent selector.', 'custom-css-js' ), ".card { padding: 1rem; }" ),
			array( __( 'Inherit mixed with other values in a shorthand.', 'custom-css-js' ), __( 'Use inherit as the entire shorthand value, or set the individual properties explicitly.', 'custom-css-js' ), ".card { margin: inherit; }" ),
			array( __( 'Parent declarations placed only after nested rules.', 'custom-css-js' ), __( 'Put the parent declarations before the first nested rule.', 'custom-css-js' ), ".card {\n  padding: 1rem;\n  &:hover { color: teal; }\n}" ),
		),
		'warning' => array(
			array( __( 'Nested selector without &.', 'custom-css-js' ), __( 'Use & to make the relationship to the parent explicit.', 'custom-css-js' ), ".card {\n  color: navy;\n  & .title { font-weight: 600; }\n}" ),
			array( __( 'Nested rule or nesting parent without a direct declaration.', 'custom-css-js' ), __( 'Keep declarations at their intended level. When a parent only groups child selectors, flatten them instead of adding a dummy declaration.', 'custom-css-js' ), ".card .title { font-weight: 600; }" ),
		),
		'information' => array(
			array( __( 'Media query in the Base section.', 'custom-css-js' ), __( 'Keep shared styles in Base. When the media condition matches a configured breakpoint, put the responsive rule in that breakpoint section without a second @media wrapper.', 'custom-css-js' ), ".grid { grid-template-columns: repeat(2, 1fr); }" ),
		),
	);

	foreach ( ASLC_CSS_Errors_List_Table::severity_labels() as $severity => $label ) {
		$content = 'critical' === $severity
			? '<p>' . esc_html__( 'Critical findings block generated-file delivery.', 'custom-css-js' ) . '</p>'
			: '';
		$content .= aslc_render_quality_help_rules( $rules[ $severity ] );
		$screen->add_help_tab( array(
			'id'      => 'aslc-css-quality-' . $severity,
			'title'   => $label,
			'content' => $content,
		) );
	}
}

/** Render rule descriptions and examples as escaped Help tab content. */
function aslc_render_quality_help_rules( array $rules ) {
	if ( ! $rules ) {
		return '<p>' . esc_html__( 'No rules are assigned to this severity.', 'custom-css-js' ) . '</p>';
	}

	$content = '<ul>';
	foreach ( $rules as $rule ) {
		$content .= '<li><strong>' . esc_html( $rule[0] ) . '</strong><p>' . esc_html( $rule[1] ) . '</p>';
		if ( isset( $rule[2] ) ) {
			$content .= '<pre><code>' . esc_html( $rule[2] ) . '</code></pre>';
		}
		$content .= '</li>';
	}
	return $content . '</ul>';
}

/**
 * Run a requested manual CSS scan.
 */
function aslc_run_manual_css_scan() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to scan CSS records.', 'custom-css-js' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'aslc_run_css_scan' );
	aslc_scan_css_records();
	wp_safe_redirect(
		add_query_arg(
			array(
				'post_type' => 'custom-css-js',
				'page'      => 'aslc-css-errors',
			),
			admin_url( 'edit.php' )
		)
	);
	exit;
}
add_action( 'admin_post_aslc_run_css_scan', 'aslc_run_manual_css_scan' );

/**
 * Render the CSS Errors screen.
 */
function aslc_render_css_errors_page() {
	aslc_render_quality_page( 'css' );
}

function aslc_render_quality_page( $type ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$is_js     = 'js' === $type;
	$results   = $is_js ? aslc_get_js_quality_results() : get_option( ASLC_CSS_SCAN_OPTION, array() );
	$findings  = $is_js ? $results['findings'] : aslc_get_css_scan_findings();
	$title     = $is_js ? __( 'JS Quality', 'custom-css-js' ) : __( 'CSS Quality', 'custom-css-js' );
	$scan      = $is_js ? __( 'Scan JS now', 'custom-css-js' ) : __( 'Scan CSS now', 'custom-css-js' );
	$action    = $is_js ? 'aslc_run_js_scan' : 'aslc_run_css_scan';
	$page_slug = $is_js ? 'aslc-js-quality' : 'aslc-css-errors';
	$counts   = array_fill_keys( array_keys( ASLC_CSS_Errors_List_Table::SEVERITY_GROUPS ), 0 );
	foreach ( $findings as $finding ) {
		$severity = $finding['severity'] ?? 'information';
		++$counts[ isset( $counts[ $severity ] ) ? $severity : 'information' ];
	}
	$table    = $is_js ? new ASLC_JS_Quality_List_Table() : new ASLC_CSS_Errors_List_Table();
	$table->prepare_items();
	$selected = ASLC_CSS_Errors_List_Table::selected_severities();
	?>
	<div class="wrap aslc-css-errors-page">
		<div class="aslc-css-errors-header">
			<h1><?php echo esc_html( $title ); ?></h1>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
				<?php wp_nonce_field( $action ); ?>
				<?php if ( $is_js ) : ?>
					<input type="hidden" name="aslc_js_findings" value="">
				<?php endif; ?>
				<?php submit_button( $scan, 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<hr class="wp-header-end">

		<div class="aslc-css-errors-summary">
			<?php if ( ! empty( $results['scanned_at'] ) ) : ?>
				<span class="description">
				<?php
				printf(
					/* translators: %s: date and time of the latest CSS scan. */
					esc_html__( 'Last scan: %s', 'custom-css-js' ),
					esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $results['scanned_at'] ) )
				);
				?>
				</span>
			<?php endif; ?>

		</div>

		<?php if ( empty( $findings ) && ( ! $is_js || ! empty( $results['scanned_at'] ) ) ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'No findings were found.', 'custom-css-js' ); ?></p></div>
		<?php endif; ?>

		<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
			<input type="hidden" name="post_type" value="custom-css-js">
			<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>">
			<input type="hidden" name="aslc_filter" value="1">
			<fieldset class="aslc-severity-filters">
				<legend class="screen-reader-text"><?php esc_html_e( 'Include findings by severity', 'custom-css-js' ); ?></legend>
				<?php foreach ( ASLC_CSS_Errors_List_Table::severity_labels() as $severity => $label ) : ?>
					<label><input type="checkbox" name="aslc_severity[]" value="<?php echo esc_attr( $severity ); ?>" <?php checked( in_array( $severity, $selected, true ) ); ?>> <?php echo esc_html( sprintf( '%s (%s)', $label, number_format_i18n( $counts[ $severity ] ) ) ); ?></label>
				<?php endforeach; ?>
				<?php submit_button( __( 'Filter', 'custom-css-js' ), 'secondary', 'submit', false ); ?>
			</fieldset>
		</form>
		<?php $table->display(); ?>

		<style>
		.aslc-severity-filters {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: .75rem;
			margin: 1rem 0;
		}
		.aslc-css-errors-header {
			display: flex;
			align-items: center;
			gap: 0.75rem;
			margin: 0.6rem 0 0;
		}
		.aslc-css-errors-header h1 {
			padding: 0;
		}
		.aslc-css-errors-header form {
			margin: 0;
		}
		.aslc-css-errors-summary {
			display: flex;
			align-items: center;
			gap: 0.6rem;
			margin: 0.45rem 0 0.8rem;
		}
		.aslc-css-errors-summary > span + span::before {
			content: "·";
			margin-right: 0.6rem;
			color: #8c8f94;
		}
		.aslc-css-errors-page .wp-list-table {
			border-radius: 8px;
			box-shadow: 0 1px 2px rgba(0, 0, 0, 0.035);
		}
		.aslc-css-errors-page .wp-list-table th,
		.aslc-css-errors-page .wp-list-table td {
			vertical-align: middle;
		}
		.aslc-css-errors-page .wp-list-table td {
			padding-top: 0.75rem;
			padding-bottom: 0.75rem;
		}
		.aslc-css-errors-page .column-id,
		.aslc-css-errors-page .column-line {
			font-variant-numeric: tabular-nums;
		}
		.aslc-css-errors-page .column-record strong {
			display: block;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
		.aslc-css-errors-page .column-id code,
		.aslc-css-errors-page .column-section code {
			white-space: nowrap;
		}
		.aslc-css-errors-page .aslc-finding-description {
			display: -webkit-box;
			overflow: hidden;
			-webkit-box-orient: vertical;
			-webkit-line-clamp: 2;
			line-clamp: 2;
			line-height: 1.45;
		}
		.aslc-css-errors-page .aslc-edit-css {
			min-width: 3.5rem;
			text-align: center;
		}
		@media screen and (min-width: 1200px) {
			.aslc-css-errors-page .wp-list-table {
				table-layout: fixed;
			}
			.aslc-css-errors-page .column-record { width: 30rem; }
			.aslc-css-errors-page .column-id { width: 4.75rem; }
			.aslc-css-errors-page .column-severity { width: 7rem; }
			.aslc-css-errors-page .column-section { width: 6rem; }
			.aslc-css-errors-page .column-line { width: 3.75rem; }
			.aslc-css-errors-page .column-action { width: 5rem; }
		}
		@media screen and (max-width: 782px) {
			.aslc-css-errors-summary {
				align-items: flex-start;
				flex-direction: column;
				gap: 0.2rem;
			}
			.aslc-css-errors-summary > span + span::before {
				display: none;
			}
			.aslc-css-errors-page .column-record strong {
				overflow: visible;
				white-space: normal;
			}
			.aslc-css-errors-page .aslc-finding-description {
				display: block;
				overflow: visible;
			}
		}
		</style>
	</div>
	<?php
}
