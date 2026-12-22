# JPKCom CF7 Upload Path

**Plugin Name:** JPKCom CF7 Upload Path  
**Plugin URI:** https://github.com/JPKCom/jpkcom-cf7-upload-path  
**Description:** Changes the default CF7 upload path string to a safe value.  
**Version:** 1.0.12  
**Author:** Jean Pierre Kolb <jpk@jpkc.com>  
**Author URI:** https://www.jpkc.com  
**Contributors:** JPKCom  
**Tags:** Security, Upload, CF7  
**Requires Plugins:** contact-form-7  
**Requires at least:** 6.9  
**Tested up to:** 7.2  
**Requires PHP:** 8.3  
**Network:** true  
**Stable tag:** 1.0.12  
**License:** GPL-2.0-or-later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html  
**Update URI:** https://github.com/JPKCom/jpkcom-cf7-upload-path

Changes the default CF7 upload path string to a safe value.


## Description

Changes the default CF7 upload path string to a safe value.

Contact Form 7 stores the files of a form submission in a temporary directory until the mail is sent, and deletes them at the end of the request. This plugin moves that directory to `wp-content/.ht.private/uploads/wpcf7_uploads` and writes access guards for it: `.htaccess`, `index.php` and `web.config` into `.ht.private`, and `.htaccess` into the upload directory itself. (Contact Form 7 empties the upload directory regularly and only keeps the `.htaccess` there.)

### Protection depends on the server

The directory is inside `wp-content` and therefore inside the web root. What keeps the files from being served:

- **Apache:** the `.htaccess` files, provided that the host allows them (`AllowOverride`). Without that they have no effect.
- **nginx:** ignores `.htaccess`. A rule that denies paths starting with a dot is needed, as many configurations have it:

```nginx
location ~ /\. {
    deny all;
}
```

If you use a rule for certificate validation under `/.well-known/`, keep it before this one.

### Using another directory

Define the path in your `wp-config.php`. The plugin then uses it instead of its own:

```php
define( 'WPCF7_UPLOADS_TMP_DIR', '/absolute/path/to/wp-content/your-custom-tmp-dir' );
```

A relative value such as `your-custom-tmp-dir` means a directory below `wp-content`, as in Contact Form 7. The plugin puts an `.htaccess` into it. Contact Form 7 does not accept a directory outside `wp-content`: it then uses its standard directory in the uploads folder, which this plugin does not guard. Do not use a directory that holds other files: Contact Form 7 deletes everything in it that is older than a minute.

For more details visit: https://contactform7.com/file-uploading-and-attachment/


### Documentation

**API Documentation:** Complete PHPDoc-generated API documentation is available at:
[https://jpkcom.github.io/jpkcom-cf7-upload-path/docs/](https://jpkcom.github.io/jpkcom-cf7-upload-path/docs/)


## Installation

1. In your admin panel, go to 'Plugins' > and click the 'Add New' button.
2. Click Upload Plugin and 'Choose File', then select the Plugin's .zip file. Click 'Install Now'.
3. Make sure 'Contact Form 7' plugin is activated.
4. Click 'Activate' to use the plugin right away.


## Changelog

### 1.1.0 (unreleased)
* Fixed: with a relative path in `WPCF7_UPLOADS_TMP_DIR`, as the README showed it, the plugin created an empty directory in the web root (or in `wp-admin`) and wrote no guards into the one Contact Form 7 really uses below `wp-content`. Both now use the same directory. An empty directory left behind by an earlier version can be deleted by hand
* Fixed: when a guard file could not be written, the plugin waited a full day before trying again. It now tries again after an hour, and at once when the path has changed
* Changed: the upload directory itself only gets an `.htaccess`. Contact Form 7 deleted the `index.php` and `web.config` there within a minute anyway. `.ht.private` above it keeps all three
* Docs: the README explains what the protection depends on (`.htaccess` support on Apache, a rule for dot paths on nginx)
* Fixed: every JPKCom plugin looked up the address of the update server on every page view. That normally takes milliseconds, but while the name service (DNS) of the server did not answer, each plugin delayed every page by up to ten seconds. The lookup now only happens when updates are actually requested (updater 1.5.2)
* Fixed: after a failed request to the update server, "View details" and a clicked update of a JPKCom plugin were refused for up to an hour with a message about a failed security verification, and `wp plugin update <plugin>` answered "already updated". All three now ask the server again, and say that the update information is not available if that is the reason; `wp plugin update <plugin>` then ends with an error (exit code 1) instead of success. The checksum check of every package is unchanged
* Added: "Check again" on the Updates screen now also asks for new versions of the JPKCom plugins. Until now a new release could take up to 30 hours to appear there

### 1.0.12
* Fixed: a JPKCom plugin installed as a Git worktree or submodule, where `.git` is a file rather than a folder, is now recognised as a version-control checkout and is no longer offered the release package, which would have replaced the working tree. WordPress 7.2's own automatic updater checks the same way (updater 1.5.1)
* Changed: `Tested up to` raised to WordPress 7.2 (tested against 7.2-RC6), and tested with WP-CLI 3.0.1

### 1.0.11
* Added: updates for inactive JPKCom plugins. WordPress never runs the code of a deactivated plugin, so its own updater never ran and it was never offered an update. Every JPKCom plugin now ships updater 1.5.0; one copy answers for all installed JPKCom plugins, active or not, with the update row, the icon and "View details". The SHA-256 check applies to an inactive plugin exactly as to an active one. On multisite, at least one JPKCom plugin must be network-active or active on the main site
* Security: the stored list of plugin updates no longer contains JPKCom download URLs; they are added back only while a JPKCom updater is loaded, so a request without one cannot install an unverified package. The checksum check now also verifies a package another plugin supplied instead of accepting it, and recognises every GitHub address of a release file
* Changed: plugins installed as a Git (or other version-control) checkout or in a renamed folder are told about a new release but never updated automatically, because an update would delete the checkout or the renamed folder. Update information is fetched only for users who can update plugins, in WordPress's update cron and in WP-CLI, never for anonymous visitors

### 1.0.10
* Added: a plugin icon. The update manifest now points WordPress to the JPKCom logo, so the Updates screen (Dashboard → Updates) shows it next to this plugin instead of the generic pattern wordpress.org generates from the slug

### 1.0.9
* Security: the plugin header now carries `Update URI: https://github.com/JPKCom/jpkcom-cf7-upload-path`. Without it, WordPress also asks wordpress.org for updates under this plugin's slug, so a same-named plugin published there with a higher version would be offered as an update of this one. With the header, wordpress.org answers nothing for this plugin and updates come only from this repository
* Changed: the updater keeps its manifest cache, its failure marker and its fetch lock in site transients. On multisite the network now fetches the manifest once instead of once per site; on a single site nothing changes. The old per-site entries expire on their own within a day
* Changed: the release workflow downloads phpDocumentor from a fixed GitHub release and verifies its SHA-256 before running it, instead of executing whatever phpdoc.org serves that day. No effect on the shipped plugin
* CI: `shivammathur/setup-php` pinned to 2.40.0

### 1.0.8
* Changed: the update manifest generator now defaults a missing `Network:` header to false instead of true, matching WordPress' own default. No change for this plugin, which declares `Network: true` explicitly
* CI: the lint and guard workflow now also runs on pushes to `main`. It only covered pull requests, so a direct push with bypass rights skipped every check
* Changed: comments, workflow step names and CI output across the repository are now English throughout, and the developer notes in `CLAUDE.md` were translated and trimmed. No effect on the shipped plugin

### 1.0.7
* Changed: `Tested up to` raised to WordPress 7.1
* Changed: the bundled updater's runtime floor now matches the plugin's own minimum. It bailed out below WordPress 6.8 while the plugin header has required 6.9 for several releases, so the check could never fire on a supported installation
* CI: the release manifest's fallback values for `requires` and `tested` now say 6.9 and 7.1. They only apply when the README metadata cannot be read, but a stale fallback would have published a minimum the plugin no longer supports

### 1.0.6
* Added: plugin banners (`assets/banner-1544x500.avif`, `assets/banner-772x250.avif`) — a plain `#3c4955` surface with no lettering. The update manifest already advertised these two URLs, but nothing was published under them, so the plugin card in wp-admin had a broken banner

### 1.0.5
* CI: the release step no longer copies the staging directory into itself, so the ZIP has no empty `jpkcom-cf7-upload-path/jpkcom-cf7-upload-path/` folder
* CI: bumped the pinned GitHub Actions (checkout v7.0.1, setup-python v7.0.0, action-gh-release v3.0.2, fetch-metadata v3.1.0), still pinned to full commit SHAs
* CI: the release ZIP now excludes the development-only `tests/` and `tools/` directories
* CI: security and regression tests now run on every pull request, where a plugin has them

### 1.0.4
* Security: update packages are now verified *before* installation — the verified file is handed to WordPress instead of being downloaded a second time, so the bytes that were checked are the bytes that get installed
* Security: a missing or unfetchable SHA-256 checksum now aborts the update instead of installing unverified code (previously it silently skipped verification)
* Security: pinned every GitHub Action to a full commit SHA and added Dependabot with a 7-day cooldown, so a moved tag can no longer change the release build
* Security: tightened which download the updater claims, so sibling plugins cannot match each other's package
* Fixed: `sprintf()` calls in the updater bound named arguments to a variadic parameter, which raises `ArgumentCountError` on PHP 8.3
* Fixed: the "View Details" modal could fail with a `TypeError` when the manifest omitted `requires_plugins`
* Performance: a failed manifest fetch is now cached for an hour instead of being retried on every admin request
* Added: CI workflow on every pull request (PHP lint, named-argument check, YAML validation, action-pinning guard)
* Security: the plugin now writes its own `.htaccess`, `index.php` and `web.config` into the CF7 upload directory and its `.ht.private` parent instead of relying on Contact Form 7 and server configuration; writes are containment-checked against `WP_CONTENT_DIR` and never overwrite existing files

### 1.0.3
* Added secure self-hosted plugin updates via GitHub with SHA256 checksum verification
* Added an automated release workflow (builds the ZIP, generates the manifest and deploys to gh-pages on tag push)
* Raised the minimum WordPress version to 6.9 and "Tested up to" to WordPress 7.0
* Switched license metadata to the SPDX identifier `GPL-2.0-or-later` with the HTTPS license URI
* Added PHPDoc-generated API documentation, built and deployed to gh-pages on release
* Hardening: enabled `declare(strict_types=1)`, guarded the constant definition and removed the global-scope variable

### 1.0.2
* Version update

### 1.0.1
* Updated README.md

### 1.0.0
* Initial Release
