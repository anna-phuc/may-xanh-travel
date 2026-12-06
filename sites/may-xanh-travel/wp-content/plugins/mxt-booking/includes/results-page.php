<?php
/**
 * Trang kết quả tìm chuyến `/tim-chuyen/` (T10): shortcode `[mxt_search_results]`.
 *
 * PHP dựng khung (stepper, thanh hành trình + "Sửa tìm kiếm", tab chiều đi/về, khung lọc, skeleton) và kiểm truy
 * vấn ở server; `results.js` gọi REST `GET /mxt/v1/search` + `/fares`, lọc/sắp xếp tại chỗ không tải lại trang,
 * chọn chuyến rồi chuyển sang `/hanh-khach/?mxt_sel=<id>.<hạng>[,<id>.<hạng>]` (giá luôn tính lại ở server).
 * Không JS: `<noscript>` liệt kê chuyến với link chọn (khứ hồi 2 bước qua tham số `out`).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Đọc tham số lựa chọn chặng `<id>.<hạng>` (kiểm kiểu + định dạng).
 *
 * @param mixed $value Giá trị thô.
 * @return array{id: int, cabin: string}|null
 */
function mxt_parse_leg_selection( $value ) {
	if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{1,10})\.(eco|prem|biz)$/', $value, $m ) ) {
		return null;
	}
	return array(
		'id'    => (int) $m[1],
		'cabin' => $m[2],
	);
}

/**
 * Shortcode `[mxt_search_results]`.
 *
 * @return string
 */
function mxt_core_search_results_shortcode() {
	$parsed = mxt_search_parse( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- trang tìm chuyến công khai, chỉ đọc; input kiểm kiểu trong mxt_search_parse().
	$q      = $parsed['q'];
	$valid  = $parsed['has_input'] && ! $parsed['errors'];
	$round  = $valid && '' !== $q['return_date'];
	$out    = $round ? mxt_parse_leg_selection( mxt_input_string( $_GET, 'out', 20 ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chỉ đọc.

	$static = mxt_is_static_export();
	if ( $static ) {
		// Bản tĩnh không có REST: chỉ CSS, không JS gọi API (tránh lỗi 404 trên console).
		wp_enqueue_style( 'mxt-results' );
	} else {
		mxt_core_enqueue( 'results' );
		if ( $valid ) {
			mxt_core_localize_results( $q );
		}
	}

	$cabins = mxt_cabins();
	// Bản đầy đủ: phần chỉ dùng JS có sẵn trong bố cục (giữ chỗ, CLS – BUG-003), tắt JS thì <noscript> style ẩn đi.
	// Bản tĩnh không nạp JS nên vẫn ẩn bằng thuộc tính hidden.
	$js_hidden = $static ? ' hidden' : '';
	ob_start();
	?>
	<div class="mxt-ui mxt-results mxt-wrap" data-mxt-results<?php echo $valid ? ' data-query="' . esc_attr( wp_json_encode( mxt_results_query_json( $q ) ) ) . '"' : ''; ?><?php echo $out ? ' data-out="' . esc_attr( $out['id'] . '.' . $out['cabin'] ) . '"' : ''; ?>>
		<?php echo mxt_render_steps( 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*. ?>
		<?php if ( $static ) : ?>
			<p class="mxt-alert mxt-alert-info mxt-static-note" role="note"><?php echo mxt_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><span><?php esc_html_e( 'Bản xem tĩnh: tìm chuyến, giữ chỗ và thanh toán chỉ hoạt động ở bản WordPress đầy đủ của Mây Xanh Travel (xem README và video demo).', 'mxt' ); ?></span></p>
		<?php endif; ?>
		<div class="mxt-trip-bar">
			<div class="mxt-trip-bar-main">
				<?php if ( $valid ) : ?>
					<?php $af = mxt_airport( $q['from'] ); ?>
					<?php $at = mxt_airport( $q['to'] ); ?>
					<h1><?php echo esc_html( $q['from'] ); ?> <?php echo mxt_icon( $round ? 'arrow-left-right' : 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><span class="mxt-sr-only"><?php echo esc_html( $round ? __( 'khứ hồi', 'mxt' ) : __( 'đến', 'mxt' ) ); ?></span> <?php echo esc_html( $q['to'] ); ?></h1>
					<div class="mxt-trip-meta">
						<span><?php echo mxt_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php echo esc_html( mxt_format_date_long( $q['date'] ) ); ?><?php echo $round ? esc_html( ' – ' . mxt_format_date_long( $q['return_date'] ) ) : ''; ?></span>
						<span><?php echo mxt_icon( 'users' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php echo esc_html( Mxt_Search::passengers_label( $q['adults'], $q['children'], $q['infants'] ) . ' · ' . $cabins[ $q['cabin'] ] ); ?></span>
						<span><?php echo esc_html( $af['city'] . ' → ' . $at['city'] ); ?></span>
					</div>
				<?php else : ?>
					<h1><?php esc_html_e( 'Tìm chuyến bay', 'mxt' ); ?></h1>
				<?php endif; ?>
			</div>
			<details class="mxt-edit-search"<?php echo $valid ? '' : ' open'; ?>>
				<summary class="mxt-btn mxt-btn-outline mxt-btn-sm"><?php echo mxt_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php esc_html_e( 'Sửa tìm kiếm', 'mxt' ); ?></summary>
				<?php
				echo mxt_render_search_form( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*.
					array(
						'q'       => $parsed['has_input'] ? array_merge( $q, array( 'from' => '' !== $q['from'] ? $q['from'] : 'HAN' ) ) : array(),
						'errors'  => $parsed['errors'],
						'compact' => true,
					)
				);
				?>
			</details>
		</div>

		<?php if ( ! $parsed['has_input'] ) : ?>
			<div class="mxt-alert mxt-alert-info mxt-results-intro"><?php echo mxt_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><p><?php esc_html_e( 'Chọn điểm đi, điểm đến, ngày bay và số hành khách rồi bấm "Tìm chuyến bay". Giá hiển thị đã gồm thuế phí.', 'mxt' ); ?></p></div>
		<?php elseif ( ! $valid ) : ?>
			<div class="mxt-empty" role="alert">
				<?php echo mxt_icon( 'plane' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?>
				<h2><?php esc_html_e( 'Không tìm thấy chuyến bay', 'mxt' ); ?></h2>
				<p><?php esc_html_e( 'Thông tin tìm kiếm chưa hợp lệ:', 'mxt' ); ?></p>
				<ul class="mxt-empty-list">
					<?php foreach ( $parsed['errors'] as $message ) : ?>
						<li><?php echo esc_html( $message ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p><?php esc_html_e( 'Sửa lại trong form "Sửa tìm kiếm" phía trên.', 'mxt' ); ?></p>
			</div>
		<?php else : ?>
			<?php if ( $round ) : ?>
				<div class="mxt-leg-tabs" data-mxt-js<?php echo $js_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chuỗi cố định. ?> role="group" aria-label="<?php esc_attr_e( 'Chiều bay', 'mxt' ); ?>">
					<button type="button" id="mxt-tab-out" aria-current="step" data-leg="out"><?php echo mxt_icon( 'plane-takeoff' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><span><?php echo esc_html( sprintf( /* translators: %s: ngày dd/mm. */ __( '1. Chọn chiều đi · %s', 'mxt' ), substr( mxt_format_date( $q['date'] ), 0, 5 ) ) ); ?></span></button>
					<button type="button" id="mxt-tab-ret" data-leg="ret" disabled><?php echo mxt_icon( 'plane-landing' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><span><?php echo esc_html( sprintf( /* translators: %s: ngày dd/mm. */ __( '2. Chọn chiều về · %s', 'mxt' ), substr( mxt_format_date( $q['return_date'] ), 0, 5 ) ) ); ?></span></button>
				</div>
				<div class="mxt-picked" data-mxt-picked hidden></div>
			<?php endif; ?>
			<nav class="mxt-dstrip" aria-label="<?php esc_attr_e( 'Chọn ngày bay khác', 'mxt' ); ?>" data-mxt-dstrip data-mxt-js<?php echo $js_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chuỗi cố định. ?>><?php echo str_repeat( '<span class="mxt-dstrip-sk" aria-hidden="true"></span>', 7 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML cố định. ?></nav>
			<div class="mxt-layout mxt-layout--filters">
				<aside class="mxt-filters-col" data-mxt-js<?php echo $js_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chuỗi cố định. ?> aria-label="<?php esc_attr_e( 'Bộ lọc', 'mxt' ); ?>">
					<details class="mxt-fbox" data-mxt-fbox>
						<summary><?php echo mxt_icon( 'filter' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><span class="mxt-fbox-title"><?php esc_html_e( 'Lọc & sắp xếp', 'mxt' ); ?></span><span class="mxt-badge" data-mxt-fcount><?php esc_html_e( 'Chưa lọc', 'mxt' ); ?></span></summary>
						<div class="mxt-fbox-body" data-mxt-filters>
							<p class="mxt-muted"><?php esc_html_e( 'Đang tải bộ lọc…', 'mxt' ); ?></p>
						</div>
					</details>
				</aside>
				<section class="mxt-results-col" id="mxt-results-panel" aria-labelledby="mxt-results-h">
					<h2 class="mxt-sr-only" id="mxt-results-h"><?php esc_html_e( 'Danh sách chuyến bay', 'mxt' ); ?></h2>
					<div class="mxt-results-head" data-mxt-js<?php echo $js_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chuỗi cố định. ?>>
						<p role="status" aria-live="polite" data-mxt-status><?php esc_html_e( 'Đang tìm chuyến bay…', 'mxt' ); ?></p>
						<div class="mxt-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Sắp xếp theo', 'mxt' ); ?>">
							<label><input type="radio" name="mxt_sort" value="price_asc" checked data-mxt-sort><span><?php esc_html_e( 'Giá thấp nhất', 'mxt' ); ?></span></label>
							<label><input type="radio" name="mxt_sort" value="time_asc" data-mxt-sort><span><?php esc_html_e( 'Giờ bay sớm nhất', 'mxt' ); ?></span></label>
						</div>
					</div>
					<p class="mxt-hint mxt-price-note"><?php echo esc_html( sprintf( /* translators: 1: thuế phí, 2: % trẻ em, 3: % em bé. */ __( 'Giá mỗi người lớn đã gồm thuế phí %1$s/chiều. Trẻ em %2$s, em bé %3$s giá vé.', 'mxt' ), mxt_rule_tax_text(), mxt_rule_percent_text( 'child_percent' ), mxt_rule_percent_text( 'infant_percent' ) ) ); ?> <a href="<?php echo esc_url( mxt_page_url( 'dieu-kien-ve-hoan-huy' ) ); ?>"><?php esc_html_e( 'Điều kiện hạng vé', 'mxt' ); ?></a></p>
					<div class="mxt-list" data-mxt-list data-mxt-js<?php echo $js_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chuỗi cố định. ?> aria-busy="true">
						<?php for ( $i = 0; $i < 3; $i++ ) : ?>
							<div class="mxt-fc mxt-fc--skeleton" aria-hidden="true"><span class="mxt-skel mxt-skel-a"></span><span class="mxt-skel mxt-skel-b"></span><span class="mxt-skel mxt-skel-c"></span></div>
						<?php endfor; ?>
					</div>
					<noscript><?php echo mxt_render_results_noscript( $q, $out ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dựng bằng esc_*. ?></noscript>
				</section>
			</div>
			<?php if ( $round ) : ?>
				<div class="mxt-buybar" data-mxt-buybar hidden>
					<div class="mxt-buybar-t"><small data-mxt-buybar-label></small><strong class="mxt-price" data-mxt-buybar-total></strong></div>
					<button class="mxt-btn mxt-btn-light" type="button" disabled aria-disabled="true"><?php esc_html_e( 'Chọn chuyến về', 'mxt' ); ?></button>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'mxt_search_results', 'mxt_core_search_results_shortcode' );

/**
 * Truy vấn gửi cho results.js (ngày Y-m-d, số nguyên).
 *
 * @param array $q Truy vấn đã kiểm.
 * @return array
 */
function mxt_results_query_json( array $q ) {
	return array(
		'from'        => $q['from'],
		'to'          => $q['to'],
		'date'        => $q['date'],
		'return_date' => $q['return_date'],
		'adults'      => (int) $q['adults'],
		'children'    => (int) $q['children'],
		'infants'     => (int) $q['infants'],
		'cabin'       => $q['cabin'],
	);
}

/**
 * Dữ liệu + câu tiếng Việt cho results.js.
 *
 * @param array $q Truy vấn.
 * @return void
 */
function mxt_core_localize_results( array $q ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- giữ chữ ký chung với các hàm nhận truy vấn tìm chuyến.
	$airlines = array();
	foreach ( mxt_airlines() as $code => $airline ) {
		$airlines[ $code ] = array(
			'name' => $airline['name'],
			'logo' => mxt_airline_logo_url( $code ),
		);
	}
	$cabins = array();
	foreach ( mxt_cabins() as $code => $label ) {
		$info            = mxt_cabin_info();
		$cabins[ $code ] = array(
			'label' => $label,
			'bag'   => $info[ $code ]['bag'],
			'rules' => $info[ $code ]['rules'],
		);
	}
	$slots = array();
	foreach ( mxt_time_slots() as $code => $slot ) {
		$slots[ $code ] = $slot['label'];
	}
	wp_localize_script(
		'mxt-results',
		'mxtResults',
		array(
			'rest'     => esc_url_raw( rest_url( 'mxt/v1/' ) ),
			'paxUrl'   => mxt_page_url( 'hanh-khach' ),
			'pageUrl'  => mxt_page_url( 'tim-chuyen' ),
			'airlines' => $airlines,
			'cabins'   => $cabins,
			'slots'    => $slots,
			'minGap'   => 120,
			'i18n'     => array(
				'found'        => /* translators: %d: số chuyến bay. */ __( 'Tìm thấy %d chuyến bay', 'mxt' ),
				'foundOf'      => /* translators: 1: số chuyến đang hiển thị, 2: tổng số chuyến. */ __( 'Hiển thị %1$d trên %2$d chuyến bay', 'mxt' ),
				'loading'      => __( 'Đang tìm chuyến bay…', 'mxt' ),
				'noneTitle'    => __( 'Không tìm thấy chuyến bay', 'mxt' ),
				'noneDay'      => __( 'Không còn chuyến bay phù hợp trong ngày này. Thử chọn ngày khác ở dải ngày phía trên hoặc đổi điểm đến.', 'mxt' ),
				'noneFilter'   => __( 'Không có chuyến nào khớp bộ lọc hiện tại.', 'mxt' ),
				'clearFilters' => __( 'Xoá bộ lọc', 'mxt' ),
				'errorTitle'   => __( 'Không tải được kết quả', 'mxt' ),
				'errorNet'     => __( 'Kết nối bị gián đoạn. Vui lòng kiểm tra mạng rồi thử lại.', 'mxt' ),
				'retry'        => __( 'Thử lại', 'mxt' ),
				'filters'      => __( 'Bộ lọc', 'mxt' ),
				'noFilter'     => __( 'Chưa lọc', 'mxt' ),
				'nFilters'     => /* translators: %d: số bộ lọc đang bật. */ __( '%d bộ lọc', 'mxt' ),
				'airlines'     => __( 'Hãng bay', 'mxt' ),
				'slots'        => __( 'Khung giờ cất cánh', 'mxt' ),
				'maxPrice'     => __( 'Giá tối đa (1 người lớn)', 'mxt' ),
				'showN'        => /* translators: %d: số chuyến. */ __( 'Xem %d chuyến', 'mxt' ),
				'dong'         => /* translators: %s: số tiền đã định dạng. */ __( '%s đồng', 'mxt' ),
				'perAdult'     => __( '/người lớn', 'mxt' ),
				'from'         => __( 'từ', 'mxt' ),
				'totalN'       => /* translators: 1: số khách, 2: tổng tiền. */ __( 'Tổng %1$d khách: %2$s', 'mxt' ),
				'direct'       => __( 'Bay thẳng', 'mxt' ),
				'best'         => __( 'Giá tốt nhất', 'mxt' ),
				'choose'       => __( 'Chọn', 'mxt' ),
				'chooseCabin'  => __( 'Chọn hạng vé', 'mxt' ),
				'soldOut'      => __( 'Hết chỗ', 'mxt' ),
				'tooClose'     => __( 'Quá sát giờ hạ cánh chiều đi', 'mxt' ),
				'tooCloseS'    => __( 'Quá sát giờ', 'mxt' ),
				'flight'       => /* translators: %s: số hiệu chuyến bay. */ __( 'Chuyến %s', 'mxt' ),
				'logo'         => /* translators: %s: tên hãng bay. */ __( 'Logo %s', 'mxt' ),
				'pickedOut'    => __( 'Chiều đi:', 'mxt' ),
				'changeOut'    => __( 'Đổi chuyến đi', 'mxt' ),
				'paxN'         => /* translators: %d: số khách. */ __( '%d khách', 'mxt' ),
				'subOut'       => /* translators: %d: số khách. */ __( 'Tạm tính chiều đi · %d khách', 'mxt' ),
				'outDone'      => __( '1. Chiều đi · đã chọn', 'mxt' ),
				'outTab'       => /* translators: %s: ngày dd/mm. */ __( '1. Chọn chiều đi · %s', 'mxt' ),
				'noFare'       => __( 'Hết chỗ', 'mxt' ),
				'dayPick'      => /* translators: %s: ngày đầy đủ (giá hiển thị ngay sau). */ __( '%s, giá thấp nhất', 'mxt' ),
				'dayNone'      => /* translators: %s: ngày. */ __( '%s, không còn chuyến', 'mxt' ),
				'going'        => __( 'Đang chuyển sang bước hành khách…', 'mxt' ),
			),
		)
	);
}

/**
 * Danh sách kết quả cho trình duyệt tắt JS (trong <noscript>).
 *
 * @param array      $q   Truy vấn hợp lệ.
 * @param array|null $out Chặng đi đã chọn (khứ hồi).
 * @return string
 */
function mxt_render_results_noscript( array $q, $out ) {
	$search = new Mxt_Search( mxt_repository(), mxt_seat_service() );
	$data   = $search->search(
		array_merge(
			mxt_results_query_json( $q ),
			array(
				'airlines'   => array(),
				'time_slots' => array(),
				'max_price'  => 0,
				'sort'       => 'price_asc',
			)
		)
	);
	$round  = '' !== $q['return_date'];
	$leg    = ( $round && $out ) ? 'return_results' : 'results';
	$rows   = is_array( $data[ $leg ] ) ? $data[ $leg ] : array();
	$pax    = array(
		'adults'   => (int) $q['adults'],
		'children' => (int) $q['children'],
		'infants'  => (int) $q['infants'],
	);

	$html  = '<div class="mxt-noscript">';
	$html .= '<h2>' . esc_html( $round && $out ? __( 'Chọn chiều về', 'mxt' ) : __( 'Chọn chiều đi', 'mxt' ) ) . '</h2>';
	if ( ! $rows ) {
		$html .= '<p>' . esc_html__( 'Không tìm thấy chuyến bay', 'mxt' ) . '</p>';
	}
	$html .= '<ul>';
	foreach ( $rows as $card ) {
		$html .= '<li><strong>' . esc_html( $card['dep_time'] . ' → ' . $card['arr_time'] ) . '</strong> · ' . esc_html( $card['airline']['name'] . ' ' . $card['flight_no'] ) . '<br>';
		foreach ( $card['cabins'] as $code => $cabin ) {
			$label = $cabin['label'] . ' ' . $cabin['adult_price_label'];
			if ( $cabin['sold_out'] ) {
				$html .= '<span>' . esc_html( $label . ' – ' . $cabin['seat_label'] ) . '</span> ';
				continue;
			}
			$sel = $card['id'] . '.' . $code;
			if ( $round && ! $out ) {
				$url = mxt_search_url( $q, array( 'out' => $sel ) );
			} else {
				$value = ( $round && $out ) ? $out['id'] . '.' . $out['cabin'] . ',' . $sel : $sel;
				$url   = add_query_arg( array_merge( array( 'mxt_sel' => rawurlencode( $value ) ), $pax ), mxt_page_url( 'hanh-khach' ) );
			}
			$html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
		}
		$html .= '</li>';
	}
	return $html . '</ul></div>';
}
