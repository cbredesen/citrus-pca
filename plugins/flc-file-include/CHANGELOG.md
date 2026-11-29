# Changelog

Each `## x.y.z` entry becomes the GitHub release notes for that version (see `plugins/README.md`).

## 1.2.0 — 2026-11-29

- Updates now come from this repository's GitHub Releases: WordPress shows new versions on Dashboard › Updates, and the plugin can be set to auto-update.
- Requires PHP 8.4.
- Plugin URI now points at the plugin's home in the `citrus-pca` repository.

## 1.1.1 — 2026-11-29

- Security: included HTML is sanitized — scripts, iframes, event-handler attributes, `javascript:` links and other unsafe markup are removed.
- Security: only `.html`/`.htm` files inside the configured directory can be included (blocks other file types and symlinks pointing elsewhere).
- Security: the directory setting is re-validated on every read.
- The "View original HTML file" link opens with `rel="noopener noreferrer"`.
- Settings page notes that every file in the directory is public.
- Deleting the plugin removes its setting.
