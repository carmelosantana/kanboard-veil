# Veil

Privacy mode for Kanboard. Turn it on before you share your screen, stream or demo on a live board. Names,
emails and other sensitive text are masked on every page you see, and the projects you choose disappear.
Privacy mode changes only your own view. Other users, notifications and the API see real values.

## Install

Veil requires Kanboard 1.2.47 or newer and PHP 8.4 or newer. Install it from ModMenu or unpack the release into
the Kanboard plugins directory as `Veil`. Harbor 2.9.0 or newer is recommended: it puts a **Privacy On / Off**
row in the user menu. Without Harbor, a **Privacy: on/off** item appears in Kanboard's user dropdown.

## Use it

1. Open **My profile → Privacy** and choose what to mask, a mask style, your own words and the projects to hide.
2. Switch privacy on from the user menu, or with the switch at the top of the settings page.
3. Switch it off the same way. Each user's setting is their own.

Switching privacy off on a hidden page takes you back to that page, or to its board or task when the
address was not a plain view. The last 32 hidden pages have
separate return paths in your session. An expired or missing return path opens the dashboard.

Other tabs in the same browser refresh when the mode changes, public boards and tasks included. Pages
that do not use Kanboard's own layout change on their next load. This needs JavaScript and browser
storage. Veil shares only the mode and when it changed across tabs. If you have started editing in another tab, Veil
covers that tab and its title to preserve your draft. Switch back to the previous mode to resume editing there.
Reloading manually discards the draft. Check your screen before sharing, especially if browser
storage is disabled.

| Mask | What it masks |
| --- | --- |
| People | Names, usernames and emails of Kanboard users, and the parts of a name |
| Projects | Names of the projects you can see |
| Contact details | Email addresses and phone numbers anywhere on the page |
| Money | Amounts with a currency |
| My words | Up to 20 words or phrases you list, 3 to 64 characters each |
| Task titles | Titles of open tasks (the 5,000 most recently changed) |
| Descriptions and comments | Whole Markdown blocks |

Styles: **Blocks** (`████`), **Dots** (`••••`), **First letter** (`D•••`), **Blur** and **Pixelate**. Avatars
can be blurred too.

## How it works

Veil masks the page on the server, before it is sent, so nothing unmasked reaches the browser and there is no
flash of real text while the page loads. Matching ignores case and matches whole words only: `Dana` is masked, `Danish`
is not.

- **Hidden projects** vanish from the project switcher, dashboard, project lists, search and activity. A link to
  one, or to one of its tasks, opens a neutral page: "This is hidden while privacy is on".
- **Forms showing masked values are read-only.** Saving them would store the masks, so the form shows a note and
  the server refuses the save. Forms without masked values (a new comment, a new task, search) work normally.
- **While privacy is on, the settings page names nothing.** Your saved words and hidden projects show as counts.
  You can add words; to remove words or change hidden projects, turn privacy off.

## Limits

- A term split across page markup, such as a name with a bold first word, may not match. Name parts are listed
  separately, so `Dana <b>Whitlock</b>` is still masked.
- Avatar images are still sent to the browser and blurred with CSS.
- Links keep their URLs. A search for a masked word keeps it in the address bar and in the result list's sort
  and page links, which the browser can show when you hover them.
- Exports, calendar feeds, RSS, file downloads and the API are never masked.
- If another plugin replaces Kanboard's Markdown renderer in a way Veil cannot extend, whole descriptions cannot
  be masked as blocks. Names and words inside them are still masked, and the settings page shows a warning.

## Data for agents

| JSON-RPC method | Parameters | Returns | Excludes |
| --- | --- | --- | --- |
| `getMyVeilSettings` | None | The caller's settings: boolean `enabled`, `style` (`blocks`, `ascii`, `first`, `blur` or `pixelate`), `categories` (list of `people`, `projects`, `contact`, `money`, `words`, `descriptions`, `titles`), `words` (list of strings), `hidden` (list of project ids), boolean `avatars` | Other users' settings |
| `saveMyVeilSettings` | Any of `enabled`, `style`, `categories`, `words`, `hidden`, `avatars`, named as above | `true` when saved. `false`, with nothing written, when no value is given or any value is invalid. Project ids the caller cannot see are dropped | Other users' settings |

Use a personal API token or your password. The application-wide token is denied. API responses are never
masked, even while privacy is on.

## License

MIT
