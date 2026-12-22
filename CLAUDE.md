# JPKCom CF7 Upload Path – Developer Reference

## Plugin Overview

Hardens Contact Form 7 by defining `WPCF7_UPLOADS_TMP_DIR` to a protected `.ht.private` directory inside `wp-content`, and by writing the HTTP access guards for that directory itself.

> **Wording note:** the directory is *inside* the document root, not outside it — `wp-content` is web-served. What makes it unreachable is the access guards plus the dot-segment prefix, not its location. Earlier revisions of this file claimed "out of the web root"; that was wrong and is worth not reintroducing.

- **Text Domain:** `jpkcom-cf7-upload-path` (no header declared, defaults to slug; only used by the shared updater)
- **Requires Plugins:** `contact-form-7`
- **Min PHP:** 8.3 | **Min WP:** 6.9
- **Network:** network-active (`Network: true`)

---

## Architecture

```
Main file (jpkcom-cf7-upload-path.php)
├── declare(strict_types=1)
├── Plugin header (Requires Plugins: contact-form-7, Network: true)
├── JPKCOM_CF7_UPLOAD_PATH_VERSION constant
├── init @ priority 5: boot JPKComGitPluginUpdater
├── define WPCF7_UPLOADS_TMP_DIR = WP_CONTENT_DIR . '/.ht.private/uploads/wpcf7_uploads' (guarded)
├── jpkcom_cf7_upload_path_guard_files()   → .htaccess / index.php / web.config bodies
├── jpkcom_cf7_upload_path_target()        → the configured path, resolved like CF7 does
├── jpkcom_cf7_upload_path_protect_dir()   → mkdir + containment check + write missing guards; false = try again
├── register_activation_hook               → write guards on activation
└── wpcf7_init @ priority 20               → re-verify once a day, after a failure once an hour (after CF7's own init)
```

---

## Behaviour

| Constant defined | Value | Effect |
|------------------|-------|--------|
| `WPCF7_UPLOADS_TMP_DIR` | `WP_CONTENT_DIR . '/.ht.private/uploads/wpcf7_uploads'` | CF7 stores temp uploads in a guarded directory (inside the web root) |

The define is guarded with `! defined()` so an existing definition is not overwritten; no intermediate global-scope variable is used.

**A relative value means `wp-content/<value>`.** CF7 resolves the constant with `path_join( WP_CONTENT_DIR, … )` (`wpcf7_upload_tmp_dir()`, `includes/file.php:325` in 6.2.6); `jpkcom_cf7_upload_path_target()` does the same. Up to 1.0.12 the plugin used the value as it was, i.e. relative to the current directory.

**The transient `jpkcom_cf7_upload_path_guarded` holds the path it stands for** (up to 1.0.12: `true`), so a changed path and an update are checked at once. It lives a day, or an hour if a guard could not be written.

---

## Constants

| Constant | Value | Purpose |
|----------|-------|---------|
| `JPKCOM_CF7_UPLOAD_PATH_VERSION` | matches the header `Version:` | Plugin version (sync with header/README/phpdoc.xml) |
| `WPCF7_UPLOADS_TMP_DIR` | path | CF7 temporary upload directory (consumed by Contact Form 7) |

---

## File Structure

```
jpkcom-cf7-upload-path/
├── jpkcom-cf7-upload-path.php    ← Main: header, constant, CF7 path define, updater bootstrap
├── includes/
│   └── class-plugin-updater.php  ← GitHub auto-updater (namespace: JPKComCf7UploadPathGitUpdate)
├── tests/                        ← Run by CI, excluded from the release ZIP
├── .github/workflows/release.yml ← Build ZIP, manifest, PHPDoc, deploy to gh-pages (on tag push)
├── phpdoc.xml                    ← phpDocumentor config
├── README.md                     ← Public readme (source for the WP plugin modal)
├── CLAUDE.md                     ← This file
├── LICENSE                       ← GPL-2.0-or-later
└── .gitignore
```

---

## Plugin Updater

**Family updates (updater 1.5.0).** WordPress only runs the code of active plugins, so the updater copy inside an inactive JPKCom plugin never runs and that plugin was never offered an update. Since 1.5.0 every copy registers in a shared registry (`$GLOBALS['jpkcom_git_updater_registry']`); the copy with the highest `UPDATER_VERSION` is elected leader (ties: the first registered) and serves every installed JPKCom plugin, active or inactive. A plugin counts as JPKCom when its Plugin URI is `https://github.com/JPKCom/<slug>` and it sits in the canonical `<slug>/<slug>.php` layout. The leader provides the update rows with icons, "View details" and the SHA-256 gate (`upgrader_pre_download` at priority `PHP_INT_MAX - 100`, which also hashes a package an earlier filter supplied instead of trusting it). All other 1.5+ copies stay passive; a plugin whose pre-1.5 copy is loaded keeps serving itself and the leader leaves it alone.
- Package URLs are removed before the update transient is stored (`pre_set_site_transient_update_plugins`) and re-injected on read. A request in which no 1.5+ copy is loaded therefore finds an empty package and core refuses the update ("Update package not available") instead of installing an unverified ZIP.
- Version-control checkouts (`.git`, `.svn`, `.hg`, `.bzr` as a directory **or a file** - in a Git worktree or submodule `.git` is a file; since updater 1.5.1, like WordPress 7.2's automatic updater; only the plugin's own directory, not its parents; core's `automatic_updates_is_vcs_checkout` filter applies) and renamed folders (e.g. `<slug>-main`) are told about a new release but never get a package (core shows "Automatic update is unavailable for this plugin", and the gate refuses an update through a stale row with core's `no_package` error): an update would wipe the working tree, or unpack into `<slug>/` and orphan the active plugin.
- Installs without a plugin name (`wp plugin install <url>`, the details modal) are claimed by the asset's file name `<slug>.zip`, as in 1.4, so every URL GitHub serves for a release asset (`releases/latest/download/`, any case, `www.`, `http`, a query string) must match the manifest checksum.
- Manifests are fetched while rendering update data only for users with `update_plugins`, in cron and in WP-CLI; an interactive request fetches at most 5 uncached manifests, and a host breaker (`jpk_git_update_host_fail`, 15 min) stops further reads after a transport error, a 429/5xx or a fetch slower than 3 s. Installs, updates and the details modal always may fetch. The manifest cache (`jpk_git_update_<md5(slug)>`, shared with older copies) lives 24–30 h, spread per plugin.
- Multisite: at least one JPKCom plugin with updater 1.5+ must be network-active or active on the main site. A plugin that is active only on a subsite cannot serve updates (nothing is offered; nothing unverified is installed).
- Covered by `tests/test-updater-family.php`, identical in every JPKCom plugin (173 checks, red against 1.4.0; the three Git-worktree checks are red against 1.5.0). Measured live on WordPress 7.1.3, single site and multisite.

- **Namespace:** `JPKComCf7UploadPathGitUpdate\JPKComGitPluginUpdater`
- **Manifest URL:** `https://jpkcom.github.io/jpkcom-cf7-upload-path/plugin_jpkcom-cf7-upload-path.json`
- Shared JPKCom updater (downstream copy of upstream `jpkcom-post-filter`; do not edit per-plugin). SHA256 verification, `wp_safe_remote_get()`, URL validation, race-condition lock, 24 h cache, timing-safe `hash_equals()`. Checksum verification is **mandatory**: a missing or unfetchable `checksum_sha256` aborts the update instead of installing unverified code. The verified temp file is returned from `upgrader_pre_download`, so WordPress installs exactly the bytes that were hashed (no second download). Failed manifest fetches are negatively cached for 1 h.
- Hooks: `plugins_api`, `site_transient_update_plugins`, `pre_set_site_transient_update_plugins` (priority `PHP_INT_MAX`), `upgrader_process_complete`, `deleted_plugin`, `upgrader_pre_download` (priority `PHP_INT_MAX - 100`).

---

## Release Workflow

**Actions are pinned to commit SHAs.** Every `uses:` line in `.github/workflows/` references a 40-character commit SHA instead of a tag (`@v4`), with the version as a trailing comment. A tag is a movable pointer and can be repointed; a SHA cannot. Since the release workflow builds the plugin ZIP **and** the SHA256 checksum the auto-updater trusts, a compromised action would ship a tampered ZIP together with a matching checksum — the checksum secures the transport, the pinning secures the build. `.github/dependabot.yml` keeps the pins current weekly in one combined PR; when updating, always change the SHA *and* the version comment together.

**CI** (`.github/workflows/ci.yml`) runs on every pull request *and* on every push to `main` — a required status check only covers pull requests, so a direct push with bypass rights would otherwise skip the checks entirely. It runs `php -l` over all PHP files; flags invalid named arguments to internal PHP functions (catches `sprintf(format:, values:)` → `ArgumentCountError`, which `php -l` does not see); validates the YAML of every `.github` file; asserts every action is pinned to a 40-character commit SHA; and executes `tests/test-*.php` where present.

**Dependabot auto-merge** (`.github/workflows/dependabot-auto-merge.yml`) merges only `semver-patch` and `semver-minor`, and only PRs from `dependabot[bot]` in this repo — never from forks. Major updates get a comment and stay manual. Two repo settings are prerequisites, otherwise this is useless or outright dangerous: "Allow auto-merge" must be enabled, and branch protection must list `CI / Lint & Guards` as a **required status check** — without it `gh pr merge --auto` merges *immediately*, since there is nothing left to wait for. Together with `cooldown: default-days: 7` no action release is adopted during its first week.

Triggered by **pushing a `v*` tag**; the workflow creates the GitHub release automatically. Pipeline: setup PHP/Python/Pandoc/GraphViz → README metadata → slug-named ZIP → SHA256 → upload ZIP + `.sha256` → `plugin_<slug>.json` manifest → PHPDoc → deploy to `gh-pages`.

---

## Security Checklist

- `declare(strict_types=1)` in every PHP file
- Guarded constant define (no overwrite, no global-scope leak)
- Upload path resolves under `wp-content/.ht.private` (inside the document root, protected by the guards below)
- Plugin writes its own `.htaccess` / `index.php` / `web.config` into `.ht.private`, and `.htaccess` into the upload dir. Not more there: CF7's `wpcf7_cleanup_upload_files()` runs on every shutdown and deletes everything older than 60 s except `.htaccess`
- Guard writes are containment-checked: nothing is written unless the resolved path is below `WP_CONTENT_DIR`. `wp-content` itself is excluded: an empty constant resolves to it, and a deny rule there would take the site down
- Existing guard files are never overwritten (CF7 maintains its own `.htaccess`; admins may harden further)
- Updater: SHA256 verification + URL validation (audited separately)

### Why the plugin writes its own guards

The protection used to be inherited rather than owned, from two facts this plugin does not control:

1. **Contact Form 7 writes its own `.htaccess`** into the tmp dir (`includes/file.php`, `wpcf7_init_uploads()`), using `Require all denied` with a `Deny from all` fallback. True in CF7 6.1.6, but an implementation detail, not a contract.
2. **Server config denies dot-segments.** This is what actually protects `.ht.private` on nginx, where `.htaccess` is ignored outright (e.g. `location ~ /\. { deny all; }`).

Important: the `.ht.` prefix does **not** by itself trigger Apache's stock `<FilesMatch "^\.ht">` rule. That rule matches the requested *file name*, not the directories above it, so `.ht.private/…/file.pdf` is not covered by it. The prefix helps only where the server denies dot-*paths*.

Measured with an uploaded file and real servers (2026-12): Apache with `AllowOverride All` answers 403, with `AllowOverride None` 200; nginx with a rule for `/\.ht` or all dot paths 403, without one 200 as soon as the nginx user may read the file (CF7 sets uploads to mode 0400).

Writing the guards in this plugin makes the protection a property of the plugin. On nginx, `.htaccess` still does nothing — there the dot-segment rule (or an explicit `location` deny) remains the real control.

---

## Tests

`php tests/test-guards.php` runs without WordPress on a real temporary directory, one PHP process per scenario: default, relative, absolute, empty and outside paths, a directory that cannot be created, and the transient of an older version. Red against 1.0.12.

---

## Release Checklist

1. Bump version in: header `Version:` + `Stable tag:`, `JPKCOM_CF7_UPLOAD_PATH_VERSION`, `README.md`, `phpdoc.xml`
2. Add a `### x.y.z` block to `## Changelog` in `README.md`
3. Commit, tag `vx.y.z`, push the tag → the workflow builds and publishes everything
