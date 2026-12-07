<?php
/**
 * Build script to package production-ready WordPress plugin ZIP with normalized forward slashes
 * and explicit directory entries for 100% compatibility across Linux/Windows hosting environments.
 */

$base_dir = __DIR__;
$dest_zip = $base_dir . '/indianagri-quiz-engine.zip';
$slug     = 'indianagri-quiz-engine';

/**
 * Minify CSS safely while preserving strings and calc() operators.
 */
function iaq_minify_css( $css ) {
	// Remove comments.
	$css = preg_replace( '!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css );
	// Collapse whitespace.
	$css = preg_replace( '/\s+/', ' ', $css );
	// Trim around structural tokens (preserve spaces around parentheses for @media and + / - in calc()).
	$css = preg_replace( '/\s*([\{\};,])\s*/', '$1', $css );
	$css = preg_replace( '/([a-zA-Z0-9\-\_])\s*:\s*/', '$1:', $css );
	// Remove trailing semicolon before closing brace.
	$css = str_replace( ';}', '}', $css );
	return trim( $css );
}

/**
 * Safely minify JS by stripping comments and redundant indentation/blank lines
 * while preserving strings, template literals, regex literals, and statement newlines (ASI-safe).
 */
function iaq_minify_js( $js ) {
	$len   = strlen( $js );
	$out   = '';
	$i     = 0;
	$state = 'code'; // code, sq, dq, bt, line_comment, block_comment, regex, regex_class
	$prev_sig = '';

	while ( $i < $len ) {
		$ch   = $js[ $i ];
		$next = ( $i + 1 < $len ) ? $js[ $i + 1 ] : '';

		if ( 'code' === $state ) {
			if ( "'" === $ch ) {
				$state = 'sq';
				$out  .= $ch;
				$prev_sig = $ch;
			} elseif ( '"' === $ch ) {
				$state = 'dq';
				$out  .= $ch;
				$prev_sig = $ch;
			} elseif ( '`' === $ch ) {
				$state = 'bt';
				$out  .= $ch;
				$prev_sig = $ch;
			} elseif ( '/' === $ch && '/' === $next ) {
				$state = 'line_comment';
				$i++;
			} elseif ( '/' === $ch && '*' === $next ) {
				$state = 'block_comment';
				$i++;
			} elseif ( '/' === $ch ) {
				// Heuristic for regex literal vs division operator.
				$is_regex = ( '' === $prev_sig || false !== strpos( '(,=:[!&|?{};~+-*%^<>', $prev_sig ) );
				if ( $is_regex ) {
					$state = 'regex';
				}
				$out .= $ch;
				$prev_sig = '/';
			} else {
				$out .= $ch;
				if ( ! ctype_space( $ch ) ) {
					$prev_sig = $ch;
				}
			}
		} elseif ( 'sq' === $state ) {
			$out .= $ch;
			if ( '\\' === $ch && $i + 1 < $len ) {
				$out .= $js[ ++$i ];
			} elseif ( "'" === $ch ) {
				$state = 'code';
			}
		} elseif ( 'dq' === $state ) {
			$out .= $ch;
			if ( '\\' === $ch && $i + 1 < $len ) {
				$out .= $js[ ++$i ];
			} elseif ( '"' === $ch ) {
				$state = 'code';
			}
		} elseif ( 'bt' === $state ) {
			$out .= $ch;
			if ( '\\' === $ch && $i + 1 < $len ) {
				$out .= $js[ ++$i ];
			} elseif ( '`' === $ch ) {
				$state = 'code';
			}
		} elseif ( 'regex' === $state ) {
			$out .= $ch;
			if ( '\\' === $ch && $i + 1 < $len ) {
				$out .= $js[ ++$i ];
			} elseif ( '[' === $ch ) {
				$state = 'regex_class';
			} elseif ( '/' === $ch ) {
				$state = 'code';
			}
		} elseif ( 'regex_class' === $state ) {
			$out .= $ch;
			if ( '\\' === $ch && $i + 1 < $len ) {
				$out .= $js[ ++$i ];
			} elseif ( ']' === $ch ) {
				$state = 'regex';
			}
		} elseif ( 'line_comment' === $state ) {
			if ( "\n" === $ch ) {
				$state = 'code';
				$out  .= "\n";
			}
		} elseif ( 'block_comment' === $state ) {
			if ( '*' === $ch && '/' === $next ) {
				$state = 'code';
				$out  .= ' ';
				$i++;
			}
		}
		$i++;
	}

	// Trim leading/trailing spaces on each line and remove blank lines.
	$lines     = explode( "\n", str_replace( "\r\n", "\n", $out ) );
	$compact   = array();
	foreach ( $lines as $line ) {
		$trimmed = trim( $line );
		if ( '' !== $trimmed ) {
			$compact[] = $trimmed;
		}
	}
	return implode( "\n", $compact );
}

// Generate fresh minified production assets before packaging.
$css_pairs = array(
	'assets/css/frontend.css' => 'assets/css/frontend.min.css',
	'assets/css/admin.css'    => 'assets/css/admin.min.css',
);
foreach ( $css_pairs as $src => $dst ) {
	$src_path = $base_dir . '/' . $src;
	$dst_path = $base_dir . '/' . $dst;
	if ( file_exists( $src_path ) ) {
		file_put_contents( $dst_path, iaq_minify_css( file_get_contents( $src_path ) ) );
	}
}

$js_pairs = array(
	'assets/js/quiz-engine.js' => 'assets/js/quiz-engine.min.js',
	'assets/js/admin.js'       => 'assets/js/admin.min.js',
);
foreach ( $js_pairs as $src => $dst ) {
	$src_path = $base_dir . '/' . $src;
	$dst_path = $base_dir . '/' . $dst;
	if ( file_exists( $src_path ) ) {
		file_put_contents( $dst_path, iaq_minify_js( file_get_contents( $src_path ) ) );
	}
}

if ( file_exists( $dest_zip ) ) {
	unlink( $dest_zip );
}

$zip = new ZipArchive();
if ( $zip->open( $dest_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) {
	fwrite( STDERR, "Error: Cannot create zip archive at {$dest_zip}\n" );
	exit( 1 );
}

// 1. Explicitly declare root directory entry
$zip->addEmptyDir( $slug );

// 2. Add top-level root files
$files = array(
	'indianagri-quiz-engine.php',
	'uninstall.php',
	'readme.txt',
);

foreach ( $files as $file ) {
	$zip->addFile( $base_dir . '/' . $file, $slug . '/' . $file );
}

// 3. Add subdirectories and nested files with forward slashes
$directories = array( 'includes', 'templates', 'assets' );

foreach ( $directories as $dir_name ) {
	$full_path = $base_dir . '/' . $dir_name;
	$zip->addEmptyDir( $slug . '/' . $dir_name );

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $full_path, RecursiveDirectoryIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST
	);

	foreach ( $iterator as $item ) {
		$sub_path = str_replace( '\\', '/', substr( $item->getPathname(), strlen( $base_dir ) + 1 ) );
		if ( $item->isDir() ) {
			$zip->addEmptyDir( $slug . '/' . $sub_path );
		} else {
			$zip->addFile( $item->getPathname(), $slug . '/' . $sub_path );
		}
	}
}

$zip->close();
echo "Plugin successfully packaged into: " . basename( $dest_zip ) . " (Size: " . filesize( $dest_zip ) . " bytes)\n";


