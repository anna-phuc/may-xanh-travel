<?php
/**
 * Template vé điện tử PDF (Dompdf) – theo design/wireframes/ticket-pdf.html.
 * Chỉ bảng, viền, màu phẳng (Dompdf không hỗ trợ flex/grid); font DejaVu Sans đủ dấu tiếng Việt; A4.
 *
 * Biến: $mxt_ticket (Mxt_Ticket_Pdf::view_data()). Mọi chuỗi được escape tại đây.
 *
 * @package Mxt_Booking
 */

defined( 'ABSPATH' ) || exit;

// $mxt_ticket (array) do Mxt_Ticket_Pdf::render() truyền vào.
?><!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title><?php echo esc_html( 'Vé điện tử ' . $mxt_ticket['ref'] ); ?></title>
<style>
@page { size: A4; margin: 14mm; }
body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; color: #0B2545; }
table { width: 100%; border-collapse: collapse; }
td, th { padding: 7px 6px; text-align: left; vertical-align: top; }
.hdr td { border-bottom: 3px solid #0B66C3; padding-bottom: 10px; }
.brand { font-size: 19pt; font-weight: bold; }
.brand span { color: #0B66C3; }
.demo { background: #FFF3E0; border: 1px solid #FFD699; color: #7A4100; padding: 8px 12px; font-weight: bold; text-align: center; margin: 14px 0; }
.lbl { font-size: 8.5pt; color: #4A5D73; text-transform: uppercase; }
.ref { font-size: 26pt; font-weight: bold; letter-spacing: 6px; }
.leg td { border: 1px solid #D5E2F0; }
.leg .h { background: #E8F2FC; font-weight: bold; }
.t { font-size: 17pt; font-weight: bold; }
.pl th { background: #E8F2FC; border: 1px solid #D5E2F0; }
.pl td { border: 1px solid #D5E2F0; }
.bars td { padding: 0; height: 40px; }
.foot { font-size: 8.5pt; color: #4A5D73; border-top: 1px solid #D5E2F0; margin-top: 18px; padding-top: 8px; }
</style>
</head>
<body>
<table class="hdr"><tr>
	<td><div class="brand">Mây Xanh <span>Travel</span></div></td>
	<td style="text-align:right"><strong><?php echo esc_html__( 'VÉ ĐIỆN TỬ', 'mxt' ); ?></strong><br><?php echo esc_html( __( 'Ngày xuất:', 'mxt' ) . ' ' . $mxt_ticket['issued'] ); ?></td>
</tr></table>

<div class="demo"><?php echo esc_html__( 'BẢN DEMO — VÉ KHÔNG CÓ GIÁ TRỊ SỬ DỤNG', 'mxt' ); ?></div>

<table><tr>
	<td><span class="lbl"><?php echo esc_html__( 'Mã đặt chỗ', 'mxt' ); ?></span><br><span class="ref"><?php echo esc_html( $mxt_ticket['ref'] ); ?></span></td>
	<td style="width:230px">
		<table class="bars"><tr>
		<?php foreach ( $mxt_ticket['bars'] as $mxt_i => $mxt_w ) : ?>
			<td style="width:<?php echo (int) $mxt_w * 2; ?>px;background:<?php echo 0 === $mxt_i % 2 ? '#0B2545' : '#FFFFFF'; ?>"></td>
		<?php endforeach; ?>
		</tr></table>
		<div class="lbl" style="text-align:center"><?php echo esc_html__( 'Mã vạch mẫu', 'mxt' ); ?></div>
	</td>
</tr></table>

<?php foreach ( $mxt_ticket['legs'] as $mxt_leg ) : ?>
<table class="leg" style="margin-top:12px">
	<tr><td class="h" colspan="3"><?php echo esc_html( $mxt_leg['title'] ); ?></td></tr>
	<tr>
		<td><span class="t"><?php echo esc_html( $mxt_leg['dep'] ); ?></span><br><?php echo esc_html( $mxt_leg['from'] ); ?></td>
		<td style="text-align:center"><?php echo esc_html( $mxt_leg['duration'] ); ?><br><?php echo esc_html__( 'Bay thẳng', 'mxt' ); ?><br><?php echo esc_html( $mxt_leg['bag'] ); ?></td>
		<td style="text-align:right"><span class="t"><?php echo esc_html( $mxt_leg['arr'] ); ?></span><br><?php echo esc_html( $mxt_leg['to'] ); ?></td>
	</tr>
</table>
<?php endforeach; ?>

<h3 style="margin:18px 0 6px;font-size:12pt"><?php echo esc_html__( 'Hành khách', 'mxt' ); ?></h3>
<table class="pl">
	<tr><th><?php echo esc_html__( 'Họ và tên', 'mxt' ); ?></th><th><?php echo esc_html__( 'Loại', 'mxt' ); ?></th><th><?php echo esc_html__( 'Ngày sinh', 'mxt' ); ?></th></tr>
	<?php foreach ( $mxt_ticket['pax'] as $mxt_p ) : ?>
	<tr><td><?php echo esc_html( $mxt_p['name'] ); ?></td><td><?php echo esc_html( $mxt_p['type'] ); ?></td><td><?php echo esc_html( $mxt_p['dob'] ); ?></td></tr>
	<?php endforeach; ?>
</table>

<table style="margin-top:12px"><tr>
	<td><span class="lbl"><?php echo esc_html( $mxt_ticket['discount'] ? ( '' !== $mxt_ticket['promo'] ? sprintf( /* translators: %s: mã giảm giá. */ __( 'Tổng thanh toán (đã gồm thuế phí, mã %s)', 'mxt' ), $mxt_ticket['promo'] ) : __( 'Tổng thanh toán (đã gồm thuế phí, đã trừ mã giảm giá)', 'mxt' ) ) : __( 'Tổng thanh toán (đã gồm thuế phí)', 'mxt' ) ); ?></span><br><?php echo esc_html( __( 'Người liên hệ:', 'mxt' ) . ' ' . $mxt_ticket['contact'] ); ?></td>
	<td style="text-align:right;font-size:15pt"><strong><?php echo esc_html( $mxt_ticket['total'] ); ?></strong></td>
</tr></table>

<div class="foot"><?php echo esc_html( sprintf( /* translators: %s: email hỗ trợ. */ __( 'Có mặt tại sân bay trước giờ khởi hành 90 phút, mang theo CCCD/hộ chiếu (trẻ em: giấy khai sinh). Website demo — vé không có giá trị sử dụng. Hỗ trợ: %s (giả lập).', 'mxt' ), $mxt_ticket['support'] ) ); ?></div>
</body>
</html>
