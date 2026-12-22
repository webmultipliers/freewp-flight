<?php
/**
 * The repository's own rules: what PHPCS and PHPStan can't know.
 *
 * - The version is the same in the plugin header, Freewp\Flight\VERSION
 *   and the top entry of CHANGELOG.md.
 * - Every file under inc/ is loaded by the main plugin file.
 * - Every feature's bootstrap() is called from Freewp\Flight\bootstrap().
 * - Hooks are added only inside a bootstrap() function, so loading a file
 *   hooks nothing.
 * - No closure or arrow function is passed to add_action() or add_filter(),
 *   so every hook can be found and removed.
 * - The Blockstudio the bundled zip carries (bundled/composer.lock) is one
 *   Flight runs on (Dependencies\BLOCKSTUDIO_MIN).
 *
 * Run: php scripts/check.php (composer repo-check). Exits 1 on a failure.
 *
 * @package freewp-flight
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$freewp_flight_root     = dirname( __DIR__ );
$freewp_flight_failures = [];

/**
 * Record a failure.
 *
 * @param string $message What is wrong and where.
 */
function freewp_flight_check_fail( string $message ): void {
	global $freewp_flight_failures;
	$freewp_flight_failures[] = $message;
}

/**
 * Every PHP file under a folder, relative to the root.
 *
 * @param string $root   Repository root.
 * @param string $folder Folder under the root.
 * @return list<string>
 */
function freewp_flight_check_php_files( string $root, string $folder ): array {
	$files    = [];
	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $folder, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $iterator as $file ) {
		if ( $file instanceof SplFileInfo && 'php' === $file->getExtension() ) {
			$files[] = substr( $file->getPathname(), strlen( $root ) + 1 );
		}
	}
	sort( $files );
	return $files;
}

// 1. One version everywhere.
$freewp_flight_main = (string) file_get_contents( $freewp_flight_root . '/freewp-flight.php' );
$freewp_flight_ns   = (string) file_get_contents( $freewp_flight_root . '/inc/namespace.php' );
$freewp_flight_log  = is_file( $freewp_flight_root . '/CHANGELOG.md' ) ? (string) file_get_contents( $freewp_flight_root . '/CHANGELOG.md' ) : '';

preg_match( '/^ \* Version:\s+(\S+)/m', $freewp_flight_main, $freewp_flight_m1 );
preg_match( "/^const VERSION = '([^']+)';/m", $freewp_flight_ns, $freewp_flight_m2 );
preg_match( '/^## (\S+)/m', $freewp_flight_log, $freewp_flight_m3 );

$freewp_flight_versions = [
	'plugin header'                => $freewp_flight_m1[1] ?? '',
	'Freewp\\Flight\\VERSION'      => $freewp_flight_m2[1] ?? '',
	'top entry of CHANGELOG.md'    => $freewp_flight_m3[1] ?? '',
];
foreach ( $freewp_flight_versions as $freewp_flight_where => $freewp_flight_version ) {
	if ( '' === $freewp_flight_version ) {
		freewp_flight_check_fail( "No version found in the {$freewp_flight_where}." );
	}
}
if ( count( array_unique( $freewp_flight_versions ) ) > 1 ) {
	$freewp_flight_list = [];
	foreach ( $freewp_flight_versions as $freewp_flight_where => $freewp_flight_version ) {
		$freewp_flight_list[] = "{$freewp_flight_where} {$freewp_flight_version}";
	}
	freewp_flight_check_fail( 'Versions differ: ' . implode( ', ', $freewp_flight_list ) . '.' );
}

// 2. Every file under inc/ is loaded by the main file.
foreach ( freewp_flight_check_php_files( $freewp_flight_root, 'inc' ) as $freewp_flight_file ) {
	if ( ! str_contains( $freewp_flight_main, "require_once __DIR__ . '/{$freewp_flight_file}';" ) ) {
		freewp_flight_check_fail( "{$freewp_flight_file} is not loaded by freewp-flight.php." );
	}
}

// 3 to 5: read each file's tokens.
$freewp_flight_called = [];
preg_match( '/function bootstrap\(\): void \{(.*?)\n\}/s', $freewp_flight_ns, $freewp_flight_body );
preg_match_all( '/^\s*([A-Za-z\\\\]+)\\\\bootstrap\(\);/m', $freewp_flight_body[1] ?? '', $freewp_flight_calls );
foreach ( $freewp_flight_calls[1] as $freewp_flight_call ) {
	$freewp_flight_called[] = 'Freewp\\Flight\\' . $freewp_flight_call;
}

foreach ( array_merge( [ 'freewp-flight.php', 'uninstall.php' ], freewp_flight_check_php_files( $freewp_flight_root, 'inc' ) ) as $freewp_flight_file ) {
	$freewp_flight_tokens    = token_get_all( (string) file_get_contents( $freewp_flight_root . '/' . $freewp_flight_file ) );
	$freewp_flight_namespace = '';
	$freewp_flight_depth     = 0;
	$freewp_flight_function  = '';
	$freewp_flight_fn_depth  = -1;
	$freewp_flight_pending   = '';
	$freewp_flight_count     = count( $freewp_flight_tokens );

	for ( $freewp_flight_i = 0; $freewp_flight_i < $freewp_flight_count; $freewp_flight_i++ ) {
		$freewp_flight_token = $freewp_flight_tokens[ $freewp_flight_i ];

		if ( is_array( $freewp_flight_token ) ) {
			if ( T_NAMESPACE === $freewp_flight_token[0] ) {
				$freewp_flight_namespace = '';
				for ( $freewp_flight_j = $freewp_flight_i + 1; $freewp_flight_j < $freewp_flight_count && ';' !== $freewp_flight_tokens[ $freewp_flight_j ]; $freewp_flight_j++ ) {
					if ( is_array( $freewp_flight_tokens[ $freewp_flight_j ] ) && T_WHITESPACE !== $freewp_flight_tokens[ $freewp_flight_j ][0] ) {
						$freewp_flight_namespace .= $freewp_flight_tokens[ $freewp_flight_j ][1];
					}
				}
			}

			if ( T_FUNCTION === $freewp_flight_token[0] && -1 === $freewp_flight_fn_depth ) {
				for ( $freewp_flight_j = $freewp_flight_i + 1; $freewp_flight_j < $freewp_flight_count; $freewp_flight_j++ ) {
					$freewp_flight_next = $freewp_flight_tokens[ $freewp_flight_j ];
					if ( is_array( $freewp_flight_next ) && T_STRING === $freewp_flight_next[0] ) {
						$freewp_flight_pending = $freewp_flight_next[1];
						break;
					}
					if ( ! is_array( $freewp_flight_next ) || T_WHITESPACE !== $freewp_flight_next[0] ) {
						break;
					}
				}
			}

			if ( T_STRING === $freewp_flight_token[0] && in_array( $freewp_flight_token[1], [ 'add_action', 'add_filter' ], true ) ) {
				$freewp_flight_line = $freewp_flight_token[2];
				if ( 'bootstrap' !== $freewp_flight_function ) {
					freewp_flight_check_fail( "{$freewp_flight_file}:{$freewp_flight_line} adds a hook outside bootstrap()." );
				}
				$freewp_flight_parens = 0;
				for ( $freewp_flight_j = $freewp_flight_i + 1; $freewp_flight_j < $freewp_flight_count; $freewp_flight_j++ ) {
					$freewp_flight_next = $freewp_flight_tokens[ $freewp_flight_j ];
					if ( '(' === $freewp_flight_next ) {
						++$freewp_flight_parens;
					} elseif ( ')' === $freewp_flight_next ) {
						--$freewp_flight_parens;
						if ( 0 === $freewp_flight_parens ) {
							break;
						}
					} elseif ( is_array( $freewp_flight_next ) && in_array( $freewp_flight_next[0], [ T_FUNCTION, T_FN ], true ) ) {
						freewp_flight_check_fail( "{$freewp_flight_file}:{$freewp_flight_line} hooks a closure; use a named function." );
						break;
					}
				}
			}

			if ( in_array( $freewp_flight_token[0], [ T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ], true ) ) {
				++$freewp_flight_depth;
			}
			continue;
		}

		if ( '{' === $freewp_flight_token ) {
			if ( '' !== $freewp_flight_pending ) {
				$freewp_flight_function = $freewp_flight_pending;
				$freewp_flight_fn_depth = $freewp_flight_depth;
				$freewp_flight_pending  = '';
				if ( 'bootstrap' === $freewp_flight_function && 'Freewp\\Flight' !== $freewp_flight_namespace && ! in_array( $freewp_flight_namespace, $freewp_flight_called, true ) ) {
					freewp_flight_check_fail( "{$freewp_flight_namespace}\\bootstrap() is never called from Freewp\\Flight\\bootstrap()." );
				}
			}
			++$freewp_flight_depth;
		} elseif ( '}' === $freewp_flight_token ) {
			--$freewp_flight_depth;
			if ( $freewp_flight_depth === $freewp_flight_fn_depth ) {
				$freewp_flight_function = '';
				$freewp_flight_fn_depth = -1;
			}
		} elseif ( ';' === $freewp_flight_token && '' !== $freewp_flight_pending && -1 === $freewp_flight_fn_depth ) {
			$freewp_flight_pending = '';
		}
	}
}

// 6. The bundled Blockstudio is new enough.
$freewp_flight_needs = (string) file_get_contents( $freewp_flight_root . '/inc/dependencies/namespace.php' );
$freewp_flight_lock  = json_decode( (string) file_get_contents( $freewp_flight_root . '/bundled/composer.lock' ), true );
preg_match( "/^const BLOCKSTUDIO_MIN = '([^']+)';/m", $freewp_flight_needs, $freewp_flight_min );
$freewp_flight_carried = ltrim( (string) ( array_column( $freewp_flight_lock['packages'] ?? [], 'version', 'name' )['blockstudio/blockstudio'] ?? '' ), 'v' );
if ( '' === $freewp_flight_carried || ! isset( $freewp_flight_min[1] ) || version_compare( $freewp_flight_carried, $freewp_flight_min[1], '<' ) ) {
	freewp_flight_check_fail( "bundled/composer.lock carries Blockstudio '{$freewp_flight_carried}', older than BLOCKSTUDIO_MIN." );
}

if ( [] !== $freewp_flight_failures ) {
	fwrite( STDERR, "Repository check failed:\n- " . implode( "\n- ", $freewp_flight_failures ) . "\n" );
	exit( 1 );
}

echo "Repository check passed.\n";
