<?php
/**
 * Plugin Name: Static Export Helper (local only)
 * Description: Khi scripts/static-export.sh gửi header "X-Static-Export: 1" tới site LOCAL, bỏ tham số ?ver= khỏi CSS/JS
 *              để file tĩnh có tên gọn và chạy được trên Vercel; in cấu hình + template cho form demo của bản tĩnh
 *              (wpp_static_demo_templates(), docs/static-demo-forms.md). Không làm gì ở môi trường khác hoặc request thường.
 *
 * @package wp-portfolio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Request hiện tại có phải từ script xuất tĩnh trên môi trường local không.
 *
 * @return bool
 */
function wpp_is_static_export() {
	if ( 'local' !== wp_get_environment_type() ) {
		return false;
	}
	return isset( $_SERVER['HTTP_X_STATIC_EXPORT'] ) && '1' === sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_STATIC_EXPORT'] ) );
}

/**
 * Bỏ ?ver= khỏi URL CSS/JS.
 *
 * @param string $src URL tài nguyên.
 * @return string
 */
function wpp_static_export_strip_ver( $src ) {
	return $src ? remove_query_arg( 'ver', $src ) : $src;
}

/**
 * Demo form for the static copy (docs/static-demo-forms.md): templates read by shared/static-demo/static-demo-forms.js,
 * which scripts/static-export.sh adds to the exported pages only. Sites call this while exporting, with markup
 * rendered by their own functions (already escaped there). Returns '' outside a static export.
 *
 * @param string $form   CSS selector of the form, e.g. '#xdj-contact-form'.
 * @param array  $parts  {
 *     Markup (already escaped by the site).
 *
 *     @type string $success Success box exactly as after a real submit. `{{ref}}` = demo reference (see config `ref`).
 *     @type string $summary Optional error summary box; a first <li> is used as the row template.
 *     @type string $error   Optional field error with `{{id}}` and `{{message}}`.
 * }
 * @param array  $config Rules and placement (see the JS header and the docs).
 * @return string HTML.
 */
function wpp_static_demo_templates( $form, $parts, $config = array() ) {
	if ( ! wpp_is_static_export() ) {
		return '';
	}
	$parts = wp_parse_args(
		$parts,
		array(
			'success' => '',
			'summary' => '',
			'error'   => '',
		)
	);

	$html = sprintf(
		'<template data-wpp-demo-success data-wpp-demo-form="%1$s" data-wpp-demo-config="%2$s">%3$s</template>',
		esc_attr( $form ),
		esc_attr( (string) wp_json_encode( $config ) ),
		$parts['success']
	);
	foreach ( array( 'summary', 'error' ) as $part ) {
		if ( '' !== $parts[ $part ] ) {
			$html .= sprintf( '<template data-wpp-demo-%1$s data-wpp-demo-form="%2$s">%3$s</template>', esc_attr( $part ), esc_attr( $form ), $parts[ $part ] );
		}
	}
	return $html;
}

/**
 * Site-wide settings of the demo script (strings, notice markup, what to block), from the filter
 * `wpp_static_demo_site_config` that each site hooks in its plugin. Printed in the footer of exported pages only.
 *
 * @return void
 */
function wpp_static_demo_print_site_config() {
	/**
	 * Settings of static-demo-forms.js for this site.
	 *
	 * @param array $config {
	 *     @type array  $strings    note, generic, search, cart, filter, close… (translated by the site).
	 *     @type string $noticeTpl  Notice markup with {{message}} (the site's own alert/status look).
	 *     @type array  $block      [ { sel, kind } ] forms to stop with a notice of that kind.
	 *     @type array  $allow      Selectors of forms left alone (they work on the static copy).
	 *     @type array  $live       [ { sel, kind } ] forms whose `change` runs an AJAX filter.
	 *     @type array  $links      [ { re, kind } ] links (href regex) to server-only pages.
	 * }
	 */
	$config = apply_filters( 'wpp_static_demo_site_config', array() );
	if ( ! is_array( $config ) || ! $config ) {
		return;
	}
	printf(
		'<script type="application/json" id="wpp-static-demo-site">%s</script>' . "\n",
		wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & hex-escaped, inside a non-executed script.
	);
}

if ( wpp_is_static_export() ) {
	add_action( 'wp_footer', 'wpp_static_demo_print_site_config', 5 );
	add_filter( 'style_loader_src', 'wpp_static_export_strip_ver', 99 );
	add_filter( 'script_loader_src', 'wpp_static_export_strip_ver', 99 );
	// Bản tĩnh không có REST API / oEmbed / RSD: bỏ link khai báo để không sinh link chết.
	remove_action( 'wp_head', 'rest_output_link_wp_head' );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'feed_links', 2 );
	remove_action( 'wp_head', 'feed_links_extra', 3 );
}
