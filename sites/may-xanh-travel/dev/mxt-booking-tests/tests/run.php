<?php
/**
 * Runner dự phòng khi không cài được PHPUnit: `php tests/run.php` (PHP 8.2 của LocalWP).
 *
 * Có PHPUnit thì nên dùng PHPUnit thật: vendor/bin/phpunit -c phpunit.xml.dist. Runner này KHÔNG nạp
 * vendor/: tự định nghĩa một TestCase tối thiểu (các assert mà bộ test dùng) rồi chạy mọi
 * tests/*Test.php: phương thức `test_*`, hỗ trợ #[DataProvider] và expectException/Message.
 * Thoát mã 1 khi có ca lỗi. Chỉ chạy từ CLI.
 *
 * @package Mxt_Booking
 */

declare( strict_types=1 );

namespace {
	if ( 'cli' !== PHP_SAPI ) {
		exit( 1 );
	}
}

namespace PHPUnit\Framework\Attributes {
	if ( ! class_exists( DataProvider::class, false ) ) {
		/** Thuộc tính DataProvider tối thiểu. */
		#[\Attribute( \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE )]
		final class DataProvider {
			/**
			 * @param string $method_name Tên phương thức static cung cấp dữ liệu.
			 */
			public function __construct( public string $method_name ) {}
		}
	}
}

namespace PHPUnit\Framework {
	if ( ! class_exists( TestCase::class, false ) ) {
		/** Lỗi assert. */
		final class AssertionFailedError extends \Exception {}

		/** TestCase tối thiểu (chỉ các assert bộ test của mxt-booking dùng). */
		abstract class TestCase {
			/** @var string|null Lớp ngoại lệ chờ. */
			public ?string $mxt_expect_class = null;
			/** @var string|null Message ngoại lệ chờ. */
			public ?string $mxt_expect_message = null;
			/** @var int Số assert. */
			public static int $mxt_assertions = 0;

			private function check( bool $ok, string $message ): void {
				++self::$mxt_assertions;
				if ( ! $ok ) {
					throw new AssertionFailedError( $message );
				}
			}
			public function assertSame( mixed $expected, mixed $actual, string $message = '' ): void {
				$this->check( $expected === $actual, $message . ' kỳ vọng ' . var_export( $expected, true ) . ', nhận ' . var_export( $actual, true ) );
			}
			public function assertTrue( mixed $actual, string $message = '' ): void {
				$this->check( true === $actual, $message . ' kỳ vọng true' );
			}
			public function assertFalse( mixed $actual, string $message = '' ): void {
				$this->check( false === $actual, $message . ' kỳ vọng false' );
			}
			public function assertNull( mixed $actual, string $message = '' ): void {
				$this->check( null === $actual, $message . ' kỳ vọng null, nhận ' . var_export( $actual, true ) );
			}
			public function assertNotNull( mixed $actual, string $message = '' ): void {
				$this->check( null !== $actual, $message . ' kỳ vọng khác null' );
			}
			public function assertCount( int $expected, \Countable|array $actual, string $message = '' ): void {
				$this->check( count( $actual ) === $expected, $message . " kỳ vọng {$expected} phần tử, nhận " . count( $actual ) );
			}
			public function assertContains( mixed $needle, iterable $haystack, string $message = '' ): void {
				$this->check( in_array( $needle, is_array( $haystack ) ? $haystack : iterator_to_array( $haystack ), true ), $message . ' thiếu ' . var_export( $needle, true ) );
			}
			public function assertGreaterThan( mixed $expected, mixed $actual, string $message = '' ): void {
				$this->check( $actual > $expected, $message . ' kỳ vọng > ' . var_export( $expected, true ) . ', nhận ' . var_export( $actual, true ) );
			}
			public function fail( string $message = '' ): never {
				throw new AssertionFailedError( $message );
			}
			public function expectException( string $exception_class ): void {
				$this->mxt_expect_class = $exception_class;
			}
			public function expectExceptionMessage( string $message ): void {
				$this->mxt_expect_message = $message;
			}
			protected function setUp(): void {}
			public function mxt_set_up(): void {
				$this->setUp();
			}
		}
	}
}

namespace {
	require __DIR__ . '/bootstrap.php';

	$mxt_files = glob( __DIR__ . '/*Test.php' );
	$mxt_pass  = 0;
	$mxt_fail  = 0;
	echo 'Runner dự phòng (không dùng PHPUnit), PHP ' . PHP_VERSION . "\n";

	foreach ( $mxt_files as $mxt_file ) {
		require_once $mxt_file;
		$mxt_class = basename( $mxt_file, '.php' );
		$mxt_ref   = new ReflectionClass( $mxt_class );
		foreach ( $mxt_ref->getMethods( ReflectionMethod::IS_PUBLIC ) as $mxt_method ) {
			if ( 0 !== strpos( $mxt_method->getName(), 'test_' ) ) {
				continue;
			}
			$mxt_sets = array( 'mặc định' => array() );
			foreach ( $mxt_method->getAttributes( \PHPUnit\Framework\Attributes\DataProvider::class ) as $mxt_attr ) {
				$mxt_provider = $mxt_attr->getArguments()[0];
				$mxt_sets     = $mxt_class::$mxt_provider();
			}
			foreach ( $mxt_sets as $mxt_set_name => $mxt_args ) {
				$mxt_label = $mxt_class . '::' . $mxt_method->getName() . ( array() === $mxt_args ? '' : ' [' . $mxt_set_name . ']' );
				$mxt_test = new $mxt_class();
				$mxt_test->mxt_set_up();
				try {
					$mxt_test->{$mxt_method->getName()}( ...array_values( $mxt_args ) );
					if ( null !== $mxt_test->mxt_expect_class ) {
						throw new \PHPUnit\Framework\AssertionFailedError( 'Không ném ' . $mxt_test->mxt_expect_class );
					}
					++$mxt_pass;
					echo "  ✔ {$mxt_label}\n";
				} catch ( Throwable $mxt_e ) {
					$mxt_expected = null !== $mxt_test->mxt_expect_class
						&& $mxt_e instanceof $mxt_test->mxt_expect_class
						&& ( null === $mxt_test->mxt_expect_message || false !== strpos( $mxt_e->getMessage(), $mxt_test->mxt_expect_message ) );
					if ( $mxt_expected ) {
						++$mxt_pass;
						echo "  ✔ {$mxt_label}\n";
						continue;
					}
					++$mxt_fail;
					echo "  ✘ {$mxt_label}: " . get_class( $mxt_e ) . ' ' . $mxt_e->getMessage() . "\n";
				}
			}
		}
	}
	echo "\n" . ( $mxt_fail ? 'FAIL' : 'OK' ) . " ({$mxt_pass} đạt, {$mxt_fail} lỗi)\n";
	exit( $mxt_fail ? 1 : 0 );
}
