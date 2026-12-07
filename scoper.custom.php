<?php

/**
 * WordPress global function are already exposed by wpify/scoper.
 * We still need to expose laravel helpers to keep them
 * from being namespaced.
 *
 * @param array $config
 *
 * @return array
 */
function customize_php_scoper_config( array $config ): array {
    $config['patchers'] = $config['patchers'] ?? [];
    $config['patchers'][] = 'bible_plugin_explicit_nullable_patcher';

    return $config;
}

/**
 * PHP 8.4 deprecates implicitly nullable parameters (`Type $x = null`).
 * Several dependencies still declare them (league/plates 3.5, opis/closure,
 * league/route, codezone/wp-support), and their fixed releases need PHP 8,
 * while the plugin supports PHP 7.4. So, while scoping, rewrite them as
 * explicitly nullable (`?Type $x = null`), which PHP 7.1+ accepts and
 * behaves identically.
 *
 * Only typed parameters directly after "(" or "," are touched; already
 * nullable, union, `mixed` and untyped parameters are left alone.
 *
 * @param string $file_path The file being scoped.
 * @param string $prefix    The scoping namespace prefix.
 * @param string $contents  The file's scoped contents.
 *
 * @return string
 */
function bible_plugin_explicit_nullable_patcher( string $file_path, string $prefix, string $contents ): string {
    if ( substr( $file_path, -4 ) !== '.php' || strpos( $contents, '= null' ) === false ) {
        return $contents;
    }

    return (string) preg_replace_callback(
        '/([(,]\s*)((?:\\\\?[A-Za-z_][A-Za-z0-9_]*)(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*)(\s+&?\s*(?:\.\.\.)?\$[A-Za-z_][A-Za-z0-9_]*\s*=\s*null\b)/',
        function ( array $match ): string {
            if ( in_array( strtolower( ltrim( $match[2], '\\' ) ), [ 'mixed', 'null' ], true ) ) {
                return $match[0];
            }
            return $match[1] . '?' . $match[2] . $match[3];
        },
        $contents
    );
}
