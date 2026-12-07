<?php
/**
 * Form tìm chuyến (T09): shortcode `[mxt_search_form]` + block `mxt/search-form`.
 *
 * Hoạt động không cần JS (select sân bay thường, ô số khách dạng number, ngày gõ dd/mm/yyyy, gửi GET tới
 * `/tim-chuyen/`); JS (`search-form.js` + `datepicker.js`) nâng cấp thành combobox gợi ý, bộ đếm khách, lịch chọn
 * ngày và kiểm lỗi tại chỗ. Server luôn kiểm lại bằng `mxt_search_parse()` (cùng luật với REST).
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Đọc + kiểm truy vấn tìm chuyến từ mảng input (thường là $_GET). Kiểm kiểu trước khi sanitize (RV-201).
 *
 * @param array $src Mảng input (chưa unslash).
 * @return array{q: array, errors: array<string,string>, has_input: bool}
 */
function mxt_search_parse( array $src ) {
	$airports = mxt_airports();
	$cabins   = mxt_cabins();
	$today    = mxt_today();
	$max      = mxt_add_days( $today, MXT_SEARCH_MAX_DAYS_AHEAD );
	$errors   = array();

	$has_input = isset( $src['from'] ) || isset( $src['to'] ) || isset( $src['date'] );

	$trip_raw = mxt_input_string( $src, 'trip', 10 );
	$from     = strtoupper( mxt_input_string( $src, 'from', 3 ) );
	$to       = strtoupper( mxt_input_string( $src, 'to', 3 ) );
	$date_raw = mxt_input_string( $src, 'date', 10 );
	$ret_raw  = mxt_input_string( $src, 'return_date', 10 );
	$cabin    = mxt_input_string( $src, 'cabin', 4 );
	$date     = mxt_parse_user_date( $date_raw );
	$ret      = mxt_parse_user_date( $ret_raw );

	if ( 'oneway' === $trip_raw || 'return' === $trip_raw ) {
		$trip = $trip_raw;
	} else {
		$trip = ( '' !== $ret_raw ) ? 'return' : 'oneway';
	}
	$cabin = isset( $cabins[ $cabin ] ) ? $cabin : 'eco';

	$pax = array();
	foreach ( array(
		'adults'   => 1,
		'children' => 0,
		'infants'  => 0,
	) as $key => $default ) {
		$raw = mxt_input_string( $src, $key, 3 );
		if ( '' === $raw ) {
			$pax[ $key ] = $default;
		} elseif ( 1 === preg_match( '/^\d{1,2}$/', $raw ) ) {
			$pax[ $key ] = (int) $raw;
		} else {
			$pax[ $key ]   = $default;
			$errors['pax'] = mxt_error_message( 'pax_negative' );
		}
	}

	if ( $has_input ) {
		if ( ! isset( $airports[ $from ] ) ) {
			$errors['from'] = __( 'Vui lòng chọn điểm đi.', 'mxt' );
		}
		if ( ! isset( $airports[ $to ] ) ) {
			$errors['to'] = __( 'Vui lòng chọn điểm đến.', 'mxt' );
		} elseif ( $from === $to ) {
			$errors['to'] = __( 'Điểm đến phải khác điểm đi.', 'mxt' );
		}
		if ( '' === $date_raw ) {
			$errors['date'] = __( 'Vui lòng chọn ngày đi.', 'mxt' );
		} elseif ( '' === $date ) {
			$errors['date'] = __( 'Ngày theo dạng dd/mm/yyyy, ví dụ 15/12/2026.', 'mxt' );
		} elseif ( $date < $today ) {
			$errors['date'] = __( 'Không thể chọn ngày trong quá khứ.', 'mxt' );
		} elseif ( $date > $max ) {
			$errors['date'] = __( 'Chỉ tìm được chuyến bay trong vòng 365 ngày tới.', 'mxt' );
		}
		if ( 'return' === $trip ) {
			if ( '' === $ret_raw ) {
				$errors['return_date'] = __( 'Vui lòng chọn ngày về hoặc chuyển sang Một chiều.', 'mxt' );
			} elseif ( '' === $ret ) {
				$errors['return_date'] = __( 'Ngày theo dạng dd/mm/yyyy, ví dụ 15/12/2026.', 'mxt' );
			} elseif ( '' !== $date && $ret < $date ) {
				$errors['return_date'] = __( 'Ngày về không được trước ngày đi.', 'mxt' );
			} elseif ( $ret > $max ) {
				$errors['return_date'] = __( 'Chỉ tìm được chuyến bay trong vòng 365 ngày tới.', 'mxt' );
			}
		}
		if ( ! isset( $errors['pax'] ) ) {
			$pax_errors = Mxt_Pricing::validate_passengers( $pax['adults'], $pax['children'], $pax['infants'] );
			if ( $pax_errors ) {
				$errors['pax'] = mxt_error_message( $pax_errors[0] );
			}
		}
	}

	return array(
		'q'         => array(
			'trip'        => $trip,
			'from'        => isset( $airports[ $from ] ) ? $from : '',
			'to'          => isset( $airports[ $to ] ) ? $to : '',
			'date'        => $date,
			'return_date' => 'return' === $trip ? $ret : '',
			'date_raw'    => $date_raw,
			'ret_raw'     => $ret_raw,
			'adults'      => min( 99, $pax['adults'] ),
			'children'    => min( 99, $pax['children'] ),
			'infants'     => min( 99, $pax['infants'] ),
			'cabin'       => $cabin,
		),
		'errors'    => $errors,
		'has_input' => $has_input,
	);
}

/**
 * URL trang kết quả cho một truy vấn hợp lệ (ngày dạng Y-m-d).
 *
 * @param array $q     Truy vấn (khóa như mxt_search_parse()['q']).
 * @param array $extra Tham số thêm.
 * @return string
 */
function mxt_search_url( array $q, array $extra = array() ) {
	$args = array(
		'trip'     => ! empty( $q['return_date'] ) ? 'return' : 'oneway',
		'from'     => $q['from'],
		'to'       => $q['to'],
		'date'     => $q['date'],
		'adults'   => (int) $q['adults'],
		'children' => (int) $q['children'],
		'infants'  => (int) $q['infants'],
		'cabin'    => $q['cabin'],
	);
	if ( ! empty( $q['return_date'] ) ) {
		$args['return_date'] = $q['return_date'];
	}
	return add_query_arg( array_map( 'rawurlencode', array_merge( $args, $extra ) ), mxt_page_url( 'tim-chuyen' ) );
}

/**
 * Nhãn ngắn số khách.
 *
 * @param array $q Truy vấn.
 * @return array{long: string, short: string}
 */
function mxt_search_pax_labels( array $q ) {
	$cabins = mxt_cabins();
	$cabin  = isset( $cabins[ $q['cabin'] ] ) ? $cabins[ $q['cabin'] ] : '';
	$total  = (int) $q['adults'] + (int) $q['children'] + (int) $q['infants'];
	return array(
		'long'  => Mxt_Search::passengers_label( (int) $q['adults'], (int) $q['children'], (int) $q['infants'] ) . ' · ' . $cabin,
		/* translators: %d: tổng số khách. */
		'short' => sprintf( __( '%d khách', 'mxt' ), $total ),
	);
}

/**
 * HTML form tìm chuyến.
 *
 * @param array $args {q, errors, compact, note, button} – note/button: chữ ghi chú giá và nút gửi (rỗng = mặc định).
 * @return string
 */
function mxt_render_search_form( array $args = array() ) {
	static $instance = 0;
	++$instance;
	$id      = 'mxt-sf' . $instance;
	$compact = ! empty( $args['compact'] );
	$note    = isset( $args['note'] ) && is_string( $args['note'] ) && '' !== trim( $args['note'] ) ? $args['note'] : __( 'Giá hiển thị đã gồm thuế phí', 'mxt' );
	$button  = isset( $args['button'] ) && is_string( $args['button'] ) && '' !== trim( $args['button'] ) ? $args['button'] : __( 'Tìm chuyến bay', 'mxt' );
	$errors  = isset( $args['errors'] ) && is_array( $args['errors'] ) ? $args['errors'] : array();
	$q       = wp_parse_args(
		isset( $args['q'] ) && is_array( $args['q'] ) ? $args['q'] : array(),
		array(
			'trip'        => 'return',
			'from'        => 'HAN',
			'to'          => '',
			'date'        => '',
			'return_date' => '',
			'date_raw'    => '',
			'ret_raw'     => '',
			'adults'      => 1,
			'children'    => 0,
			'infants'     => 0,
			'cabin'       => 'eco',
		)
	);

	mxt_core_enqueue( 'search' );

	$date_val  = '' !== $q['date'] ? mxt_format_date( $q['date'] ) : $q['date_raw'];
	$ret_val   = '' !== $q['return_date'] ? mxt_format_date( $q['return_date'] ) : $q['ret_raw'];
	$labels    = mxt_search_pax_labels( $q );
	$err_attr  = static function ( $field ) use ( $errors, $id ) {
		return isset( $errors[ $field ] ) ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id . '-' . $field . '-err' ) . '"' : '';
	};
	$err_msg   = static function ( $field ) use ( $errors, $id ) {
		$text = isset( $errors[ $field ] ) ? $errors[ $field ] : '';
		return '<p class="mxt-error-msg" id="' . esc_attr( $id . '-' . $field . '-err' ) . '"' . ( '' === $text ? ' hidden' : '' ) . '>' . mxt_icon( 'alert' ) . '<span>' . esc_html( $text ) . '</span></p>';
	};
	$field_cls = static function ( $field, $base ) use ( $errors ) {
		return $base . ( isset( $errors[ $field ] ) ? ' has-error' : '' );
	};

	ob_start();
	?>
	<form class="mxt-ui mxt-sf<?php echo $compact ? ' mxt-sf--compact' : ''; ?><?php echo 'oneway' === $q['trip'] ? ' is-oneway' : ''; ?>" action="<?php echo esc_url( mxt_page_url( 'tim-chuyen' ) ); ?>" method="get" role="search" aria-label="<?php esc_attr_e( 'Tìm chuyến bay', 'mxt' ); ?>" novalidate data-mxt-search>
		<div class="mxt-sf-top">
			<div class="mxt-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Loại hành trình', 'mxt' ); ?>">
				<label><input type="radio" name="trip" value="oneway"<?php checked( 'oneway', $q['trip'] ); ?>><span><?php esc_html_e( 'Một chiều', 'mxt' ); ?></span></label>
				<label><input type="radio" name="trip" value="return"<?php checked( 'return', $q['trip'] ); ?>><span><?php esc_html_e( 'Khứ hồi', 'mxt' ); ?></span></label>
			</div>
			<p class="mxt-sf-note mxt-sf-note-top"><?php echo esc_html( $note ); ?></p>
		</div>
		<div class="mxt-sf-grid">
			<div class="mxt-sf-route">
				<?php
				foreach ( array(
					'from' => array( __( 'Điểm đi', 'mxt' ), 'plane-takeoff', __( 'Chọn điểm đi', 'mxt' ) ),
					'to'   => array( __( 'Điểm đến', 'mxt' ), 'plane-landing', __( 'Chọn thành phố', 'mxt' ) ),
				) as $field => $meta ) :
					?>
					<div class="<?php echo esc_attr( $field_cls( $field, 'mxt-field mxt-fr mxt-ac' ) ); ?>">
						<label for="<?php echo esc_attr( $id . '-' . $field ); ?>"><?php echo esc_html( $meta[0] ); ?></label>
						<div class="mxt-input-ic"><?php echo mxt_icon( $meta[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh đã escape trong mxt_icon(). ?>
							<select class="mxt-input" id="<?php echo esc_attr( $id . '-' . $field ); ?>" name="<?php echo esc_attr( $field ); ?>" data-mxt-fc="off" data-mxt-airport="<?php echo esc_attr( $field ); ?>" data-placeholder="<?php echo esc_attr( $meta[2] ); ?>"<?php echo $err_attr( $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- thuộc tính đã escape. ?>>
								<option value=""><?php echo esc_html( $meta[2] ); ?></option>
								<?php foreach ( mxt_airports() as $code => $airport ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" data-city="<?php echo esc_attr( $airport['city'] ); ?>"<?php selected( $code, $q[ $field ] ); ?>><?php echo esc_html( $airport['city'] . ' (' . $code . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<?php echo $err_msg( $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape trong closure. ?>
					</div>
					<?php if ( 'from' === $field ) : ?>
						<button class="mxt-sf-swap" type="button" aria-label="<?php esc_attr_e( 'Đổi chiều điểm đi và điểm đến', 'mxt' ); ?>" hidden><?php echo mxt_icon( 'arrow-left-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?></button>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<div class="<?php echo esc_attr( $field_cls( 'date', 'mxt-field mxt-fr mxt-sf-dep' ) ); ?>">
				<label for="<?php echo esc_attr( $id . '-dep' ); ?>"><?php esc_html_e( 'Ngày đi', 'mxt' ); ?></label>
				<div class="mxt-input-ic"><?php echo mxt_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?>
					<input class="mxt-input" id="<?php echo esc_attr( $id . '-dep' ); ?>" name="date" data-mxt-date="dep" inputmode="numeric" autocomplete="off" maxlength="10" pattern="\d{2}/\d{2}/\d{4}" placeholder="dd/mm/yyyy" value="<?php echo esc_attr( $date_val ); ?>"<?php echo $err_attr( 'date' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- thuộc tính đã escape. ?>>
				</div>
				<?php echo $err_msg( 'date' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
			</div>
			<div class="<?php echo esc_attr( $field_cls( 'return_date', 'mxt-field mxt-fr mxt-sf-ret' ) ); ?>">
				<label for="<?php echo esc_attr( $id . '-ret' ); ?>"><?php esc_html_e( 'Ngày về', 'mxt' ); ?></label>
				<div class="mxt-input-ic"><?php echo mxt_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?>
					<input class="mxt-input" id="<?php echo esc_attr( $id . '-ret' ); ?>" name="return_date" data-mxt-date="ret" inputmode="numeric" autocomplete="off" maxlength="10" pattern="\d{2}/\d{2}/\d{4}" placeholder="dd/mm/yyyy" value="<?php echo esc_attr( $ret_val ); ?>"<?php echo $err_attr( 'return_date' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- thuộc tính đã escape. ?>>
				</div>
				<button class="mxt-add-ret" type="button" hidden><?php echo mxt_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php esc_html_e( 'Thêm ngày về', 'mxt' ); ?></button>
				<?php echo $err_msg( 'return_date' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
			</div>
			<div class="<?php echo esc_attr( $field_cls( 'pax', 'mxt-field mxt-fr mxt-sf-pax' ) ); ?>">
				<span class="mxt-lbl" id="<?php echo esc_attr( $id . '-pax-l' ); ?>"><?php esc_html_e( 'Hành khách', 'mxt' ); ?></span>
				<details class="mxt-pax"<?php echo isset( $errors['pax'] ) ? ' open' : ''; ?>>
					<summary aria-describedby="<?php echo esc_attr( $id . '-pax-l' ); ?>" title="<?php echo esc_attr( $labels['long'] ); ?>"><?php echo mxt_icon( 'users' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><span class="mxt-pax-l" data-mxt-pax-long><?php echo esc_html( $labels['long'] ); ?></span><span class="mxt-pax-s" data-mxt-pax-short><?php echo esc_html( $labels['short'] ); ?></span><?php echo mxt_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?></summary>
					<div class="mxt-pax-pop">
						<?php
						$rows = array(
							'adults'   => array( __( 'Người lớn', 'mxt' ), __( 'Từ 12 tuổi', 'mxt' ), 1, __( 'người lớn', 'mxt' ) ),
							/* translators: %s: phần trăm giá, vd 75%. */
							'children' => array( __( 'Trẻ em', 'mxt' ), sprintf( __( 'Từ 2 đến dưới 12 tuổi (giá %s)', 'mxt' ), mxt_rule_percent_text( 'child_percent' ) ), 0, __( 'trẻ em', 'mxt' ) ),
							/* translators: %s: phần trăm giá, vd 10%. */
							'infants'  => array( __( 'Em bé', 'mxt' ), sprintf( __( 'Dưới 2 tuổi (giá %s, ngồi cùng người lớn)', 'mxt' ), mxt_rule_percent_text( 'infant_percent' ) ), 0, __( 'em bé', 'mxt' ) ),
						);
						foreach ( $rows as $key => $row ) :
							$input_id = $id . '-' . $key;
							?>
							<div class="mxt-pax-row">
								<label for="<?php echo esc_attr( $input_id ); ?>"><strong><?php echo esc_html( $row[0] ); ?></strong><small><?php echo esc_html( $row[1] ); ?></small></label>
								<div class="mxt-stepper">
									<?php /* translators: %s: loại khách (người lớn/trẻ em/em bé). */ ?>
									<button type="button" data-step="-1" aria-label="<?php echo esc_attr( sprintf( __( 'Giảm số %s', 'mxt' ), $row[3] ) ); ?>" aria-controls="<?php echo esc_attr( $input_id ); ?>" hidden><?php echo mxt_icon( 'minus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?></button>
									<input class="mxt-input mxt-num" type="number" id="<?php echo esc_attr( $input_id ); ?>" name="<?php echo esc_attr( $key ); ?>" min="<?php echo esc_attr( (string) $row[2] ); ?>" max="<?php echo esc_attr( (string) Mxt_Pricing::rule( 'max_pax' ) ); ?>" step="1" inputmode="numeric" value="<?php echo esc_attr( (string) $q[ $key ] ); ?>" data-mxt-pax="<?php echo esc_attr( $key ); ?>">
									<?php /* translators: %s: loại khách. */ ?>
									<button type="button" data-step="1" aria-label="<?php echo esc_attr( sprintf( __( 'Tăng số %s', 'mxt' ), $row[3] ) ); ?>" aria-controls="<?php echo esc_attr( $input_id ); ?>" hidden><?php echo mxt_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?></button>
								</div>
							</div>
						<?php endforeach; ?>
						<div class="mxt-pax-row mxt-pax-cabin">
							<label for="<?php echo esc_attr( $id . '-cabin' ); ?>"><strong><?php esc_html_e( 'Hạng ghế', 'mxt' ); ?></strong></label>
							<select class="mxt-input" id="<?php echo esc_attr( $id . '-cabin' ); ?>" name="cabin" data-mxt-cabin>
								<?php foreach ( mxt_cabins() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>"<?php selected( $code, $q['cabin'] ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<p class="mxt-hint"><?php /* translators: %d: số khách tối đa. */ echo esc_html( sprintf( __( 'Tối đa %d khách; em bé không nhiều hơn người lớn.', 'mxt' ), Mxt_Pricing::rule( 'max_pax' ) ) ); ?></p>
						<button type="button" class="mxt-btn mxt-btn-light mxt-btn-sm mxt-pax-done" hidden><?php esc_html_e( 'Xong', 'mxt' ); ?></button>
					</div>
				</details>
				<?php echo $err_msg( 'pax' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- đã escape. ?>
			</div>
			<div class="mxt-sf-submit">
				<button class="mxt-btn mxt-btn-cta" type="submit"><?php echo mxt_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG tĩnh. ?><?php echo esc_html( $button ); ?></button>
			</div>
		</div>
		<p class="mxt-sf-note mxt-sf-note-bot"><?php echo esc_html( $note ); ?></p>
	</form>
	<?php
	return (string) ob_get_clean();
}

/**
 * Shortcode `[mxt_search_form compact="0|1"]`. Giá trị mặc định lấy từ URL nếu có (để giữ lựa chọn khi quay lại).
 *
 * @param array|string $atts Thuộc tính.
 * @return string
 */
function mxt_core_search_form_shortcode( $atts = array() ) {
	$atts   = shortcode_atts(
		array(
			'compact' => '0',
			'note'    => '',
			'button'  => '',
		),
		is_array( $atts ) ? $atts : array(),
		'mxt_search_form'
	);
	$parsed = mxt_search_parse( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- form GET công khai, chỉ đọc; giá trị kiểm kiểu trong mxt_search_parse().
	$q      = $parsed['has_input'] ? $parsed['q'] : array();
	if ( $parsed['has_input'] && '' === $q['from'] ) {
		$q['from'] = 'HAN';
	}
	return mxt_render_search_form(
		array(
			'q'       => $q,
			'compact' => in_array( (string) $atts['compact'], array( '1', 'true', 'yes' ), true ),
			'note'    => html_entity_decode( (string) $atts['note'], ENT_QUOTES, 'UTF-8' ),
			'button'  => html_entity_decode( (string) $atts['button'], ENT_QUOTES, 'UTF-8' ),
		)
	);
}
add_shortcode( 'mxt_search_form', 'mxt_core_search_form_shortcode' );

// Khối `mxt/search-form`: blocks/search-form/block.json + mxt_block_render_search_form() (includes/blocks.php).

