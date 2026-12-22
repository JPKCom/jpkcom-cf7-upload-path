<?php
/*
Plugin Name: JPKCom CF7 Upload Path
Plugin URI: https://github.com/JPKCom/jpkcom-cf7-upload-path
Description: Changes the default CF7 upload path string to a safe value.
Version: 1.0.12
Author: Jean Pierre Kolb <jpk@jpkc.com>
Author URI: https://www.jpkc.com
Contributors: JPKCom
Tags: Security, Upload, CF7
Requires Plugins: contact-form-7
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.3
Network: true
Stable tag: 1.0.12
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Update URI: https://github.com/JPKCom/jpkcom-cf7-upload-path
*/

declare(strict_types=1);

if ( ! defined( constant_name: 'WPINC' ) ) {
	die;
}


/**
 * Plugin Constants
 *
 * @since 1.0.3
 */
if ( ! defined( 'JPKCOM_CF7_UPLOAD_PATH_VERSION' ) ) {
    define( 'JPKCOM_CF7_UPLOAD_PATH_VERSION', '1.0.12' );
}


/**
 * Initialize Plugin Updater
 *
 * Loads and initializes the GitHub-based plugin updater with SHA256 checksum verification.
 *
 * @since 1.0.3
 *
 * @return void
 */
add_action( 'init', static function (): void {
    $updater_file = plugin_dir_path( __FILE__ ) . 'includes/class-plugin-updater.php';

    if ( file_exists( $updater_file ) ) {
        require_once $updater_file;

        if ( class_exists( 'JPKComCf7UploadPathGitUpdate\\JPKComGitPluginUpdater' ) ) {
            new \JPKComCf7UploadPathGitUpdate\JPKComGitPluginUpdater(
                plugin_file: __FILE__,
                current_version: JPKCOM_CF7_UPLOAD_PATH_VERSION,
                manifest_url: 'https://jpkcom.github.io/jpkcom-cf7-upload-path/plugin_jpkcom-cf7-upload-path.json'
            );
        }
    }
}, 5 );

/**
 * Move Contact Form 7's temporary uploads into a protected directory.
 *
 * Points `WPCF7_UPLOADS_TMP_DIR` at a `.ht.private` location inside
 * `wp-content`. That is still inside the web root; what keeps the files from
 * being served are the access guards below and server rules for dot paths.
 *
 * @since 1.0.0
 */
if ( ! defined( 'WPCF7_UPLOADS_TMP_DIR' ) ) {
    define( 'WPCF7_UPLOADS_TMP_DIR', WP_CONTENT_DIR . '/.ht.private/uploads/wpcf7_uploads' );
}


/**
 * Access guards written into the upload directories.
 *
 * @since 1.0.4
 *
 * @return array<string, string> Map of file name => file contents.
 */
function jpkcom_cf7_upload_path_guard_files(): array {
    return [
        // Mirrors the syntax Contact Form 7 uses itself: the 2.4+ block is the
        // one that actually applies on current Apache, the 2.2 block is the
        // fallback for hosts without mod_authz_core.
        '.htaccess'  => "# Apache 2.4+\n"
            . "<IfModule authz_core_module>\n    Require all denied\n</IfModule>\n\n"
            . "# Apache 2.2\n"
            . "<IfModule !authz_core_module>\n    Deny from all\n</IfModule>\n",
        // Defeats directory listing where the server would otherwise index it.
        'index.php'  => "<?php\n// Silence is golden.\n",
        'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<configuration>\n  <system.webServer>\n    <authorization>\n"
            . "      <deny users=\"*\" />\n"
            . "    </authorization>\n  </system.webServer>\n</configuration>\n",
    ];
}


/**
 * Ensure the CF7 temporary upload directory carries its own access protection.
 *
 * This plugin picks the upload location, so it should also guarantee that the
 * location is unreachable over HTTP. Until now that guarantee was borrowed from
 * two external facts, neither of which this plugin controls:
 *
 * 1. Contact Form 7 drops its own `.htaccess` into the directory. True today,
 *    but it is CF7's implementation detail, not a contract.
 * 2. Many server configs deny any request path containing a dot-segment, which
 *    is what actually protects the `.ht.private` prefix on nginx — `.htaccess`
 *    is ignored there entirely.
 *
 * Note that the `.ht.` prefix alone does *not* invoke Apache's stock
 * `<FilesMatch "^\.ht">` rule: that matches the requested file name, not the
 * directories above it, so `.ht.private/…/file.pdf` is not covered by it.
 *
 * Writing the guards here makes the protection a property of this plugin
 * instead of an inherited coincidence. Runs on activation and re-verifies once
 * a day, so a deleted guard file heals itself.
 *
 * The upload directory itself only gets the `.htaccess`: Contact Form 7 empties
 * it on every shutdown and spares nothing but that file. The full set goes into
 * the `.ht.private` parent, which Contact Form 7 does not touch.
 *
 * @since 1.0.4
 * @since 1.1.0 Resolves a relative WPCF7_UPLOADS_TMP_DIR like Contact Form 7,
 *              reports whether the guards are in place.
 *
 * @return bool False when a guard is missing and could not be written, so that
 *              it is worth trying again. True when all are there, and also when
 *              the directory is none this plugin guards.
 */
function jpkcom_cf7_upload_path_protect_dir(): bool {
    $target = jpkcom_cf7_upload_path_target();

    if ( ! wp_mkdir_p( $target ) ) {
        return false;
    }

    $content_dir = realpath( WP_CONTENT_DIR );
    $real_target = realpath( $target );

    if ( false === $content_dir || false === $real_target ) {
        return false;
    }

    // Containment check: only ever write below wp-content, even if the constant
    // was defined elsewhere to point somewhere unexpected. wp-content itself is
    // out as well: a deny rule there would take the whole site down.
    $content_dir = rtrim( $content_dir, '/\\' ) . DIRECTORY_SEPARATOR;

    if ( ! str_starts_with( $real_target, $content_dir ) ) {
        return true;
    }

    $guards = jpkcom_cf7_upload_path_guard_files();
    $dirs   = [ $real_target => [ '.htaccess' => $guards['.htaccess'] ] ];

    // Guard the whole subtree this plugin introduces, not just the leaf: the
    // parent '.ht.private' is ours too, and protecting it stops traversal into
    // any sibling directory a future version might add.
    $private_root = realpath( WP_CONTENT_DIR . '/.ht.private' );

    if ( false !== $private_root && str_starts_with( $private_root, $content_dir ) ) {
        $dirs[ $private_root ] = $guards;
    }

    $complete = true;

    foreach ( $dirs as $dir => $files ) {
        foreach ( $files as $name => $contents ) {
            $file = $dir . DIRECTORY_SEPARATOR . $name;

            // Never clobber an existing guard – CF7 maintains its own
            // .htaccess and an administrator may have hardened it further.
            if ( file_exists( $file ) ) {
                continue;
            }

            if ( false === @file_put_contents( $file, $contents, LOCK_EX ) ) {
                $complete = false;
            }
        }
    }

    return $complete;
}


/**
 * The directory Contact Form 7 uses for the configured upload path.
 *
 * Contact Form 7 joins the constant with `wp-content` (`wpcf7_upload_tmp_dir()`
 * in its includes/file.php), so a relative value such as `my-tmp-dir` means
 * `wp-content/my-tmp-dir`. An absolute path stays as it is.
 *
 * @since 1.1.0
 *
 * @return string Absolute path.
 */
function jpkcom_cf7_upload_path_target(): string {
    return path_join( WP_CONTENT_DIR, (string) WPCF7_UPLOADS_TMP_DIR );
}

register_activation_hook( __FILE__, 'jpkcom_cf7_upload_path_protect_dir' );

/**
 * Re-verify the guards periodically without touching the filesystem on every
 * request. The transient read is cheap; the filesystem work happens once a day,
 * or once an hour while a guard cannot be written. The transient holds the
 * directory it stands for, so a changed path is guarded at once.
 *
 * Priority 20 keeps this after CF7's own `wpcf7_init_uploads()` (priority 10),
 * so CF7 creates the directory first and we only fill in what is missing.
 *
 * @since 1.0.4
 */
add_action( 'wpcf7_init', static function (): void {
    $target = jpkcom_cf7_upload_path_target();

    if ( get_transient( 'jpkcom_cf7_upload_path_guarded' ) === $target ) {
        return;
    }

    $complete = jpkcom_cf7_upload_path_protect_dir();

    set_transient( 'jpkcom_cf7_upload_path_guarded', $target, $complete ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
}, 20 );
