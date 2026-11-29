# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with plugins in this directory.

## Overview

Each subdirectory here is a self-contained WordPress plugin deployed to **flc.pca.org**, with its own `CLAUDE.md` and `README.md` covering that plugin's architecture and usage. This file covers conventions shared across all plugins.

- `flc-anniversaries/` — displays club member milestone anniversaries for the current month (pure PHP, no build step)
- `flc-file-include/` — Gutenberg block that includes HTML files from a server-side directory (React/Gutenberg block with `@wordpress/scripts` build toolchain)

## Build Commands (plugins with a JS build step)

Run from within the plugin directory (e.g., `cd flc-file-include`):

```bash
npm install         # Install dependencies
npm run build       # Production build -> build/
npm run start       # Watch mode for development
npm run lint:js     # ESLint
npm run lint:css    # Stylelint
npm test            # PHPUnit (run `composer install` first)
npm run plugin:zip  # Build and package plugin as a .zip (excludes dev files)
```

Both plugins share the same layout: `includes/` for PHP classes, `src/` → `build/` for the block, `tests/` for PHPUnit (with fixtures under `tests/fixtures/` or `data/`), and `uninstall.php` to clean up options/tables. `vendor/` and `build/` are generated and not committed.

## PHP Version

Production runs PHP 8.4. Each plugin's header declares `Requires PHP: 8.4`, and `composer.json` requires `php >=8.4` and pins `config.platform.php` to the exact production version (currently `8.4.28`; a bare `8.4` would mean 8.4.0, which PHPUnit 13 rejects). Run tests with PHP 8.4 (`php --version`), and when production's PHP changes, update all three together.

## Versioning

Each plugin keeps its version in the plugin header, a `*_VERSION` constant in the main file (used for asset cache-busting and the updater), `src/block.json`, `package.json` and `package-lock.json`. Change them with `plugins/bin/bump-version.sh <slug> <x.y.z>` rather than by hand. Use a patch (x.y.Z) bump for fixes and a minor (x.Y.0) bump for features.

## Releasing (how the site gets updates)

Releases are built by GitHub Actions and published as **GitHub Releases** in this (public) repo. Each plugin has a built-in updater (`includes/class-updater.php`) that checks those releases, so new versions show up in WordPress under **Dashboard → Updates** and can auto-update. Nothing is listed on WordPress.org.

To release a new version:

```bash
plugins/bin/bump-version.sh flc-anniversaries 2.1.1   # sets the version everywhere, adds a CHANGELOG.md entry
# fill in the new CHANGELOG.md entry; it becomes the release notes
git commit -am "flc-anniversaries 2.1.1" && git push
git tag flc-anniversaries-v2.1.1 && git push origin flc-anniversaries-v2.1.1
```

Pushing the tag runs `.github/workflows/release.yml`. It checks that the tag, every version string, and the changelog agree (`plugins/bin/check-release.sh`), lints, tests, builds the zip, and creates the release `flc-anniversaries-v2.1.1` with `flc-anniversaries-2.1.1.zip` attached. If any check fails, nothing is published. Fix the problem, delete the tag (`git push --delete origin <tag>`), and tag again.

- **Tags** are `<plugin-slug>-v<x.y.z>`. Each plugin's updater only looks at its own tags and takes the highest version, skipping drafts and pre-releases.
- **The site** checks GitHub about twice a day, and the result is cached for 6 hours. Dashboard → Updates → "Check again" skips the cache. Auto-updates are turned on per plugin with the "Enable auto-updates" link on the Plugins screen.
- **Old versions** stay downloadable from their GitHub releases. To roll back, download the older zip and upload it via Plugins → Add New → Upload Plugin, then choose "Replace current with uploaded".
- **CI** (`.github/workflows/ci.yml`) runs the same checks on every push to `main` and on pull requests. It also fails if the plugins' copies of `class-updater.php` or `tests/UpdaterTest.php` differ (ignoring the class name), so edit all copies together.
- **Adding a plugin:** copy `includes/class-updater.php` and `tests/UpdaterTest.php` from an existing plugin and rename the class. Add an `Update URI:` header and register the updater in the main file, add a `CHANGELOG.md`, and add the plugin to the matrix in `ci.yml`.
- **Local zip:** `npm run plugin:zip` (from the plugin directory) still builds `plugins/<slug>.zip` for manual uploads and testing.

## WordPress Plugin Conventions

- Plugin header comment block in the main `.php` file is required for WordPress to recognize the plugin.
- Use `wp_enqueue_*` for assets.
- Use shortcodes or `register_block_type()` for output, not `the_content` filters.
