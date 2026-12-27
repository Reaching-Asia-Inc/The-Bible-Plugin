<?php
/**
 * Adds a direct-access guard to every PHP file under a folder that runs code
 * when it is loaded, for the WordPress.org build (bin/build-wporg.sh).
 *
 * Plugin Check reports missing_direct_file_access_protection for any file that
 * does more than declare classes, interfaces or traits (functions files
 * included) without first checking ABSPATH. In vendor-scoped/ those are the libraries' bootstrap and
 * functions files, polyfill stubs, data files that return an array, and
 * Composer's own autoloaders. Composer writes the autoloaders with
 * dump-autoload after php-scoper has run, so a scoper patcher never sees them:
 * this runs over the copied build instead, and covers both.
 *
 * Composer's vendor-scoped/autoload.php is also rewritten without its PHP 5.6
 * check, which writes to STDERR and echoes an unescaped message (Plugin Check
 * flags both) and can never fire, since the plugin requires PHP 7.4.
 *
 * Usage: php bin/add-abspath-guards.php <folder>
 * Prints each file it guards, and exits 1 if a file needs a guard it cannot add.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

const BIBLE_PLUGIN_ABSPATH_GUARD = "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n";

/**
 * Whether Plugin Check wants the file guarded: it has a statement outside any
 * block that isn't a namespace, use, declare or class-like declaration.
 * Function declarations count too, as Plugin Check flags functions files.
 *
 * @param array $tokens token_get_all() output.
 *
 * @return bool
 */
function bible_plugin_runs_top_level_code( array $tokens ): bool {
	$declarations = [ T_NAMESPACE, T_USE, T_DECLARE, T_CLASS, T_INTERFACE, T_TRAIT, T_ABSTRACT, T_FINAL ];
	foreach ( [ 'T_ENUM', 'T_READONLY', 'T_ATTRIBUTE' ] as $name ) {
		if ( defined( $name ) ) {
			$declarations[] = constant( $name );
		}
	}
	$ignored = [ T_OPEN_TAG, T_CLOSE_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ];

	$depth           = 0;
	$statement_start = true;
	// A braced namespace's own block is the top level of its code.
	$namespace_depths = [];
	$pending_namespace = false;

	foreach ( $tokens as $token ) {
		$id   = is_array( $token ) ? $token[0] : null;
		$text = is_array( $token ) ? $token[1] : $token;

		if ( in_array( $id, $ignored, true ) ) {
			continue;
		}
		if ( T_INLINE_HTML === $id ) {
			if ( '' === trim( $text ) ) {
				continue;
			}
			return true;
		}
		if ( '{' === $text || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
			$depth++;
			if ( $pending_namespace ) {
				$namespace_depths[] = $depth;
				$pending_namespace  = false;
				$statement_start    = true;
			}
			continue;
		}
		if ( '}' === $text ) {
			if ( in_array( $depth, $namespace_depths, true ) ) {
				$namespace_depths = array_diff( $namespace_depths, [ $depth ] );
			}
			$depth--;
			$statement_start = $statement_start || in_array( $depth, array_merge( [ 0 ], $namespace_depths ), true );
			continue;
		}

		$top_level = 0 === $depth || in_array( $depth, $namespace_depths, true );
		if ( ! $top_level ) {
			continue;
		}
		if ( ';' === $text ) {
			$statement_start   = true;
			$pending_namespace = false;
			continue;
		}
		if ( $statement_start ) {
			$statement_start = false;
			if ( T_NAMESPACE === $id ) {
				$pending_namespace = true;
				continue;
			}
			if ( in_array( $id, $declarations, true ) ) {
				continue;
			}
			return true;
		}
	}

	return false;
}

/**
 * Returns the file with the guard inserted as early as PHP allows: after any
 * declare() and the namespace statement (which must come first), or inside
 * the first braced namespace. Returns null when there is nowhere safe to put it
 * (the file starts with inline HTML).
 *
 * @param string $contents The file's contents.
 *
 * @return string|null
 */
function bible_plugin_insert_abspath_guard( string $contents ): ?string {
	$tokens = token_get_all( $contents );
	if ( ! isset( $tokens[0] ) || ! is_array( $tokens[0] ) || T_OPEN_TAG !== $tokens[0][0] ) {
		return null;
	}

	$offset = strlen( $tokens[0][1] );
	$count  = count( $tokens );
	$i      = 1;

	$skip = function () use ( &$i, &$offset, $tokens, $count ) {
		while ( $i < $count && is_array( $tokens[ $i ] ) && in_array( $tokens[ $i ][0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
			$offset += strlen( $tokens[ $i ][1] );
			$i++;
		}
	};
	// Moves past the statement starting at $i, up to and including its ";" or "{".
	$consume = function () use ( &$i, &$offset, $tokens, $count ): string {
		while ( $i < $count ) {
			$text    = is_array( $tokens[ $i ] ) ? $tokens[ $i ][1] : $tokens[ $i ];
			$offset += strlen( $text );
			$i++;
			if ( ';' === $text || '{' === $text ) {
				return $text;
			}
		}
		return '';
	};

	$skip();
	while ( $i < $count && is_array( $tokens[ $i ] ) && T_DECLARE === $tokens[ $i ][0] ) {
		$consume();
		$skip();
	}
	if ( $i < $count && is_array( $tokens[ $i ] ) && T_NAMESPACE === $tokens[ $i ][0] ) {
		$consume();
	}

	return substr( $contents, 0, $offset ) . "\n" . BIBLE_PLUGIN_ABSPATH_GUARD . substr( $contents, $offset );
}

$root = $argv[1] ?? '';
if ( '' === $root || ! is_dir( $root ) ) {
	fwrite( STDERR, "Usage: php bin/add-abspath-guards.php <folder>\n" );
	exit( 2 );
}
$root = rtrim( $root, '/' );

// Composer's autoload.php, without the PHP 5.6 check.
$autoload = $root . '/autoload.php';
if ( is_file( $autoload ) && preg_match( '/return (ComposerAutoloaderInit\w+)::getLoader\(\);/', (string) file_get_contents( $autoload ), $match ) ) {
	file_put_contents(
		$autoload,
		"<?php\n\n// autoload.php @generated by Composer, trimmed for the WordPress.org build (bin/add-abspath-guards.php).\n\n"
		. BIBLE_PLUGIN_ABSPATH_GUARD
		. "\nrequire_once __DIR__ . '/composer/autoload_real.php';\n\nreturn {$match[1]}::getLoader();\n"
	);
	echo "rewrote autoload.php\n";
}

$failed = [];
$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}
	$path     = $file->getPathname();
	$contents = (string) file_get_contents( $path );
	// php-scoper writes a library's own guard fully qualified, as
	// `if (!\defined('ABSPATH'))`. Plugin Check doesn't recognize that form
	// (the backslash between ! and defined), so it reports the file as
	// unguarded: rewrite it to the plain form it looks for.
	$unqualified = preg_replace( '/!\s*\\\\defined\s*\(\s*([\'"])(ABSPATH|WPINC)\1\s*\)/', "! defined( '$2' )", $contents );
	if ( null !== $unqualified && $unqualified !== $contents ) {
		file_put_contents( $path, $unqualified );
		$contents = $unqualified;
		echo 'unqualified the guard in ' . substr( $path, strlen( $root ) + 1 ) . "\n";
	}
	if ( preg_match( '/defined\s*\(\s*[\'"]ABSPATH[\'"]\s*\)/', $contents ) ) {
		continue;
	}
	if ( ! bible_plugin_runs_top_level_code( token_get_all( $contents ) ) ) {
		continue;
	}
	$guarded = bible_plugin_insert_abspath_guard( $contents );
	$relative = substr( $path, strlen( $root ) + 1 );
	if ( null === $guarded ) {
		$failed[] = $relative;
		continue;
	}
	file_put_contents( $path, $guarded );
	echo "guarded {$relative}\n";
}

if ( $failed ) {
	fwrite( STDERR, "Could not add a guard to:\n  " . implode( "\n  ", $failed ) . "\n" );
	exit( 1 );
}
