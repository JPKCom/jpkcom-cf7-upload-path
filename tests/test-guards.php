<?php
/**
 * Which directory gets which guard files, and when the check runs again.
 *
 * Runs without WordPress on a real temporary directory. The upload path is a
 * constant, so every scenario runs in a PHP process of its own: this file calls
 * itself with the scenario as argument, the child prints what it found.
 *
 * Red against 1.0.12.
 *
 * @package JPKComCf7UploadPath
 */

declare(strict_types=1);

const ALL_GUARDS = [ '.htaccess', 'index.php', 'web.config' ];

if ( isset( $argv[2] ) ) {

	[ , $scenario, $root ] = $argv;

	define( 'WPINC', 'wp-includes' );
	define( 'WP_CONTENT_DIR', $root . '/wp-content' );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );

	$hooks      = [];
	$transients = [];
	$writes     = [];

	function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		global $hooks;
		$hooks[ $hook ][] = $callback;
	}

	function register_activation_hook( string $file, callable $callback ): void {}

	function plugin_dir_path( string $file ): string {
		return dirname( $file ) . '/';
	}

	// As in core: an absolute second part wins.
	function path_join( string $base, string $path ): string {
		return str_starts_with( $path, '/' ) ? $path : rtrim( $base, '/' ) . '/' . $path;
	}

	// As in core: refuses to traverse.
	function wp_mkdir_p( string $target ): bool {
		if ( str_contains( $target, '../' ) ) {
			return false;
		}
		return is_dir( $target ) || @mkdir( $target, 0777, true );
	}

	function get_transient( string $name ): mixed {
		global $transients;
		return $transients[ $name ] ?? false;
	}

	function set_transient( string $name, mixed $value, int $ttl = 0 ): bool {
		global $transients, $writes;
		$transients[ $name ] = $value;
		$writes[]            = $ttl;
		return true;
	}

	mkdir( WP_CONTENT_DIR );
	mkdir( $root . '/cwd' );
	chdir( $root . '/cwd' );

	$paths = [
		'relative'   => 'my-tmp-dir',
		'absolute'   => WP_CONTENT_DIR . '/my-tmp-dir',
		'empty'      => '',
		'dot'        => '.',
		'outside'    => $root . '/elsewhere',
		'unwritable' => null,
		'default'    => null,
		'old-flag'   => null,
	];

	if ( $paths[ $scenario ] !== null ) {
		define( 'WPCF7_UPLOADS_TMP_DIR', $paths[ $scenario ] );
	}

	if ( $scenario === 'unwritable' ) {
		// A file where the directory has to go. Unlike a missing permission this
		// also stops root, which test containers often run as.
		touch( WP_CONTENT_DIR . '/.ht.private' );
	}

	if ( $scenario === 'old-flag' ) {
		$transients['jpkcom_cf7_upload_path_guarded'] = true;
	}

	require dirname( __DIR__ ) . '/jpkcom-cf7-upload-path.php';

	// Two requests.
	foreach ( [ 1, 2 ] as $request ) {
		foreach ( $hooks['wpcf7_init'] as $callback ) {
			$callback();
		}
	}

	$found = [];
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST
	);

	foreach ( $files as $file ) {
		$found[] = substr( $file->getPathname(), strlen( $root ) + 1 );
	}

	sort( $found );
	echo json_encode( [ 'found' => $found, 'ttl' => $writes ] );
	exit( 0 );

}

$pass = 0;
$fail = 0;

function chk( string $label, mixed $expected, mixed $actual ): void {
	global $pass, $fail;

	if ( $expected === $actual ) {
		$pass++;
		echo "  PASS  {$label}\n";
		return;
	}

	$fail++;
	echo "  FAIL  {$label}\n        want: " . json_encode( $expected, JSON_UNESCAPED_SLASHES )
		. "\n        got:  " . json_encode( $actual, JSON_UNESCAPED_SLASHES ) . "\n";
}

/**
 * Run one scenario in a child process and an empty directory.
 *
 * @param string $scenario Scenario name.
 * @return array{found: string[], ttl: int[]} Paths found afterwards and the lifetimes of the stored marks.
 */
function run( string $scenario ): array {
	$root = sys_get_temp_dir() . '/jpkcom-cf7-' . bin2hex( random_bytes( 6 ) );
	mkdir( $root );

	exec( implode( ' ', array_map( escapeshellarg( ... ), [ PHP_BINARY, '-d', 'display_errors=1', __FILE__, $scenario, (string) realpath( $root ) ] ) ) . ' 2>&1', $output );

	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $files as $file ) {
		$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
	}

	rmdir( $root );

	$result = json_decode( implode( "\n", $output ), true );

	return is_array( $result ) ? $result : [ 'found' => $output, 'ttl' => [] ];
}

/**
 * The guard files among the paths found, grouped by directory.
 *
 * @param string[] $found Paths.
 * @return array<string, string[]>
 */
function guards( array $found ): array {
	$guards = [];

	foreach ( $found as $path ) {
		if ( in_array( basename( $path ), ALL_GUARDS, true ) ) {
			$guards[ dirname( $path ) ][] = basename( $path );
		}
	}

	return $guards;
}

echo "Default path\n";
$default = run( 'default' );
chk(
	'.ht.private gets all guards, the upload directory the one Contact Form 7 keeps',
	[
		'wp-content/.ht.private'                       => ALL_GUARDS,
		'wp-content/.ht.private/uploads/wpcf7_uploads' => [ '.htaccess' ],
	],
	guards( $default['found'] )
);
chk( 'the check runs once a day', [ 86400 ], $default['ttl'] );

echo "\nCustom path\n";
$relative = run( 'relative' );
chk( 'a relative path is guarded below wp-content', [ 'wp-content/my-tmp-dir' => [ '.htaccess' ] ], guards( $relative['found'] ) );
chk( 'and leaves nothing in the current directory', [ 'cwd', 'wp-content', 'wp-content/my-tmp-dir', 'wp-content/my-tmp-dir/.htaccess' ], $relative['found'] );
chk( 'an absolute path is guarded', [ 'wp-content/my-tmp-dir' => [ '.htaccess' ] ], guards( run( 'absolute' )['found'] ) );

echo "\nPlaces that must never be locked\n";
chk( 'an empty path does not lock wp-content', [], guards( run( 'empty' )['found'] ) );
chk( 'neither does "."', [], guards( run( 'dot' )['found'] ) );
chk( 'a path outside wp-content is left alone', [], guards( run( 'outside' )['found'] ) );

echo "\nRepeating the check\n";
chk( 'after a failure it runs again within the hour, not on every request', [ 3600 ], run( 'unwritable' )['ttl'] );
chk( 'the mark of an older version does not count', [ 86400 ], run( 'old-flag' )['ttl'] );

printf( "\n  %d passed, %d failed\n", $pass, $fail );

exit( $fail > 0 ? 1 : 0 );
