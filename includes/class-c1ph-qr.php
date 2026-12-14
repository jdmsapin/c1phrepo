<?php
/**
 * Small QR code encoder for registration codes, so a QR can be put inside
 * an email (email apps don't run JavaScript).
 *
 * Byte mode, error correction level M, versions 1-4 (up to 62 bytes). A
 * 32-character registration code uses version 3 (29 x 29 modules).
 * Follows ISO/IEC 18004; all 8 masks are scored and the best one is used.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_QR {

	/** Version => [ total codewords, ECC codewords per block, blocks ] at level M. */
	private static $versions = array(
		1 => array( 26, 10, 1 ),
		2 => array( 44, 16, 1 ),
		3 => array( 70, 26, 1 ),
		4 => array( 100, 18, 2 ),
	);

	/** Alignment pattern centres per version. */
	private static $align = array(
		1 => array(),
		2 => array( 6, 18 ),
		3 => array( 6, 22 ),
		4 => array( 6, 26 ),
	);

	private static $exp = array();
	private static $log = array();

	/**
	 * @return bool[][] Rows of modules, true = dark. Null if the text is too long.
	 */
	public static function matrix( $text ) {
		$bytes   = array_values( unpack( 'C*', (string) $text ) );
		$version = null;
		foreach ( self::$versions as $v => $info ) {
			$data_cw = $info[0] - $info[1] * $info[2];
			if ( count( $bytes ) + 2 <= $data_cw ) { // 4-bit mode + 8-bit length fit in 2 bytes.
				$version = $v;
				break;
			}
		}
		if ( null === $version ) {
			return null;
		}

		list( $total, $ecc_per_block, $blocks ) = self::$versions[ $version ];
		$data_cw = $total - $ecc_per_block * $blocks;

		// Data bits: mode 0100, 8-bit count, bytes, terminator, padding.
		$bits = '0100' . sprintf( '%08b', count( $bytes ) );
		foreach ( $bytes as $b ) {
			$bits .= sprintf( '%08b', $b );
		}
		$bits .= str_repeat( '0', min( 4, $data_cw * 8 - strlen( $bits ) ) );
		$bits .= str_repeat( '0', ( 8 - strlen( $bits ) % 8 ) % 8 );
		$data = array();
		foreach ( str_split( $bits, 8 ) as $chunk ) {
			$data[] = bindec( $chunk );
		}
		for ( $pad = 0; count( $data ) < $data_cw; $pad++ ) {
			$data[] = ( 0 === $pad % 2 ) ? 0xEC : 0x11;
		}

		// Split into blocks (equal sizes for the versions supported), add ECC, interleave.
		$per_block   = intdiv( $data_cw, $blocks );
		$data_blocks = array_chunk( $data, $per_block );
		$ecc_blocks  = array();
		foreach ( $data_blocks as $blk ) {
			$ecc_blocks[] = self::rs_ecc( $blk, $ecc_per_block );
		}
		$codewords = array();
		for ( $i = 0; $i < $per_block; $i++ ) {
			foreach ( $data_blocks as $blk ) {
				$codewords[] = $blk[ $i ];
			}
		}
		for ( $i = 0; $i < $ecc_per_block; $i++ ) {
			foreach ( $ecc_blocks as $blk ) {
				$codewords[] = $blk[ $i ];
			}
		}

		$size = 17 + 4 * $version;
		list( $base, $reserved ) = self::function_patterns( $version, $size );

		// Place data bits in the zig-zag order.
		$stream = '';
		foreach ( $codewords as $cw ) {
			$stream .= sprintf( '%08b', $cw );
		}
		$bit_pos  = 0;
		$bit_len  = strlen( $stream );
		$data_mod = array(); // [row, col, bit]
		$upward   = true;
		for ( $right = $size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}
			for ( $step = 0; $step < $size; $step++ ) {
				$row = $upward ? $size - 1 - $step : $step;
				for ( $c = 0; $c < 2; $c++ ) {
					$col = $right - $c;
					if ( $reserved[ $row ][ $col ] ) {
						continue;
					}
					$bit        = ( $bit_pos < $bit_len ) ? ( '1' === $stream[ $bit_pos ] ) : false;
					$data_mod[] = array( $row, $col, $bit );
					$bit_pos++;
				}
			}
			$upward = ! $upward;
		}

		// Try every mask and keep the one with the lowest penalty.
		$best       = null;
		$best_score = PHP_INT_MAX;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$m = $base;
			foreach ( $data_mod as $d ) {
				list( $r, $c, $bit ) = $d;
				$m[ $r ][ $c ] = ( $bit xor self::mask_bit( $mask, $r, $c ) );
			}
			self::place_format( $m, $size, $mask );
			$score = self::penalty( $m, $size );
			if ( $score < $best_score ) {
				$best_score = $score;
				$best       = $m;
			}
		}
		return $best;
	}

	/**
	 * Email-safe HTML: a table of coloured cells (no images, no scripts),
	 * with the required 4-module white margin.
	 */
	public static function html_table( $text, $cell = 5 ) {
		$m = self::matrix( $text );
		if ( ! $m ) {
			return '';
		}
		$size  = count( $m );
		$quiet = 4;
		$px    = (int) $cell;
		$html  = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 auto;font-size:0;line-height:0;" bgcolor="#ffffff">';
		for ( $r = -$quiet; $r < $size + $quiet; $r++ ) {
			$html .= '<tr style="height:' . $px . 'px">';
			// Merge runs of same-colour cells to keep the email small.
			$c = -$quiet;
			while ( $c < $size + $quiet ) {
				$dark = self::dark_at( $m, $size, $r, $c );
				$run  = 1;
				while ( $c + $run < $size + $quiet && self::dark_at( $m, $size, $r, $c + $run ) === $dark ) {
					$run++;
				}
				// Kept short: Gmail cuts off emails over about 100 KB.
				$color = $dark ? '#000' : '#fff';
				$html .= '<td' . ( $run > 1 ? ' colspan="' . $run . '"' : '' ) . ' width="' . ( $px * $run ) . '" height="' . $px . '" bgcolor="' . $color . '" style="background:' . $color . '"></td>';
				$c   += $run;
			}
			$html .= '</tr>';
		}
		$html .= '</table>';
		return $html;
	}

	private static function dark_at( $m, $size, $r, $c ) {
		return $r >= 0 && $c >= 0 && $r < $size && $c < $size && $m[ $r ][ $c ];
	}

	/* ------------------------------------------------------------------ */

	private static function function_patterns( $version, $size ) {
		$m   = array_fill( 0, $size, array_fill( 0, $size, false ) );
		$res = array_fill( 0, $size, array_fill( 0, $size, false ) );

		$set = function ( $r, $c, $dark ) use ( &$m, &$res, $size ) {
			if ( $r >= 0 && $c >= 0 && $r < $size && $c < $size ) {
				$m[ $r ][ $c ]   = $dark;
				$res[ $r ][ $c ] = true;
			}
		};

		// Finder patterns with separators.
		foreach ( array( array( 0, 0 ), array( 0, $size - 7 ), array( $size - 7, 0 ) ) as $pos ) {
			for ( $dr = -1; $dr <= 7; $dr++ ) {
				for ( $dc = -1; $dc <= 7; $dc++ ) {
					$in   = $dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6;
					$dark = $in && ( 0 === $dr || 6 === $dr || 0 === $dc || 6 === $dc || ( $dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4 ) );
					$set( $pos[0] + $dr, $pos[1] + $dc, $dark );
				}
			}
		}

		// Timing patterns.
		for ( $i = 8; $i < $size - 8; $i++ ) {
			$set( 6, $i, 0 === $i % 2 );
			$set( $i, 6, 0 === $i % 2 );
		}

		// Alignment patterns (skip those overlapping finders).
		$centres = self::$align[ $version ];
		foreach ( $centres as $r ) {
			foreach ( $centres as $c ) {
				if ( ( $r < 9 && $c < 9 ) || ( $r < 9 && $c > $size - 10 ) || ( $r > $size - 10 && $c < 9 ) ) {
					continue;
				}
				for ( $dr = -2; $dr <= 2; $dr++ ) {
					for ( $dc = -2; $dc <= 2; $dc++ ) {
						$set( $r + $dr, $c + $dc, max( abs( $dr ), abs( $dc ) ) !== 1 );
					}
				}
			}
		}

		// Dark module and reserved format areas.
		$set( 4 * $version + 9, 8, true );
		for ( $i = 0; $i < 9; $i++ ) {
			if ( ! $res[8][ $i ] ) {
				$set( 8, $i, false );
			}
			if ( ! $res[ $i ][8] ) {
				$set( $i, 8, false );
			}
		}
		for ( $i = 0; $i < 8; $i++ ) {
			if ( ! $res[8][ $size - 1 - $i ] ) {
				$set( 8, $size - 1 - $i, false );
			}
			if ( ! $res[ $size - 1 - $i ][8] ) {
				$set( $size - 1 - $i, 8, false );
			}
		}

		return array( $m, $res );
	}

	private static function place_format( array &$m, $size, $mask ) {
		$data = ( 0 << 3 ) | $mask; // Level M = 00.
		$rem  = $data;
		for ( $i = 0; $i < 10; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( ( $rem >> 9 ) & 1 ) * 0x537 );
		}
		$bits = ( ( $data << 10 ) | $rem ) ^ 0x5412;
		$bit  = function ( $i ) use ( $bits ) {
			return 1 === ( ( $bits >> $i ) & 1 );
		};

		// Around the top-left finder ($m[row][col]).
		for ( $i = 0; $i <= 5; $i++ ) {
			$m[ $i ][8] = $bit( $i );
		}
		$m[7][8] = $bit( 6 );
		$m[8][8] = $bit( 7 );
		$m[8][7] = $bit( 8 );
		for ( $i = 9; $i < 15; $i++ ) {
			$m[8][ 14 - $i ] = $bit( $i );
		}
		// Second copy, split between the other two finders.
		for ( $i = 0; $i < 8; $i++ ) {
			$m[8][ $size - 1 - $i ] = $bit( $i );
		}
		for ( $i = 8; $i < 15; $i++ ) {
			$m[ $size - 15 + $i ][8] = $bit( $i );
		}
		$m[ $size - 8 ][8] = true; // Dark module.
	}

	private static function mask_bit( $mask, $r, $c ) {
		switch ( $mask ) {
			case 0:
				return 0 === ( $r + $c ) % 2;
			case 1:
				return 0 === $r % 2;
			case 2:
				return 0 === $c % 3;
			case 3:
				return 0 === ( $r + $c ) % 3;
			case 4:
				return 0 === ( intdiv( $r, 2 ) + intdiv( $c, 3 ) ) % 2;
			case 5:
				return 0 === ( $r * $c ) % 2 + ( $r * $c ) % 3;
			case 6:
				return 0 === ( ( $r * $c ) % 2 + ( $r * $c ) % 3 ) % 2;
			default:
				return 0 === ( ( $r + $c ) % 2 + ( $r * $c ) % 3 ) % 2;
		}
	}

	private static function penalty( array $m, $size ) {
		$score = 0;
		// Rule 1: runs of 5+ same colour in rows and columns.
		for ( $pass = 0; $pass < 2; $pass++ ) {
			for ( $i = 0; $i < $size; $i++ ) {
				$run  = 1;
				$prev = $pass ? $m[0][ $i ] : $m[ $i ][0];
				for ( $j = 1; $j < $size; $j++ ) {
					$cur = $pass ? $m[ $j ][ $i ] : $m[ $i ][ $j ];
					if ( $cur === $prev ) {
						$run++;
					} else {
						if ( $run >= 5 ) {
							$score += $run - 2;
						}
						$run  = 1;
						$prev = $cur;
					}
				}
				if ( $run >= 5 ) {
					$score += $run - 2;
				}
			}
		}
		// Rule 2: 2x2 blocks.
		for ( $r = 0; $r < $size - 1; $r++ ) {
			for ( $c = 0; $c < $size - 1; $c++ ) {
				$v = $m[ $r ][ $c ];
				if ( $v === $m[ $r ][ $c + 1 ] && $v === $m[ $r + 1 ][ $c ] && $v === $m[ $r + 1 ][ $c + 1 ] ) {
					$score += 3;
				}
			}
		}
		// Rule 3: finder-like patterns.
		$pat_a = array( 1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0 );
		$pat_b = array( 0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1 );
		for ( $r = 0; $r < $size; $r++ ) {
			for ( $c = 0; $c <= $size - 11; $c++ ) {
				$ra = $rb = $ca = $cb = true; // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments
				for ( $k = 0; $k < 11; $k++ ) {
					$h = $m[ $r ][ $c + $k ] ? 1 : 0;
					$v = $m[ $c + $k ][ $r ] ? 1 : 0;
					$ra = $ra && $h === $pat_a[ $k ];
					$rb = $rb && $h === $pat_b[ $k ];
					$ca = $ca && $v === $pat_a[ $k ];
					$cb = $cb && $v === $pat_b[ $k ];
				}
				$score += 40 * ( (int) $ra + (int) $rb + (int) $ca + (int) $cb );
			}
		}
		// Rule 4: dark/light balance.
		$dark = 0;
		foreach ( $m as $row ) {
			foreach ( $row as $cell ) {
				$dark += $cell ? 1 : 0;
			}
		}
		$score += intdiv( abs( $dark * 20 - $size * $size * 10 ), $size * $size ) * 10;
		return $score;
	}

	/* Reed-Solomon over GF(256) with polynomial 0x11D. */

	private static function gf_init() {
		if ( self::$exp ) {
			return;
		}
		$x = 1;
		for ( $i = 0; $i < 255; $i++ ) {
			self::$exp[ $i ] = $x;
			self::$log[ $x ] = $i;
			$x <<= 1;
			if ( $x & 0x100 ) {
				$x ^= 0x11D;
			}
		}
		for ( $i = 255; $i < 512; $i++ ) {
			self::$exp[ $i ] = self::$exp[ $i - 255 ];
		}
	}

	private static function gf_mul( $a, $b ) {
		if ( 0 === $a || 0 === $b ) {
			return 0;
		}
		return self::$exp[ self::$log[ $a ] + self::$log[ $b ] ];
	}

	private static function rs_ecc( array $data, $n ) {
		self::gf_init();
		$gen = array( 1 );
		for ( $i = 0; $i < $n; $i++ ) {
			$next = array_fill( 0, count( $gen ) + 1, 0 );
			foreach ( $gen as $j => $g ) {
				$next[ $j ]     ^= $g;
				$next[ $j + 1 ] ^= self::gf_mul( $g, self::$exp[ $i ] );
			}
			$gen = $next;
		}
		$res = array_merge( $data, array_fill( 0, $n, 0 ) );
		$len = count( $data );
		for ( $i = 0; $i < $len; $i++ ) {
			$coef = $res[ $i ];
			if ( 0 !== $coef ) {
				for ( $j = 0; $j <= $n; $j++ ) {
					$res[ $i + $j ] ^= self::gf_mul( $gen[ $j ], $coef );
				}
			}
		}
		return array_slice( $res, $len );
	}
}
