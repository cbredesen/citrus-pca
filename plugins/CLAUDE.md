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

Each plugin keeps its version in the plugin header, a `*_VERSION` constant in the main file (used for asset cache-busting), `src/block.json`, and `package.json`. Bump all of them together; use a patch (x.y.Z) bump for fixes.

## Deploying

Package a plugin for upload to WordPress via:

```bash
npm run plugin:zip   # run from within the plugin directory
```

This produces a `.zip` one level up from the plugin directory (i.e. directly in `plugins/`), excluding `node_modules`, `src`, and other dev-only files.

## WordPress Plugin Conventions

- Plugin header comment block in the main `.php` file is required for WordPress to recognize the plugin.
- Use `wp_enqueue_*` for assets.
- Use shortcodes or `register_block_type()` for output, not `the_content` filters.
