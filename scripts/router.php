<?php
/**
 * Router cho PHP built-in server: phục vụ file tĩnh có thật, còn lại chuyển cho WordPress (permalink đẹp).
 * Dùng bởi scripts/serve.sh. Chỉ dành cho môi trường local.
 *
 * @package wp-portfolio
 */

$wpp_root = $_SERVER['DOCUMENT_ROOT'];
$wpp_path = urldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );

// Chặn file nhạy cảm, tương đương các luật deny trong .htaccess/nginx trên hosting thật:
// - mọi đoạn path bắt đầu bằng dấu chấm (.ht.sqlite, .env, .git…);
// - file log, database, backup;
// - wp-config.php;
// - file dev trong plugin/theme TỰ VIẾT (xdj|akd|moc|lk|mxt-*): vendor/, tests/, composer.*, phpunit.xml*
//   (gọi thẳng file test qua web làm lộ đường dẫn máy trong thông báo lỗi PHP – SEC-MXT-03).
if ( preg_match( '#(^|/)\.[^/]#', $wpp_path )
	|| preg_match( '#\.(log|sqlite|sqlite3|db|sql|bak|zip)$#i', $wpp_path )
	|| preg_match( '#(^|/)wp-config\.php$#i', $wpp_path )
	|| preg_match( '#/wp-content/(plugins|themes)/(xdj|akd|moc|lk|mxt)-[^/]+/(vendor|tests|node_modules)(/|$)#i', $wpp_path )
	|| preg_match( '#/wp-content/(plugins|themes)/(xdj|akd|moc|lk|mxt)-[^/]+/(composer\.(json|lock)|phpunit\.xml(\.dist)?|phpcs\.xml(\.dist)?|package(-lock)?\.json)$#i', $wpp_path ) ) {
	http_response_code( 403 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo "403 Forbidden\n";
	return true;
}

if ( '/' !== $wpp_path && is_file( $wpp_root . $wpp_path ) ) {
	if ( '.php' === substr( $wpp_path, -4 ) ) {
		chdir( dirname( $wpp_root . $wpp_path ) );
		require $wpp_root . $wpp_path;
		return true;
	}
	return false; // Để server tự phục vụ file tĩnh.
}
if ( is_dir( $wpp_root . $wpp_path ) && is_file( rtrim( $wpp_root . $wpp_path, '/' ) . '/index.php' ) ) {
	require rtrim( $wpp_root . $wpp_path, '/' ) . '/index.php';
	return true;
}
chdir( $wpp_root );
require $wpp_root . '/index.php';
