<?php
/**
 * Minimal local QR code SVG generator for on-chain payment URIs.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generates compact SVG QR codes without calling a third-party image service.
 */
class Manatee_QR_Code {
	private const DATA_CODEWORDS_L = array(
		1 => 19,
		2 => 34,
		3 => 55,
		4 => 80,
		5 => 108,
		6 => 136,
	);

	private const ECC_CODEWORDS_L = array(
		1 => 7,
		2 => 10,
		3 => 15,
		4 => 20,
		5 => 26,
		6 => 18,
	);

	/*
	 * Version 6-L is the first supported version with two Reed-Solomon blocks.
	 * It fits a full 95-character Monero address URI (up to 134 bytes).
	 */
	private const BLOCKS_L = array(
		1 => 1,
		2 => 1,
		3 => 1,
		4 => 1,
		5 => 1,
		6 => 2,
	);

	/**
	 * Build an SVG data URI for the supplied payload.
	 */
	public static function svg_data_uri( string $payload ): string {
		$matrix = self::matrix( $payload );
		if ( array() === $matrix ) {
			return '';
		}

		$size = count( $matrix );
		$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . ( $size + 8 ) . ' ' . ( $size + 8 ) . '" role="img">';
		$svg .= '<rect width="100%" height="100%" fill="#fff"/>';
		$svg .= '<path fill="#111827" d="';

		for ( $row = 0; $row < $size; $row++ ) {
			for ( $col = 0; $col < $size; $col++ ) {
				if ( ! empty( $matrix[ $row ][ $col ] ) ) {
					$svg .= 'M' . ( $col + 4 ) . ',' . ( $row + 4 ) . 'h1v1h-1z';
				}
			}
		}

		$svg .= '"/></svg>';

		return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode( $svg );
	}

	/**
	 * Create a QR matrix. Supports byte-mode QR versions 1-6, error correction level L.
	 *
	 * @return array<int,array<int,bool>>
	 */
	private static function matrix( string $payload ): array {
		$unpacked_bytes = unpack( 'C*', $payload );
		$bytes          = is_array( $unpacked_bytes ) ? array_values( $unpacked_bytes ) : array();
		$version        = self::select_version( count( $bytes ) );
		if ( 0 === $version ) {
			return array();
		}

		$data_codewords = self::build_data_codewords( $bytes, self::DATA_CODEWORDS_L[ $version ] );
		$codewords      = self::interleave_codewords( $data_codewords, $version );

		$size     = 21 + 4 * ( $version - 1 );
		$matrix   = array_fill( 0, $size, array_fill( 0, $size, false ) );
		$reserved = array_fill( 0, $size, array_fill( 0, $size, false ) );

		self::draw_function_patterns( $matrix, $reserved, $version );
		self::draw_codewords( $matrix, $reserved, $codewords );
		self::draw_format_bits( $matrix, $reserved );

		return $matrix;
	}

	/**
	 * Pick the smallest supported QR version for the byte length.
	 */
	private static function select_version( int $byte_count ): int {
		foreach ( self::DATA_CODEWORDS_L as $version => $capacity ) {
			$available_bytes = $capacity - 2;
			if ( $byte_count <= $available_bytes ) {
				return $version;
			}
		}

		return 0;
	}

	/**
	 * @param array<int,int> $bytes
	 * @return array<int,int>
	 */
	private static function build_data_codewords( array $bytes, int $capacity ): array {
		$bits = array();
		self::append_bits( $bits, 0b0100, 4 );
		self::append_bits( $bits, count( $bytes ), 8 );

		foreach ( $bytes as $byte ) {
			self::append_bits( $bits, $byte, 8 );
		}

		$max_bits = $capacity * 8;
		self::append_bits( $bits, 0, min( 4, $max_bits - count( $bits ) ) );
		$padding_bits = ( 8 - count( $bits ) % 8 ) % 8;
		for ( $i = 0; $i < $padding_bits; $i++ ) {
			$bits[] = 0;
		}

		$codewords = array();
		$bit_count = count( $bits );
		for ( $i = 0; $i < $bit_count; $i += 8 ) {
			$value = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$value = ( $value << 1 ) | $bits[ $i + $j ];
			}
			$codewords[] = $value;
		}

		$padding_codewords = $capacity - count( $codewords );
		for ( $pad = 0; $pad < $padding_codewords; $pad++ ) {
			$codewords[] = 0 === $pad % 2 ? 0xec : 0x11;
		}

		return $codewords;
	}

	/**
	 * Add Reed-Solomon correction words and interleave QR blocks.
	 *
	 * @param array<int,int> $data_codewords
	 * @return array<int,int>
	 */
	private static function interleave_codewords( array $data_codewords, int $version ): array {
		$blocks          = self::BLOCKS_L[ $version ];
		$block_data_size = intdiv( count( $data_codewords ), $blocks );
		$data_blocks     = array();
		$error_blocks    = array();

		for ( $block = 0; $block < $blocks; $block++ ) {
			$data_blocks[]  = array_slice( $data_codewords, $block * $block_data_size, $block_data_size );
			$error_blocks[] = self::reed_solomon_remainder( $data_blocks[ $block ], self::ECC_CODEWORDS_L[ $version ] );
		}

		$interleaved = array();
		for ( $offset = 0; $offset < $block_data_size; $offset++ ) {
			for ( $block = 0; $block < $blocks; $block++ ) {
				$interleaved[] = $data_blocks[ $block ][ $offset ];
			}
		}

		for ( $offset = 0; $offset < self::ECC_CODEWORDS_L[ $version ]; $offset++ ) {
			for ( $block = 0; $block < $blocks; $block++ ) {
				$interleaved[] = $error_blocks[ $block ][ $offset ];
			}
		}

		return $interleaved;
	}

	/**
	 * @param array<int,int> $bits
	 */
	private static function append_bits( array &$bits, int $value, int $length ): void {
		for ( $i = $length - 1; $i >= 0; $i-- ) {
			$bits[] = ( $value >> $i ) & 1;
		}
	}

	/**
	 * @param array<int,int> $data
	 * @return array<int,int>
	 */
	private static function reed_solomon_remainder( array $data, int $degree ): array {
		$generator = self::reed_solomon_generator( $degree );
		$result    = array_fill( 0, $degree, 0 );

		foreach ( $data as $byte ) {
			$factor = $byte ^ $result[0];
			array_shift( $result );
			$result[] = 0;

			for ( $i = 0; $i < $degree; $i++ ) {
				$result[ $i ] ^= self::gf_multiply( $generator[ $i ], $factor );
			}
		}

		return $result;
	}

	/**
	 * @return array<int,int>
	 */
	private static function reed_solomon_generator( int $degree ): array {
		$result = array( 1 );
		for ( $i = 0; $i < $degree; $i++ ) {
			$next = array_fill( 0, count( $result ) + 1, 0 );
			foreach ( $result as $j => $coef ) {
				// Store coefficients from highest degree to constant, as used by division.
				$next[ $j ]     ^= $coef;
				$next[ $j + 1 ] ^= self::gf_multiply( $coef, self::gf_pow( 2, $i ) );
			}
			$result = $next;
		}

		array_shift( $result );
		return $result;
	}

	/**
	 * Raise a Galois-field value to the requested power.
	 */
	private static function gf_pow( int $value, int $power ): int {
		$result = 1;
		for ( $i = 0; $i < $power; $i++ ) {
			$result = self::gf_multiply( $result, $value );
		}
		return $result;
	}

	/**
	 * Multiply two values in QR's GF(256).
	 */
	private static function gf_multiply( int $x, int $y ): int {
		$result = 0;
		while ( $y > 0 ) {
			if ( 0 !== ( $y & 1 ) ) {
				$result ^= $x;
			}
			$x <<= 1;
			if ( 0 !== ( $x & 0x100 ) ) {
				$x ^= 0x11d;
			}
			$y >>= 1;
		}

		return $result & 0xff;
	}

	/**
	 * @param array<int,array<int,bool>> $matrix
	 * @param array<int,array<int,bool>> $reserved
	 */
	private static function draw_function_patterns( array &$matrix, array &$reserved, int $version ): void {
		$size = count( $matrix );
		self::draw_finder( $matrix, $reserved, 0, 0 );
		self::draw_finder( $matrix, $reserved, $size - 7, 0 );
		self::draw_finder( $matrix, $reserved, 0, $size - 7 );

		for ( $i = 8; $i < $size - 8; $i++ ) {
			self::set_function( $matrix, $reserved, 6, $i, 0 === $i % 2 );
			self::set_function( $matrix, $reserved, $i, 6, 0 === $i % 2 );
		}

		if ( $version >= 2 ) {
			$pos = 18 + 4 * ( $version - 2 );
			self::draw_alignment( $matrix, $reserved, $pos, $pos );
		}

		self::set_function( $matrix, $reserved, $size - 8, 8, true );
		for ( $i = 0; $i < 9; $i++ ) {
			if ( 6 !== $i ) {
				$reserved[8][ $i ] = true;
				$reserved[ $i ][8] = true;
			}
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$reserved[ $size - 1 - $i ][8] = true;
			$reserved[8][ $size - 1 - $i ] = true;
		}
	}

	/**
	 * @param array<int,array<int,bool>> $matrix
	 * @param array<int,array<int,bool>> $reserved
	 */
	private static function draw_finder( array &$matrix, array &$reserved, int $left, int $top ): void {
		for ( $row = -1; $row <= 7; $row++ ) {
			for ( $col = -1; $col <= 7; $col++ ) {
				$r = $top + $row;
				$c = $left + $col;
				if ( $r < 0 || $c < 0 || $r >= count( $matrix ) || $c >= count( $matrix ) ) {
					continue;
				}
				$dark = ( $row >= 0 && $row <= 6 && $col >= 0 && $col <= 6 )
					&& ( 0 === $row || 6 === $row || 0 === $col || 6 === $col || ( $row >= 2 && $row <= 4 && $col >= 2 && $col <= 4 ) );
				self::set_function( $matrix, $reserved, $r, $c, $dark );
			}
		}
	}

	/**
	 * @param array<int,array<int,bool>> $matrix
	 * @param array<int,array<int,bool>> $reserved
	 */
	private static function draw_alignment( array &$matrix, array &$reserved, int $center_row, int $center_col ): void {
		for ( $row = -2; $row <= 2; $row++ ) {
			for ( $col = -2; $col <= 2; $col++ ) {
				$dark = max( abs( $row ), abs( $col ) ) !== 1;
				self::set_function( $matrix, $reserved, $center_row + $row, $center_col + $col, $dark );
			}
		}
	}

	/**
	 * @param array<int,array<int,bool>> $matrix
	 * @param array<int,array<int,bool>> $reserved
	 */
	private static function set_function( array &$matrix, array &$reserved, int $row, int $col, bool $dark ): void {
		$matrix[ $row ][ $col ]   = $dark;
		$reserved[ $row ][ $col ] = true;
	}

	/**
	 * @param array<int,array<int,bool>> $matrix
	 * @param array<int,array<int,bool>> $reserved
	 * @param array<int,int>             $codewords
	 */
	private static function draw_codewords( array &$matrix, array $reserved, array $codewords ): void {
		$bits = array();
		foreach ( $codewords as $codeword ) {
			self::append_bits( $bits, $codeword, 8 );
		}

		$size      = count( $matrix );
		$bit_index = 0;
		$upward    = true;

		for ( $right = $size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				--$right;
			}
			for ( $vert = 0; $vert < $size; $vert++ ) {
				$row = $upward ? $size - 1 - $vert : $vert;
				for ( $j = 0; $j < 2; $j++ ) {
					$col = $right - $j;
					if ( $reserved[ $row ][ $col ] ) {
						continue;
					}
					$dark = $bit_index < count( $bits ) && 1 === $bits[ $bit_index ];
					if ( 0 === ( ( $row + $col ) % 2 ) ) {
						$dark = ! $dark;
					}
					$matrix[ $row ][ $col ] = $dark;
					++$bit_index;
				}
			}
			$upward = ! $upward;
		}
	}

	/**
	 * @param array<int,array<int,bool>> $matrix
	 * @param array<int,array<int,bool>> $reserved
	 */
	private static function draw_format_bits( array &$matrix, array &$reserved ): void {
		$size   = count( $matrix );
		$format = self::format_bits();

		// Coordinates are row, column. The two format copies are not symmetric.
		for ( $i = 0; $i <= 5; $i++ ) {
			self::set_function( $matrix, $reserved, $i, 8, self::bit( $format, $i ) );
		}
		self::set_function( $matrix, $reserved, 7, 8, self::bit( $format, 6 ) );
		self::set_function( $matrix, $reserved, 8, 8, self::bit( $format, 7 ) );
		self::set_function( $matrix, $reserved, 8, 7, self::bit( $format, 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			self::set_function( $matrix, $reserved, 8, 14 - $i, self::bit( $format, $i ) );
		}

		for ( $i = 0; $i < 8; $i++ ) {
			self::set_function( $matrix, $reserved, 8, $size - 1 - $i, self::bit( $format, $i ) );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			self::set_function( $matrix, $reserved, $size - 15 + $i, 8, self::bit( $format, $i ) );
		}
	}

	/**
	 * Build the BCH-protected format bits for EC level L and mask 0.
	 */
	private static function format_bits(): int {
		$data      = 0b01000; // Error correction level L, mask pattern 0.
		$bits      = $data << 10;
		$generator = 0b10100110111;

		for ( $i = 14; $i >= 10; $i-- ) {
			if ( 0 !== ( $bits & ( 1 << $i ) ) ) {
				$bits ^= $generator << ( $i - 10 );
			}
		}

		return ( ( $data << 10 ) | $bits ) ^ 0b101010000010010;
	}

	/**
	 * Read one bit as boolean.
	 */
	private static function bit( int $value, int $index ): bool {
		return 0 !== ( ( $value >> $index ) & 1 );
	}
}
