# Changelog

Each `## x.y.z` entry becomes the GitHub release notes for that version (see `plugins/README.md`).

## 2.1.0 — 2026-11-29

- Updates now come from this repository's GitHub Releases: WordPress shows new versions on Dashboard › Updates, and the plugin can be set to auto-update.
- Requires PHP 8.4.
- Plugin URI now points at the plugin's home in the `citrus-pca` repository.

## 2.0.1 — 2026-11-29

- A roster upload is now all-or-nothing: if any database write fails, the previous anniversary list is kept and the upload summary says so.
- Clearer messages for failed uploads (e.g. file too large).
- "This month" follows the site's timezone setting instead of the server's.
- All admin text is translatable.
