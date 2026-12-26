# Changelog

## 1.0.2 — 2026-12-26

### Fixed

- Other tabs refresh when privacy changes. A tab with unsaved edits stays covered until you switch back. This includes public boards and tasks you have open. It requires browser storage.
- Switching privacy off in Harbor restores the original search, even for masked words.
- Turning privacy off on the "This is hidden" page now returns to the page that was hidden, or to its board or task when that address was not a plain view. The neutral page used to reload itself, so the content looked hidden after privacy was off.

## 1.0.1 — 2026-12-22

### Fixed

- Works on Kanboard 1.2.59 and newer. Core added a `$projectId` argument to `TextHelper::markdown()`, and the old override stopped every page that renders Markdown with a fatal error. Older Kanboard releases are unaffected.

## 1.0.0 — 2026-12-20

### Added

- Privacy mode: masks people, project names, contact details, money, task titles, descriptions and your own words on every page while it is on. Masks are written on the server, so no real text reaches the browser.
- Five mask styles: blocks, dots, first letter, blur and pixelate. Avatars can be blurred.
- Hidden projects: chosen projects disappear from lists, search and the dashboard, and opening one shows a neutral page.
- Forms that show masked values are read-only, and the server refuses a save that carries masks.
- A Privacy On/Off row in Harbor's user menu (Harbor 2.9.0 or newer), or an item in Kanboard's user dropdown.
- A Privacy page under My profile for each user's own settings.
- JSON-RPC `getMyVeilSettings` and `saveMyVeilSettings` for the caller's own settings.
