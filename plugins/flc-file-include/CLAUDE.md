# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

A WordPress plugin providing a Gutenberg block that includes an HTML file from a server-side directory. The block offers two modes:
- **Latest**: auto-selects the newest file in the configured directory
- **File selector**: lets the editor pick a specific file from the configured directory

The plugin strips `<html>`, `<head>`, and `<body>` wrapper tags and injects only the sanitized inner body content.

## Plugin Structure

```
flc-file-include/
├── flc-file-include.php          # Main plugin file: version constant, directory getters, block + REST registration
├── uninstall.php                 # Deletes the directory option and cached update data on plugin deletion
├── CHANGELOG.md                  # One "## x.y.z" entry per release; becomes the GitHub release notes
├── src/                          # Block editor source (block.json, edit.js, save.js, index.js) -> build/
├── assets/frontend.css           # Scoped front-end styles for included content
├── includes/
│   ├── class-file-scanner.php    # Lists .html/.htm files in the directory, newest first; REST callback
│   ├── class-block-renderer.php  # render_callback: resolves path, extracts body, sanitizes
│   ├── class-settings-page.php   # Settings > File Include
│   └── class-updater.php         # Updates from GitHub Releases (shared; see plugins/CLAUDE.md "Releasing")
├── tests/                        # PHPUnit tests; fixtures/ holds sample HTML (never deployed)
└── build/                        # Compiled JS (generated, not committed)
```

## Architecture

**Dynamic block pattern**: `save.js` returns `null`; all rendering is server-side via `render_callback` in PHP, because file content is read at render time.

**REST API**: `GET /wp-json/flc-file-include/v1/files` (requires `edit_posts`) returns the directory listing for the editor's file dropdown.

**Directory configuration**: `flc_file_include_directory` option, relative to `ABSPATH`, set at Settings > File Include. `flc_file_include_get_relative_directory()` re-validates it on every read (empty or `..` falls back to the default), since the option can be changed outside the settings page.

**Security model** — included files are treated as untrusted:
- `resolve_file_path()` strips directory components, requires an `.html`/`.htm` extension (on both the requested name and the resolved real path), and requires the `realpath()` to be inside the configured directory (blocks traversal and symlink escapes).
- `strip_unsafe_markup()` (DOMDocument) removes `<style>`, `<script>`, `<iframe>`, `<svg>`, etc. *with their contents*, plus all `style` and `on*` attributes; the result then goes through `wp_kses_post()`, which allowlists tags/attributes and strips `javascript:` URLs.
- Keep the WordPress-free helpers (`resolve_file_path`, `extract_body`, `strip_unsafe_markup`, `FLC_File_Include_File_Scanner`) free of WP calls other than `wp_basename()` (stubbed in `tests/bootstrap.php`) so they stay unit-testable.

## Versioning

Use `plugins/bin/bump-version.sh flc-file-include x.y.z`; it updates the plugin header, `FLC_FILE_INCLUDE_VERSION`, `src/block.json`, `package.json` and `package-lock.json`, and adds a `CHANGELOG.md` entry. Release by pushing a `flc-file-include-vx.y.z` tag (see `plugins/CLAUDE.md`).

## Commands

See `plugins/CLAUDE.md`. Tests: `composer install && npm test` (or `vendor/bin/phpunit`).
