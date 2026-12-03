# modxNotes

[Русский](README.md)

[![LICENSE](https://img.shields.io/badge/License-GPL%20v2-blue.svg)](./LICENSE) [![Contributors](https://img.shields.io/github/contributors/gulomovcreative/modxnotes.svg)](https://github.com/gulomovcreative/modxnotes/graphs/contributors)

Notes in the MODX Revolution manager. The notes page is written in Svelte without ExtJS components and follows the light and dark theme of MODX 3. The `modxNotes` snippet outputs notes on the site.

![The notes page in MODX 3, light theme](.github/screenshot-light.png)

![The notes page in MODX 3, dark theme](.github/screenshot-dark.png)

## Features

- A "modxNotes" page under the Extras menu. Notes are shown as cards with a title and a description.
- There is no Save button. A note is saved a second after you stop typing, or right away when you leave the card. A new note is created at that moment.
- A title or a text is enough, and titles may repeat. An empty note is not saved.
- Four card colors: white, green, yellow and red.
- Drag and drop to reorder notes.
- A note can be disabled. A disabled note stays in the manager, but the snippet skips it.
- Each card shows the author, linked to their profile, and the creation date in the manager language. Notes of the last day show a relative time ("5 minutes ago"), with the full date in the tooltip.
- In the dark theme of MODX 3 the notes have their own palette.
- Deleting a note asks for confirmation.
- The list loads 12 notes at a time as you scroll.
- Permissions to view, change and remove notes; the policy for the Administrator group comes with the package.
- Six `mnOn*` events for plugins; a plugin can cancel the action in any `Before` event.
- Note changes go to the Manager Actions log.
- Russian and English lexicons.

## Requirements

- MODX Revolution 2.8 or MODX 3. MODX 3 is supported from 2.0.0, versions 1.x run on MODX 2.x only.
- PHP 7.4–8.4.
- MySQL 5.7 or newer, or MariaDB 10.3 or newer. Since MySQL 8.0.2 `rank` is a reserved word, and version 1.2.1 breaks note ordering there: new notes all get the same position, drag and drop does not renumber the list, and the snippet sorted by `rank` outputs nothing. Fixed in 1.2.2, and in 2.0.0 the column is renamed to `position`.

## Installation

The package is not yet in the extras catalogs or in GitHub Releases, so you build it from source. The build needs a working MODX 2.x site: the script loads its core and connects to its database. A package built on MODX 2.x installs on both MODX 2.8 and MODX 3.

```bash
git clone https://github.com/GulomovCreative/modxNotes.git
cd modxNotes
MODX_CORE_PATH=/path/to/site/core/ PKG_DIST=1 php _build/build.php
```

With `PKG_DIST=1` the script puts `modxnotes-<version>.transport.zip` into the repository's `_packages/` folder and installs nothing. To install the package, put the zip into `core/packages/` of the target site and click "Search Locally for Packages" in the Installer. After installation the notes are under Extras → modxNotes.

Without `PKG_DIST` the script installs the package on the site it builds on right away. That build is for development: it includes the `_build/resolvers/_symlinks.php` resolver, which replaces the component folders in the site's `Extras/modxNotes/` with symlinks if that folder exists.

Without `MODX_CORE_PATH` the script looks for `core/config/config.inc.php` in the folders above the repository, so it finds the site only if the repository is inside the site root. That is fine on a local site. On a site reachable from the network, keep the repository outside the root and set `MODX_CORE_PATH`: `_build/build.php` does not check authorization, so anyone can run it from a browser.

## The modxNotes snippet

Outputs enabled notes through a chunk.

```
[[!modxNotes? &sortby=`created_at` &sortdir=`DESC` &limit=`5`]]
```

Saving a note does not clear the site cache, so the snippet is easier to use uncached (`[[!modxNotes]]`).

| Property | Default | Description |
|---|---|---|
| `tpl` | `tpl.modxNotes.item` | Chunk for a single note. |
| `sortby` | `position` | The note field to sort by (see below). Any other value falls back to `position`. `rank`, the name of the field before 2.0.0, works as `position` until 3.0 and logs a warning to the MODX error log. |
| `sortdir` | `ASC` | Sort direction, `ASC` or `DESC`. Since 1.2.2 any other value is treated as `ASC`. In 1.2.1 the property was ignored and notes were always sorted ascending. |
| `limit` | `10` | How many notes to output. |
| `outputSeparator` | newline | String placed between notes. |
| `toPlaceholder` | none | Placeholder name. If set, the snippet outputs nothing and puts the result into this placeholder. |

The chunk receives every field of the note, such as `[[+name]]` or `[[+position]]`:

| Field | Contents |
|---|---|
| `id` | Note ID. |
| `name` | Title. May be empty and may match the title of another note. |
| `description` | Text. May be empty if there is a title. |
| `color` | Card color: an empty string for white, `green`, `yellow` or `red`. |
| `active` | Always `1`: the snippet skips disabled notes. |
| `position` | Order on the notes page: lower comes first. The numbers may have gaps. Called `rank` before 2.0.0. |
| `created_at` | Creation date as `YYYY-MM-DD hh:mm:ss`. |
| `user_id` | Author ID. |
| `updated_at` | Date of the last change, in the same form. Empty for notes not changed since the upgrade from 1.x. |
| `updated_by` | ID of the user who changed the note last. `0` for notes not changed since the upgrade from 1.x. |

Dates are in the MODX time zone, shifted by the `server_offset_time` system setting. Before 2.0.0 `created_at` used the PHP clock without that shift; the upgrade leaves old dates as they are.

Since 1.2.2 the snippet escapes string fields before passing them to the chunk: HTML characters become entities, and `[` and `]` become `&#91;` and `&#93;`, so MODX tags in a note's text are not executed on the site. Do not add `:htmlent` in your own chunk, or the text gets escaped twice.

## System settings

The package has no settings of its own. Before 2.1.0 the `modxnotes_date_format` setting set the date format on cards in `strftime` syntax. Now the date follows the manager language (`manager_language`), and the upgrade removes the setting.

## Events

The package registers six events. Attach a plugin to them and it runs when notes are changed in the manager.

| Event | When it fires |
|---|---|
| `mnOnBeforeCreateNote` | Before a new note is saved. |
| `mnOnCreateNote` | After a new note is saved. |
| `mnOnBeforeUpdateNote` | Before changes are saved: text, color, enabling, disabling, drag and drop. |
| `mnOnUpdateNote` | After the same changes are saved. |
| `mnOnBeforeRemoveNote` | Before a note is removed. |
| `mnOnRemoveNote` | After a note is removed. |

Event parameters:

| Parameter | What it holds | Events |
|---|---|---|
| `$object`, `$modxNotesItem` | The note object (`modxNotesItem`). In the `Before` events it already has the new values. | All. |
| `$id` | The note ID. It is `0` in `mnOnBeforeCreateNote`. | All. |
| `$mode` | `new` on creation, `upd` on changes. | All but the remove events. |
| `$data` | The note fields as an array, as `$object->toArray()` returns them. | `mnOnBeforeCreateNote` and `mnOnBeforeUpdateNote`. On color changes, enabling, disabling and drag and drop also `mnOnUpdateNote`. |
| `$changes` | What changed: `['field' => ['old' => before, 'new' => after]]`. The field is `color` on color changes, `active` on enabling and disabling, `position` on drag and drop (`rank` before 2.0.0). | `mnOnBeforeUpdateNote` and `mnOnUpdateNote` on color changes, enabling, disabling and drag and drop. Text changes do not pass it; in `mnOnBeforeUpdateNote` use `$object->isDirty('name')`. |

Any `Before` event can cancel the action. The plugin gives the reason with `$modx->event->output('Reason')`: the note is not saved or removed, the connector returns the reason as an error, and the notes page shows it in a dialog.

```php
// Plugin on mnOnBeforeUpdateNote: no red notes
if (isset($changes['color']) && $changes['color']['new'] === 'red') {
    $modx->event->output('Red notes are not allowed');
}
```

While you edit the text, `mnOnBeforeUpdateNote` and `mnOnUpdateNote` fire on every autosave, that is, after each pause in typing.

On drag and drop the events fire once, for the dragged note. The other notes get renumbered without events.

`$changes` is new in 2.0.0. In 1.x color changes, enabling, disabling, drag and drop and removal passed only `$object`, without `$mode`, `$id`, `$data` and `$modxNotesItem`, and ignored the plugin's output.

## Permissions

The package installs the access policy template `modxNotes` and the policy `modxNotesManager` based on it:

| Permission | What it allows |
|---|---|
| `modxnotes_view` | The "modxNotes" menu item, the notes page, the list of notes. |
| `modxnotes_save` | Creating and editing notes, changing the color, enabling and disabling, drag and drop. |
| `modxnotes_remove` | Removing notes. |
| `modxnotes_view_all` | Has no effect yet. It is reserved for personal notes ([#32](https://github.com/GulomovCreative/modxNotes/issues/32)). |

`modxNotesManager` grants all four. On install and on upgrade from 1.x the package gives this policy to the Administrator user group in the `mgr` context, so administrators keep working as before. Users with `sudo` need no permissions. An upgrade from 2.x leaves the assignments alone.

In 1.x anyone who could log in to the manager had the notes. After the upgrade users outside the Administrator group and without `sudo` lose access until they are given the permissions.

Other groups get the permissions from an administrator. In "Access Control Lists" edit the group, add the `mgr` context with the `modxNotesManager` policy on the "Context Access" tab, then flush permissions. To grant only some permissions, for example read only, create your own policy on the `modxNotes` template and tick what you need. Do not edit `modxNotesManager`: a package upgrade overwrites it.

The "modxNotes" item sits in the "Extras" menu, which MODX shows only with the `components` permission. Without it the page still opens at `manager/?a=home&namespace=modxnotes`.

The page hides what the user may not do: without `modxnotes_save` there is no new note button, no colors, no switch and no drag and drop, and the fields are read only; without `modxnotes_remove` there is no remove button. The connector checks the permissions on its own, so a request that bypasses the page is denied as well.

## Manager Actions log

Creating, editing, changing the color, enabling, disabling, dragging and removing a note go to the Manager Actions log. The action is stored as a lexicon key: `modxnotes_log_create`, `modxnotes_log_update`, `modxnotes_log_color`, `modxnotes_log_enable`, `modxnotes_log_disable`, `modxnotes_log_sort`, `modxnotes_log_remove`. MODX shows the key as it is; the translations are in the `modxnotes:default` lexicon. The object shows as `modxNotesItem (id)`.

## Roadmap

Plans for the next versions are in issue [#33](https://github.com/GulomovCreative/modxNotes/issues/33).

## Development

The Docker setup runs MODX 2.8 and MODX 3 on MySQL 8, see [docker/README.md](docker/README.md) for details. The main commands:

```bash
cp .env.example .env    # ports, manager login, your UID/GID; optional
docker compose up -d    # MODX 2.8 at http://localhost:8023/manager/, MODX 3 at http://localhost:8033/manager/
docker/package.sh       # build the package with PKG_DIST=1 and install it on both sites in place of the sources
docker compose down     # stop; add -v to remove the sites and the database too
```

After `docker/package.sh`, edits in the repository do not show on the sites until you link the sources again with `docker compose restart modx2 modx3`.

The notes page is built from `src/` (Svelte 5, TypeScript, Vite) with [bun](https://bun.sh):

```bash
bun install
bun run dev     # Vite dev server on http://localhost:5173/, the page loads its code with MODXNOTES_DEV_URL
bun run check   # svelte-check and tests
bun run build   # bundle in assets/components/modxnotes/mgr/
```

The bundle is in git and goes into the package as is, so a site needs neither Node nor bun. After editing `src/`, run `bun run build` and commit `assets/components/modxnotes/mgr/` with the sources: CI rebuilds the bundle and fails if it differs from the committed one. To connect the stand to the dev server, see [docker/README.md](docker/README.md#страница-заметок-с-vite) (in Russian).

The model classes live in `core/components/modxnotes/model/modxnotes/` in xPDO 2 format, which both MODX versions read. Generate them on MODX 2 only: the MODX 3 generator writes PSR-4 classes that MODX 2 cannot load. The Docker setup does this on every start of `modx2`, so after changing the schema restart it and commit the changed model files.

The code uses MODX 2 class names. On MODX 3 they are declared by `core/components/modxnotes/model/modxnotes/compat.inc.php`. If the code needs another MODX class, add it there.

The change history is in [CHANGELOG.md](CHANGELOG.md).

## License

[GPL v2](LICENSE)
