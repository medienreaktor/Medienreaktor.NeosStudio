# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.16.0] - 2026-12-21

### Added

- `Medienreaktor.NeosStudio.variantCreation`, how content that falls back
  from another dimension ("shines through", e.g. English content on a page
  viewed in Portuguese) gets a variant of its own. `explicit`, the default,
  keeps today's behaviour: the preview stripes and dims such content, keeps
  it read-only and offers a "Create variant" button. `onEdit` edits it like
  any other content, as in the classic Neos UI: inline editors and the image
  picker work on it, and the first edit creates the variant of the edited
  node only - the elements around it keep falling back, so text with a
  variant of its own inside a section that falls back is editable directly.
  A value that is neither is an error.

### Fixed

- The backend modules menu button next to the logo shows the classic Neos
  UI's burger at its size - three 3px bars 3px apart, 22px wide - instead of
  the much smaller `fa-bars` glyph.

## [2.15.0] - 2026-12-17

### Added

- Every search field of the Studio's toolbars and pickers - documents,
  Media Library, users, access roles, the insert dialog, the link dialog's
  tabs and the reference editors - has a button that clears it. Clearing
  the document search shows the tree again with the selected page scrolled
  into view, its parents above it; the selection stays as it was.
  `SearchInput` in the plugin API has the button too.
- `limit`, an editor option of the reference editors and a prop of
  `NodePicker` and `useNodeSearch`: how many entries the search lists at
  most, 50 by default. When more match, the list ends with a note that
  typing narrows it.

### Changed

- The reference editors and `NodePicker` list entries as soon as they open,
  and typing narrows them. They used to show "Type at least 2 characters to
  search" until two characters were typed - a field for a handful of
  categories showed none of them.
- A search in the pickers lists up to 50 entries instead of 20.

### Fixed

- Replaying the content graph (`subscription:replayall`, or
  `subscription:replay contentGraph`) leaves tasks, their comments and
  notifications alone. The task lifecycle handled every publish and removal
  of the history again: it closed tasks and notified about old publishes,
  and deleted the task and comments of a workspace that had been removed
  once and exists again under the same name. It now reacts only to new
  events ([#13](https://github.com/medienreaktor/Medienreaktor.NeosStudio/issues/13)).

### Removed

- The `threshold` editor option and prop - the minimum number of
  characters before a search. A `threshold` still configured, Neos' own
  default of 2 included, is ignored.

## [2.14.2] - 2026-12-17

### Fixed

- The reference editors, `NodePicker` and the link dialog's document search
  find nodes outside the branches an account's access role grants. A role
  limited to one branch hid every other node from these pickers, so its
  holder could not assign a category kept elsewhere in the tree to a page
  they may edit. The document tree and its search still hide those
  branches.

## [2.14.1] - 2026-12-16

### Fixed

- Dates and times follow the interface language instead of the browser's:
  the calendar of the date and time editor, the date property values in the
  inspector, and the dates of tasks, notifications, share links, the
  workspace history, node info, the time series view and the Media Library.
  A German interface in an English browser showed "Mon, Tue" and
  "11/18/2026".

## [2.14.0] - 2026-12-16

### Changed

- The Media Library and the asset picker of the link dialog search once the
  typing pauses for 300 ms, as the document search does, instead of sending
  a request for every keystroke. Clearing the search lists all assets again
  at once.

### Fixed

- **Hidden pages no longer show in the site's menus in the preview and in
  share links.** Since 1.17.10 both render with hidden pages, so that a
  hidden page can be previewed, and the menus read through the same view:
  every hidden page appeared in the navigation, and anyone with a share link
  could read the titles of unpublished pages there. `Neos.Neos:MenuItems`
  now leaves them out in the frontend mode, except the previewed page and
  its ancestors. The editing modes still show them, as the classic UI does.
  Menus a site builds with FlowQuery instead of `Neos.Neos:MenuItems` keep
  showing them and need a filter of their own.
- The hour and minute fields of the date and time editor show both digits
  again. They had a fixed width that the dropdown's padding and chevron
  filled almost completely, so 14 o'clock showed as "1"; they now take the
  width of their value.

## [2.13.0] - 2026-12-16

### Added

- **"Open the public page in a new tab"**, a new topbar button (globe), opens
  the selected page under its public URL from every workspace, ready to be
  copied and passed on. It redirects to the live URL and leaves the answer
  to Neos: the tab shows what visitors get, the last published state of the
  page or an error page, such as the 404 of a hidden page. For a page that
  is not in live (never published, or not in this dimension yet) the button
  is disabled, with the hint that only published pages have a public URL.

### Changed

- **"Open the preview in a new tab"** (eye, formerly "Open page in a new tab")
  always opens the Studio preview, in the live workspace too. Opening the
  public URL is the new button's job; deciding between the two by workspace
  sent editors to the preview whenever they worked in their own workspace.
- `/neos/studio/preview/live` redirects to the live URL whatever the
  workspace, and no longer takes `workspaceName` or falls back to the
  preview.
- Requires `medienreaktor/neos-api` ^2.0.8 (was ^2.0).

### Fixed

- **Studio works with Neos.Api 2.0.8.** Every Studio API call failed there with
  "Call to undefined method WorkspaceResolver::userOf()", and the Studio hung
  on loading the sites: Neos.Api 2.0.8 had removed that method and changed
  `permissionsOf()` to take the `ApiCaller`. The Studio now takes the user
  from the `ApiCaller` and passes it on. Neos.Api 2.0.9 restores the old
  interface as well, for Studio 2.12 and older.

## [2.12.0] - 2026-12-09

### Added

- Access roles on the command line: `./flow accessrole:list`, `show`,
  `create`, `setlabel`, `setdescription`, `setsites`, `setworkspaces`,
  `setdimension`, `setcapabilities`, `allow`, `deny`, `removerule`,
  `addmember`, `removemember`, `activate`, `deactivate` and `delete`.
  Roles are addressed by identifier and users by backend username, with
  `*` and `?` for several users as in `user:addrole`. A site, workspace,
  dimension value or page that doesn't exist is refused instead of
  becoming a role that silently allows nothing.
- `./flow accessrole:export` and `./flow accessrole:import` move a whole
  access role setup between installations as one YAML file. The import
  matches roles by identifier, shows what would change with `--dry-run`,
  deletes roles the file doesn't have with `--prune`, and is all or
  nothing: one problem anywhere and nothing is imported.

### Changed

- The access role API and the command line create, change and delete
  roles through one service, so both accept and refuse the same roles.
  The API's responses are unchanged.

### Fixed

- On a multi-site installation the Studio signs in on every site's
  domain. Opening it on a domain replaced its OAuth client with one that
  only allowed that domain, so editors on two domains kept taking it from
  each other and a sign-in in between failed. The client now keeps every
  domain it was opened on.

## [2.11.2] - 2026-12-02

### Changed

- The realtime sidecar requires `@hocuspocus/server` ^4.9.0 (was ^4.8.0); run
  `npm install` in `Resources/Private/Realtime/` when updating it.
- The frontend is built on updated dependencies, among them TipTap 3.35,
  TanStack Query 5.108 and Vite 8.4. Its realtime client,
  `@hocuspocus/provider` 4.9, matches the sidecar's server.
- A Studio setting of the wrong type (`publishCelebration: "no"`, say) is
  now an error instead of silently falling back to the default. Absent
  settings still fall back.

### Fixed

- Shared preview links no longer fail with a type error when the page
  renders to a stream rather than a response; Flow 9 views may return
  either.
- Reassigning a task whose creator is unknown no longer fails with a type
  error.

## [2.11.1] - 2026-12-02

### Fixed

- Forms work in the preview: a form on the previewed page (Neos.Fusion.Form,
  PaperTiger) submits to its own URL, and the preview route only accepted
  GET, so every submit ended in a 404 and nothing was processed or sent.
  The route now accepts POST, and the action skips the CSRF check like the
  core's preview does, because the form validates its own token.

## [2.11.0] - 2026-12-01

### Added

- Property hints mark where they are: an inspector tab with a warning or
  an error under one of its fields carries the icon the trees put on a
  node with findings, red once one is an error, orange otherwise, the
  counts in its tooltip; so does the header of the group the field is
  in, open or collapsed. A finding on another tab or in a closed group is no longer out of
  sight. Info hints mark nothing, and the validation count stays beside
  the mark: it blocks saving, a hint does not.

## [2.10.1] - 2026-11-30

### Fixed

- Access roles: a page-tree rule without sub-pages ("This page only")
  covers the content on that page. Content elements were measured by
  their own place in the graph, below the page's content collection, so
  such a rule allowed the page's properties but refused every text, image
  and download on it; editors meant to swap documents on exactly one page
  could not touch them. Rules are now evaluated against documents alone,
  in the Content Repository and in the UI alike - content is part of its
  page and follows it.

## [2.10.0] - 2026-11-27

### Added

- The Reference and References editors edit node ids stored as values:
  on a `string` or `array` property, or in a plugin host's own field,
  they read the selection from `value` and commit an id (`null` when
  cleared) or a list of ids (`[]`). Neos 9 references
  (`reference` / `references`) work as before. Search, `nodeTypes`,
  `threshold`, data sources, access filtering, icons, breadcrumbs, go to
  page and reordering work the same in both.
- A stored id that no longer resolves shows as missing, with the id in its
  tooltip, and stays stored until it is removed or replaced. A hidden
  target is marked hidden, in both kinds of reference.
- `NodePicker` in the plugin API: the field the reference editors are
  built on, for a plugin's dialog, link type tab or settings section, and
  `useNodeSearch`, its search alone.
- The README explains storing node ids in properties: the YAML, the stored
  format, what it gives up compared with references, and the Fusion to
  resolve the ids and tag the cache.

## [2.9.0] - 2026-11-27

### Added

- Values as their editors show them: `formatValue` in a property editor's
  definition, `formatEditorValue` and `useFormattedValues` in the plugin
  API. They give a value's label - an option's label instead of its key, a
  page's title instead of `node://…`, `missing` for a removed page or asset
  - for list rows and summaries. All of Studio's editors have one; lookups
  share the editors' cache.
- `resolveNodes` in the plugin API: nodes by aggregate id in a subgraph,
  `null` for ones that don't resolve. Lookups of one tick go out as one
  request per subgraph.
- The Link Editor's Document tab has a search.
- Link types get the LinkEditor property's `options` and the edited node's
  `nodeAddress`, and can hide their tab with `enabled(options)`.

### Fixed

- The LinkEditor honours its `editorOptions`: `assets: false` hides the
  Media tab, `nodeTypes` limits the documents a link can point at, and
  `placeholder` labels the empty field. Neos' default placeholder, meant
  for a search field, is ignored.
- The Link Editor of a node property shows the documents of that node's
  workspace and dimensions, not those of the active ones.

## [2.8.1] - 2026-11-24

### Fixed

- A property hint's action button is a size smaller (`xs`) than a property
  action's, to match the hint's text.
- A property hint's icon is centred on its message's line(s), and its action
  button sits below the message, aligned with it.

## [2.8.0] - 2026-11-24

### Added

- Property actions (`propertyActions` in the plugin API): buttons under a
  property's field in the inspector, whatever editor the property has. `when`
  decides per node and property (its editor and `editorOptions` included);
  `run` gets the field's current value, unsaved typing included, and
  `setValue`, which saves and shows the new value in the field. A plugin no
  longer has to replace an editor to put a button under it.

### Changed

- A property hint's action is a button like a property action's, with an
  optional `icon`, instead of a link.

## [2.7.0] - 2026-11-23

### Added

- Property hints can carry an action (`action: { label, run }`), shown as a
  link under the hint's message: busy while `run`'s promise is pending, an
  error toast when it fails, as for node actions. A plugin can offer what to
  do about a hint where the editor reads it - mark a finding as an exception,
  for example - and open a dialog from `run` to ask for more.

## [2.6.1] - 2026-11-19

### Changed

- The plugin API types (`@medienreaktor/neos-studio` on npm) are published
  by CI for every release tag, at the tag's version, through npm trusted
  publishing. The tag is the only source of the version: `package.json`
  carries none, and `npm run publish:plugin-types` is gone.

## [2.6.0] - 2026-11-18

### Added

- Property hints (`propertyHints` in the plugin API): notes a plugin shows
  under a property's field in the inspector - a content check's finding, a
  workflow's reminder - with a tone (`info`, `warning`, `error`). They inform
  only: no invalid field, no blocked save, no node type configuration.
  `propertyHints.refresh()` asks the providers again.
- Panel badges: a panel definition takes `badge`, a count with a tone
  (`alert`, `warning`, `neutral`) and a tooltip, shown on the panel's tab.
  `panels.refresh()` re-reads the badges without touching the layout.
- `CountBadge` has a `warning` variant.

## [2.5.0] - 2026-11-18

### Added

- Plugins can open their own dialogs with `dialogs.open(Component, props)`
  from a node action, header action, shortcut or any event handler, without
  a panel of their own. The dialog renders inside the shell, with its look,
  theme, translations and data hooks (`useStudio()`, `useQuery`, ...). The
  component renders `DialogContent` and gets `close(result?)`; `open()`
  returns `{ close, result }`, and returning `result` from an action's `run`
  keeps the action busy while the dialog is open. Dialogs stack, Escape
  closes the top one, and a crashing dialog shows a fallback instead of
  taking Studio down.

## [2.4.0] - 2026-11-18

### Added

- Plugins can add icon buttons to the handle of a content element in the
  preview: a node action registered with `handle: true` (and an `icon`)
  shows as a button left of the "+", in `order`, for the elements its
  `when` allows (asked with `surface: 'preview'`). It stays in the "…"
  menu too; an element gets at most three such buttons, further ones are
  in the menu only. The buttons come from the plugin bundle alone - Studio
  draws the icon and runs the action, so errors still end as a toast.

## [2.3.1] - 2026-11-17

### Fixed

- Tables edited in Studio are stored in the markup of the classic Neos UI
  again: wrapped in `<figure class="table">`, with the heading row in a
  `<thead>` and without TipTap's inline widths and `<colgroup>`. Sites styled
  for CKEditor tables no longer show them shrunk to their content or with
  unreadable heading cells. Columns can no longer be resized by dragging,
  since the classic markup has no place for column widths.

## [2.3.0] - 2026-11-17

### Added

- The anchor field in the link dialog suggests the anchors of the picked
  document: its content with a non-empty anchor property, shown as label
  plus `#anchor`. Typing a free anchor still works. A hint appears when the
  anchor does not exist on the picked document. The properties are set in
  `Medienreaktor.NeosStudio.links.anchors` (`property`, default `sectionId`,
  and `labelProperty`, default `anchorName`).

### Changed

- External links are checked before they can be applied: whitespace inside
  the address, a second scheme (`https:// https://…`, `https://node://…`)
  or an address that does not parse is reported in the dialog and keeps
  Apply disabled. Addresses starting with `/`, `#`, `?`, `./`, `mailto:` or
  `tel:` no longer get `https://` put in front.

### Fixed

- The plugin types build again with rolldown-plugin-dts 0.30.

## [2.2.1] - 2026-11-11

### Fixed

- Editors with an access role no longer get "403 Access denied" after every
  publish that in fact went through. Neos cleans up removed nodes after each
  publish, without authorization checks and across every workspace based on
  live; the access roles were applied to that cleanup too and failed it on
  any workspace they leave out.
- Publishing to live has to be allowed by a role that also covers the
  workspace being published. Asked across all roles at once, a role for a
  shared workspace that must not go live, plus a role that may go live from
  the personal workspace, added up to publishing the shared workspace to
  live.

## [2.2.0] - 2026-11-11

### Added

- Undo and redo buttons in the header for your own edits in the workspace
  being edited: property and reference changes, hiding and unhiding,
  deleting, moving (by drag or cut and paste), creating, and pasting copies.
  Their tooltips name the edit, e.g. "Undo: Change “Title” of “Home”", and
  the page of a content element that isn't on the page shown. After an
  undo or redo, Studio goes to where it took effect: the page, with the
  changed element selected (a removed page: the page above it).
  Typing in one field is one undo step. An undo is refused when someone
  changed the same thing again since. The history lasts for the browser
  session and is cleared when the workspace is published, discarded or
  synchronized.

## [2.1.1] - 2026-11-11

### Fixed

- Moving a content element into another content collection and back no
  longer leaves it in the content outliner under both collections (with a
  shared selection highlight) until a reload.

## [2.1.0] - 2026-11-11

### Added

- Text fields in the inspector (text, text area, URL path segment, rich
  text) and in the asset details dialog show small apply and revert buttons
  while they hold unsaved input. Enter applies (Cmd/Ctrl+Enter in multi-line
  fields), Escape reverts.
- Unsaved input is never dropped silently: selecting another node, following
  a link, or switching workspace, dimension or site asks first - save and
  continue, discard, or keep editing. Reloading or closing the tab warns
  too.
- Clicking a field label focuses its control, and opens select boxes,
  reference pickers and the date picker. Labels are tied to their controls
  for assistive technology. Property editors receive an `id` for their main
  control (plugin API); an editor that ignores it keeps working.
- The asset details dialog lists tags as their tree (expandable, searchable
  by name and parent path) and can create a missing tag right from the
  search.

### Changed

- Text fields no longer save when they lose focus - only explicitly (see
  above). Switching inspector tabs keeps what was typed.
- The asset details dialog works like the inspector: tags and collections
  use the same picker as the References editor, metadata saves per field or
  all at once with "Save and close" (next to Revert, replacing Done while
  anything is unsaved), and closing with unsaved metadata asks first. The
  dialog keeps its size as entries are added and shows the file format by
  its common name.
- The remove buttons of selected references are quieter.

### Fixed

- Reverting a text field's change (Escape) no longer saves it first.
- In the node creation dialog, clicking the label of an asset or references
  field no longer clicks the field's first button.

## [2.0.5] - 2026-11-10

### Fixed

- The plugin API types offer TipTap's editor commands again
  (`editor.chain().focus().toggleMark(...)` in a rich text extension's
  toolbar button no longer fails to type-check).

## [2.0.4] - 2026-11-10

### Added

- A panel, editor, inspector view, settings section or link type that
  crashes - typically a plugin's - no longer takes Studio down with it: it
  shows a notice with a Try again button in its place, the error is logged
  with its registry id, and everything else keeps working. Throwing
  validators and keyboard shortcut handlers are logged and skipped. A crash
  in Studio itself shows a reload screen instead of a blank page.
- The plugin API types are published to npm as `@medienreaktor/neos-studio`
  (types only, versioned with Studio), so a plugin installs them instead of
  mapping a path into this package.
- Plugins can add actions: commands on a node, offered in the context menus
  of the document tree, the content outliner and the preview's content
  elements and in a new "…" menu of the documents toolbar, and icon buttons
  in the header. Each decides by itself when it is offered. A failing
  action shows an error toast, a running one a busy state, and a broken one
  never breaks the menu it is in.
- Plugins can translate their UI: `translate` and `translatePlural` from
  the plugin API resolve a plugin package's own XLIFF labels in the user's
  interface language, with the English text as fallback. The package adds
  its sources to `Neos.Neos.userInterface.translation.autoInclude`;
  `translationsLoaded()`, `interfaceLanguage` and `interfaceLocale` cover
  registration-time labels and `Intl` formatting.
- An `Icon` component in the plugin API renders Font Awesome icons like the
  shell does, from any icon name syntax node types accept, with style, size
  and an accessible label. The Font Awesome free set Studio ships is the icon
  set plugins can rely on.
- Plugins can use Studio's built-in property editors (link, asset, image,
  date, ...) in their own UI via `editors.get(id)`; the README lists the
  ones that work without a node. `useAssetPickerActive()` lets a plugin
  dialog step aside while the asset and image editors pick from the Media
  Library.
- Plugins share Studio's data layer: `useQuery`, `useMutation`,
  `useQueryClient` and the other TanStack Query hooks come from the plugin
  API and use Studio's own cache, so a plugin no longer installs
  @tanstack/react-query. `invalidate` refreshes Studio's views after a
  plugin's own writes (content edits, structural edits, publishing,
  discarding).
- Plugins can react to what happens in Studio: `events.on(...)` and the
  `useStudioEvent(...)` hook report saved edits, created, moved or deleted
  nodes, publishing, discarding and rebasing, switching the workspace, site
  or dimension, the selected document and inspected node, and collaborators'
  changes. A failing handler is logged and doesn't disturb Studio or other
  handlers.

- Plugins can extend rich text editing with their own marks, nodes and
  TipTap extensions and toolbar buttons (`richTextExtensions`), enabled per
  property by a key of `editorOptions.formatting`, as the classic UI's
  CKEditor formatting plugins are. They are built with the editor's own
  TipTap, which the plugin API now offers as `tiptap`. The inspector's rich
  text editor reads them from the shell; for inline editing in the preview a
  plugin lists a `guestJavascript` bundle, which Studio loads into the
  edit-mode preview. A failing extension is logged and left out.

### Fixed

- The settings sections, the link editor's tabs and the Tasks panel are
  labelled in the interface language again; they were always English
  because their labels were translated before the translations had loaded.

## [2.0.3] - 2026-11-10

### Added

- Plugins can use Studio's UI components (Button, Input, Select, Dialog,
  DropdownMenu, Tooltip, ...) from the plugin API, so plugin UI looks and
  behaves like the built-in one. The plugin type declarations now include
  the types of the libraries behind them; plugins only need `@types/react`.

## [2.0.2] - 2026-11-10

### Added

- Preview links can now be shared for 30 days or 1 year (previously at most
  7 days).

### Changed

- Clicking a document in the document tree (or its search results) also
  brings the visual editor on screen if it is hidden, behind another tab or
  collapsed.

### Fixed

- Preview links can be copied again after creation: the share dialog lists
  each active link with a copy button. Links created before this release
  cannot be recovered and say so. Requires `./flow doctrine:migrate`.
- The Media Library loads more assets on scroll in Safari again.

## [2.0.1] - 2026-11-10

### Removed

- The Create panel (drag a node type into the preview) and the Node Types
  panel. New content is added through the insert dialog, from the trees'
  context menus or the "+" buttons in the preview.

### Fixed

- The "Create new" dialog no longer fills in piece by piece: its data is
  fetched while the context menu is open (or the pointer is on the "New
  document" button), and the dialog appears once everything is loaded.
- Large projects no longer slow down with every edit. Hidden panels (Trash,
  History, Workspaces graph, Media Library) stop refetching until they are
  shown again; structural edits and publishes refresh only the affected
  workspaces; remote edits refresh changes and history debounced; and the
  trees re-read only expanded rows.
- An inspector save makes about half the requests it did (5 instead of 9 for
  a page property), as the trees no longer restart the save's own refresh
  or re-read the node's children.
- The "+" / "..." element actions sit on the bottom line of the outline
  instead of covering the label of small elements like buttons. Clicking an
  element's padding places the caret in its text, links don't navigate in
  edit mode, and the inline editor turns off autocorrect, auto-capitalize,
  spellcheck and writing suggestions.

## [2.0.0] - 2026-11-09

### Changed

- **Breaking:** Studio runs on Neos.Api (`medienreaktor/neos-api` ^2.0) and
  Neos.OAuth (`medienreaktor/neos-oauth` ^0.1) instead of
  Medienreaktor.NeosApi 1.x, and requires PHP 8.4 and Neos 9.2. Run
  `./flow doctrine:migrate` for Neos.OAuth's tables. OAuth clients and tokens
  of Medienreaktor.NeosApi don't carry over: editors log in again, and Studio
  provisions its own client on first load.
- **Breaking:** the plugin API is version 2 (`NeosStudio.version` is `2`):
  nodes, node addresses, workspaces, node types and asset values are
  Neos.Api's, and `apiFetch` talks to `/api`. See "Plugin API version 2" in
  the README for what a plugin has to change.
- The Studio's own operations (tasks, notifications, access roles, preview
  links, the creation dialog) are part of the Neos API, scoped by content
  repository under `/api/cr/{contentRepositoryId}/…`, and documented at
  `/api/docs`.
- The workspace history is read from Neos.Api's workspace events, and the
  creation dialog runs the node types' creation handlers before the node is
  created.
- The frontend uses TipTap 3.33.

### Removed

- The side-by-side compare view of 1.19.0, for now. It comes back once it runs
  on Neos.Api.

## [1.19.1] - 2026-11-04

### Added

- This changelog, covering every release since 1.0.

### Changed

- The Composer package leaves out what only developing Studio needs: the Figma
  token exports and their configuration, the tests with their CI and tool
  configuration, and internal decision records.
- The realtime sidecar requires `@hocuspocus/server` ^4.8.0 (was ^4.5.0); run
  `npm install` in `Resources/Private/Realtime/` when updating it.
- The frontend is built on updated dependencies, among them React 19.3, Base
  UI 1.9, TipTap 3.32, TanStack Query 5.105, Vite 8.3 and react-dropzone 20.
  Its realtime client, `@hocuspocus/provider` 4.8, matches the sidecar's
  server.

### Fixed

- "Open page in a new tab" on a live page without a public URL (hidden, or
  below a hidden page) opens the Studio preview again, as intended since
  1.17.15; it failed instead.

## [1.19.0] - 2026-11-04

### Added

- **Side-by-side comparison of a page.** "Compare" in the Review changes
  dialog opens one changed page in two rendered versions, the base workspace
  on the left and the reviewed one on the right, with every changed element
  marked in both.
  - Scrolling is synchronised by content, not by pixel, so both sides show the
    same elements even where the pages differ in length.
  - Next and previous step through the changes in both frames at once.
  - Changes a rendered page cannot show (an alt text, an SEO title, a link
    target) stay in the walkthrough and are read out in a details panel below
    the frames.
  - Changes are grouped by dimension space point, and the frames render the
    page in the dimension under review.
  - The page can be published or discarded right there, with the same
    conflict resolution as the review dialog.
- **`data-__neos-studio-properties` on site markup** names the properties an
  element renders, so the comparison can mark changes Neos' editing markup
  does not annotate - an image, a background, an `aria-label`:
  `<img data-__neos-studio-properties="heroImage,heroImageAlternativeText" />`.
  Optional; without it such changes appear in the details panel only.
- **Semantic design tokens from Figma, in light and dark.** Colours, radii and
  text styles are generated from the Neos Studio Figma file by
  `medienreaktor/figma-tools`. Components use semantic utilities (`bg-card`,
  `text-muted-foreground`, `border-divider`) and `type-*` text styles; any
  subtree can render in the other theme by setting its own `data-theme`.
- **CSS variables for plugins.** The colours, radii, text sizes with their
  line heights, fonts and the spacing unit are custom properties at runtime,
  so a plugin's plain CSS can look like Studio without a build of its own:
  `font-size: var(--text-body); line-height: var(--text-body--line-height)`.
  `src/plugin-api/css-variables.json` lists the ones plugins may rely on, and
  the build fails when one of them goes missing. The README's "Styling
  plugins" section describes them.
- **Soft hyphens and non-breaking spaces in inline editing.** Properties with
  the `hyphens` or `nbsp` editor option, which the classic UI serves through
  `Shel.Neos.Hyphens`, get a block toolbar button for the character. Both are
  stored as plain characters (U+00AD, U+00A0), as that package stores them,
  and marked while editing, since neither is visible otherwise: a soft hyphen
  as a dash, a non-breaking space as a tinted box.

### Changed

- **Studio leaves the root font size at the browser default** instead of
  setting it to 15px. Its own layout was carried over and matches 1.18 to
  within a pixel; a plugin whose own CSS is in rem renders a sixteenth larger.
  The plugin CSS variables keep a plugin in step with Studio.
- **The theme is `data-theme="light|dark"` on `<html>`**, and the semantic
  variables follow it on their own.
- Panel positions and sidebar widths stored in the browser are migrated from
  pixels to rem once, on first load.
- **Every length is in rem, JavaScript included.** Graph geometry, panel and
  sidebar sizes, tree indentation and skeleton rows follow the reader's
  default font size - also when it changes while Studio is open. Pixels
  remain only where code reads the screen (pointer positions, scroll offsets,
  element sizes) and for hairlines.
- **Sizes sit on a 16px spacing scale.** Every spacing and size step was
  mapped to the half step nearest its 1.18 pixel size (`h-9` became `h-8.5`),
  and the text styles keep their 1.18 line heights.
- The mobile breakpoint is `48rem` instead of `768px`, so it moves with the
  default font size like Tailwind's `md`.
- The code editor opens full-size, with the code area filling the dialog,
  instead of a fixed 720px dialog.
- The block toolbar also shows in inline-only properties, where the caret sits
  in no block, so their caret actions are reachable.

### Deprecated

- The `.dark` class on `<html>`. It is still toggled next to `data-theme` for
  plugins that switch on it; read the semantic CSS variables instead.

### Fixed

- A `className` with a `type-*` text style now replaces a component's own text
  style instead of competing with it on CSS order.
- Text inputs carried two text styles at once.
- The last row of a node type card in the node type graph was clipped by the
  card's border.
- Long lines in the code editor, as embed snippets have, can be scrolled
  sideways; they used to stretch the code column past the dialog's edge.

## [1.18.1] - 2026-10-22

### Removed

- **The access roles' "May create workspaces" flag**: the checkbox in the
  access role dialog's Workspaces tab and the `allowWorkspaceCreation` field of
  the access role constraints. Stored roles that still carry the field load
  without error, but the value is ignored: a role that had it switched off no
  longer prevents anyone from creating a workspace. Creating a workspace is
  checked as Neos checks it, by read access to the base workspace; to keep
  editors from creating shared workspaces, restrict which base workspaces their
  roles can read.

### Fixed

- A restrictive access role no longer blocks the personal workspace Neos
  creates on a user's first login. Creating a workspace used to be held to the
  role's editing rules for the new workspace and its base, and to the
  creation flag. The command cannot tell a personal workspace from a shared
  one, so such a role could leave an editor without a workspace and without
  any content.

## [1.18.0] - 2026-10-21

### Added

- **`apiStream` in the plugin API** reads Server-Sent Events from Neos API
  endpoints, for example the progress of a long-running job. It uses the same
  bearer authentication, token refresh and base URL as `apiFetch`, calls
  `onEvent` for every event as it arrives, can be cancelled with an
  `AbortSignal`, and rejects with `ApiError` on a non-2xx response. The type
  declarations include `apiStream` and `StreamEvent`.

## [1.17.15] - 2026-10-15

### Changed

- **In the live workspace, "Open page in a new tab" opens the page's public
  URL** instead of the Studio preview, so the link can be copied and passed on,
  as in the classic UI. Other workspaces, and live pages without a public URL
  (hidden, or below a hidden page), still open the preview. The new endpoint
  is `/neos/studio/preview/live`, covered by the existing
  `Medienreaktor.NeosStudio:Preview` privilege target.

## [1.17.14] - 2026-10-12

### Fixed

- **Inline editing renders text like the frontend again.** A site's
  paragraph CSS was applied to the paragraph the editor wraps around list
  items, table cells and properties without autoparagraph, a paragraph that is
  never stored. Big numbers lost their heading size, accordion titles lost
  their weight and colour, and list items showed the bullet on a line of its
  own. These paragraphs now render inline and take the surrounding
  typography; real paragraphs in rich text are not affected.

## [1.17.13] - 2026-10-09

### Fixed

- Selecting an element in the preview now scrolls the content tree to it, as
  the classic UI does. In a long outline the node used to stay below the
  visible area. The document tree and the link dialog's document tab behave
  the same way.

## [1.17.12] - 2026-10-09

### Added

- **Open referenced documents from the inspector**, as in the classic UI. In
  the references editor, a click on a label shows the page in the preview. The
  single reference editor has a go-to button next to the remove button.
  References to content nodes, and picks not yet saved, stay plain text.

### Fixed

- The remove button of the references editor uses the translated label
  instead of a hard-coded English title.

## [1.17.11] - 2026-10-07

### Fixed

- An empty inline property (`Neos.Neos:Editable` with `block = false`) can be
  typed into again. Clicking it used to select it without placing the caret.
  The caret now appears at the start of the line, before the placeholder.

## [1.17.10] - 2026-10-07

### Changed

- The preview and shareable preview links show hidden content elements, as
  editors see them in the backend: anyone holding a share link for a page sees
  its hidden elements as well. Removed content is never shown.

### Fixed

- **Hidden pages can be previewed and shared.** The preview and share links
  of a hidden page answered 404, although previewing a page before it goes
  live is the main reason to hide it. The preview now uses the backend user's
  visibility in every rendering mode, as the classic UI's preview does. Both
  render under the Studio's own content cache discriminator, so hidden
  content never reaches a public frontend cache entry.

## [1.17.9] - 2026-10-07

### Fixed

- Enter starts a new paragraph again in properties configured with
  `autoparagraph: true` and `formatting.p: false`; only Shift+Enter worked.
  As in the classic UI, `formatting.p` now only controls the paragraph entry in
  the toolbar, and `autoparagraph` alone decides whether Enter adds
  paragraphs.

## [1.17.8] - 2026-10-06

### Added

- **Inline styles in the block toolbar.** With a collapsed caret, the block
  toolbar now lists inline styles too, not only block styles, as the classic
  UI's style dropdown did. Sites that define whole-block looks as inline
  styles (for example a heading look applied through a `<span>`) no longer
  require selecting the text first. Applied at the caret, such a style wraps
  the whole text block and the caret stays where it was.

### Fixed

- **A blank line is stored as `<p>&nbsp;</p>`, as CKEditor stores it.**
  Pressing Enter twice left an empty `<p></p>` that collapses to zero height
  in the frontend, so text edited in Studio lost its paragraph spacing.
  Stored fillers load back as empty paragraphs rather than as a real space.

## [1.17.7] - 2026-09-30

### Fixed

- Opening or reloading a page keeps the preview at the top. Selecting the
  document node, which sites often wrap around the whole page body, scrolled
  the preview partway down the page. The document stays outlined, and
  selecting content elements still scrolls them into view.

## [1.17.6] - 2026-09-28

### Fixed

- Content laid over an image, such as a hero heading, can be hovered, clicked
  and edited again while the image's "Select image" overlay is shown. Only
  the overlay's button captures the pointer now.

## [1.17.5] - 2026-09-28

### Changed

- The "Based on" picker of the Create task dialog shows the workspace icons
  and task status badges used in the switcher and the review dialog.
- The review dialog's "Publish selected" button uses the check icon.
- Requires `medienreaktor/neos-api` ^1.17.5.

## [1.17.4] - 2026-09-28

### Changed

- **One "Review and publish" button replaces "Review" and "Publish all".** It
  opens the review dialog with every changed document preselected, so
  publishing always goes through the dialog. Anyone can review; publishing
  needs write access to the base workspace (`Neos.Neos:LivePublisher` for
  live) and, with access roles, permission to publish to live. The button
  and its target badge are blue for live and purple otherwise.
- **The workspace switcher names both the checked-out workspace and its
  publish target**, with a "→ target" badge that is green for live and orange
  for a shared workspace.
- **The review dialog** shows workspace icons (live, shared, personal,
  private, or a task's own icon and colour) and task status badges in both
  pickers, shows counts as badges, keeps "Publish selected" green, and closes
  after a publish or discard, including after a resolved conflict.
- The confetti burst for a successful publish now plays from the review
  dialog. The `publishCelebration` setting still turns it off.
- Preview and Share form one icon-only split button next to the dimension
  switcher. Sync is icon-only and orange whenever it is shown.
- Requires `medienreaktor/neos-api` ^1.17.4.

### Removed

- The topbar's direct "Publish all" action.

### Fixed

- Changed interface labels show up immediately. The label bundle is
  requested with the core's translation cache version, as in the classic
  backend, instead of staying in the browser cache for a week.

## [1.17.3] - 2026-09-24

### Fixed

- **The preview tab stays a preview.** Links in a page opened in a separate
  tab used to lead into Neos' own preview in an editing mode, where links
  often do not navigate. They now stay in the Studio preview and its
  rendering mode. Previewing another document reuses the open preview tab
  instead of opening a new one, as in the classic UI.

## [1.17.2] - 2026-09-17

### Fixed

- **Plugins registered under `Medienreaktor.NeosStudio.plugins` are no
  longer dropped in some installations.** The package's own empty default
  for that setting replaced the entries of any package whose settings were
  merged before it. Whether a plugin survived therefore depended on package
  load order, and the affected properties fell back to a read-only editor.

## [1.17.1] - 2026-09-15

### Changed

- **Inline editing handles `autoparagraph` the way the classic Neos UI does.**
  Inline properties without an `autoparagraph` setting no longer get
  paragraphs; set `autoparagraph: true` to keep them. Values already stored as
  `<p>…</p>` keep the tag until they are next edited. In the inspector's rich
  text editor, only an explicit `autoparagraph: false` has this effect.

### Fixed

- **No stray `<p>`:** properties with `autoparagraph: false` are stored as
  bare text (`Title` instead of `<p>Title</p>`), in inline editors and in the
  inspector. Headings and paragraphs with a class or alignment keep their
  tags.
- **Enter inserts a line break** in these properties instead of doing
  nothing. List items, table cells and code blocks keep their own Enter
  handling.
- **Same rules as the classic UI:** autoparagraph is also off for inline
  properties rendered as a `<span>` (`block = false`) or `<h1>`–`<h6>`, and
  for inline properties that do not set `autoparagraph` at all.

## [1.17.0] - 2026-09-14

### Added

- **The session's CSRF token is available to plugins** as `csrfToken` in the
  shell configuration. Plugins that call classic, session-authenticated
  backend routes can send it as the `X-Flow-Csrftoken` header, as the classic
  UI does.

## [1.16.2] - 2026-09-08

### Fixed

- The highlight on an element revealed by a deep link is now easy to notice:
  it waits until scrolling has finished and blinks twice, clearly, over 1.8
  seconds. It used to play while the page was still scrolling and was too
  faint to see.

## [1.16.1] - 2026-09-08

### Fixed

- The deep-link highlight is no longer sent to the previously open document,
  which loads first on startup. It now waits for the linked one.

## [1.16.0] - 2026-09-08

### Added

- **Deep links can point at a content element.** Add
  `?reveal=<aggregate id>` next to `?node=` to select that element once the
  document has loaded. The element is scrolled into view, outlined, and
  briefly highlighted (a static tint with `prefers-reduced-motion`). An ID
  that no longer resolves falls back to opening the page.

## [1.15.0] - 2026-09-08

### Added

- **Deep links into Studio.** `/neos/studio?node=<base64url node address>`
  opens that document, so backend features such as search results, reports or
  notifications can link editors into Studio instead of the classic content
  module. The link survives the login redirect. Only the node and its
  dimensions are taken from the address; the workspace stays the editor's
  current one, so a link that names live does not put the editor in live.
  The parameter is removed from the visible URL right away, and malformed
  links are ignored.

## [1.14.3] - 2026-09-02

### Changed

- **One boot screen until the shell is ready.** A full-viewport spinner
  covers the Studio from first paint until the first preview page has rendered
  and no request is pending, instead of the panels assembling themselves one
  spinner at a time. It gives way after 15 seconds, or earlier when no site can
  be opened or the root document fails to resolve. The transient "Select a
  document…" placeholders in the preview and the outliner are gone, along with
  their translation keys.
- **Stacked dialogs.** A dialog that opens another one, such as the settings
  modal opening a role, site or user dialog, now dims and steps back behind it.
  Dialog enter and exit animations ease their scale instead of snapping.
- Settings pages sit closer to the dialog header.
- Requires `medienreaktor/neos-api` ^1.14.3.

### Fixed

- **Escape leaves the asset picker.** Pressing Escape while the Media Library
  is in picker mode cancels the pick and returns to the previous tab, like the
  banner's Cancel button, which now shows an Esc hint. The Media Library takes
  keyboard focus when picking starts, so this also works when the pick began in
  the preview or the inspector. An open popup or search field still takes the
  first Escape.
- The Media Library tab is solid blue while a pick is pending in dark mode
  too.

## [1.14.2] - 2026-08-31

### Added

- **`Medienreaktor.NeosStudio.publishCelebration`** turns off the confetti
  burst after a successful "Publish all" for the whole installation. It
  defaults to `true`; editors whose system asks for reduced motion never see
  the animation either way.

### Changed

- **Inspector tabs show their icons only and wrap**, as in the classic Neos
  inspector, instead of scrolling labelled tabs sideways off the edge of the
  panel. The label remains available to screen readers and as a tooltip, and a
  tab configured without an icon keeps its label.
- Requires `medienreaktor/neos-api` ^1.14.1.

## [1.14.1] - 2026-08-27

### Changed

- The access role editor's "Page tree" tab is called "Documents", in line with
  the Neos naming.

## [1.14.0] - 2026-08-27

### Added

- **Tree context menus act on the whole multi-selection.** In the document
  tree and the content outliner, right-clicking a row that belongs to a
  Cmd/Ctrl/Shift selection applies the menu to every selected node;
  right-clicking outside the selection selects that row instead, as in a file
  manager. Hide, Unhide and Delete skip the nodes they cannot act on (tethered,
  not permitted, already in the wanted state) and show a count, such as
  "Delete (3)"; a mixed selection offers Hide and Unhide side by side, and the
  delete confirmation names the count. Selected nodes whose ancestor is also
  selected are left out, since the ancestor covers them.
- **Cut and Copy capture the selection as one clipboard entry**, in document
  order, and Paste inserts the whole group in one batch, keeping its order, for
  moves and copies alike. Paste is offered only where every captured node type
  is allowed. The Clipboard panel shows a group as its first label plus "+2",
  with the full list in the tooltip, and a cut group dims all its rows in the
  trees. Commands in a batch are not transactional: if one fails, the ones
  before it stay applied as discardable workspace changes.
- **Duplicating in place**: "Paste after" on the very node a copy was taken
  from now duplicates it. Pasting into the node itself, or pasting a cut entry
  after itself, stays blocked.

### Fixed

- Right-clicking in the media tree no longer desyncs its highlighted row from
  the active filter.

## [1.13.0] - 2026-08-25

### Added

- **Dynamic access roles.** Administrators create named restriction sets in a
  new Access roles section of the settings, and assign editors to them, without
  `Policy.yaml` or a deployment. A role narrows sites, branches of the document
  tree (picked from the real tree, allowed or denied with or without
  sub-pages), dimensions and workspaces, including live, plus the capabilities
  edit, create, delete and move. An empty list means unrestricted. Roles are
  additive, and a single role must cover the whole operation, so "may edit the
  draft" and "may read live" never combine into writing on live.
- **Restrictions are enforced by the content repository**, which refuses writes
  outside a user's roles even for hand-crafted API requests. The check can only
  add a refusal on top of Neos' own decision, never grant anything, and lets
  requests through if it fails itself. Live stays readable for everyone, so
  the website keeps rendering for a role's members.
- **The shell follows the roles.** The document tree shows only granted
  branches and the path down to them, with the ancestors on that path dimmed
  and locked. Pages outside a role render as a read-only preview with the
  inspector disabled and a notice; withheld capabilities disable their context
  menu actions, drag and drop, the creation panel and the New-page button.
  Site, dimension and workspace switchers narrow to what a role leaves open,
  and blocked dimension values show a lock. A user whose role changes
  mid-session so that they may no longer write in their current workspace gets
  a dialog that moves them to a permitted one.
- **Node listings and document search are filtered server-side**, so pages a
  role hides do not surface as search hits. Unrestricted accounts skip the
  filter entirely.
- Users without a role stay unrestricted, and members of
  `Neos.Neos:Administrator` are never restricted, so nothing changes until an
  administrator assigns a role.
- Database migrations for the tables holding access roles and their members;
  run `./flow doctrine:migrate`.
- Settings under `Medienreaktor.NeosStudio.accessControl`: `bypassRoles` (Flow
  roles never restricted, default `Neos.Neos:Administrator`),
  `restrictUnassignedUsers` (`true` makes a user without a role deny-all;
  default `false`) and `enforceContentRepository` (default `true`; `false`
  keeps the roles a pure UI feature without refusing writes in the content
  repository).
- The privilege target `Medienreaktor.NeosStudio:Api.AccessRoles.Write` for
  managing access roles, granted to `Neos.Neos:Administrator`; every editor may
  read their own effective access.

### Changed

- **The package sets the content repository's `authProvider`** on the
  `default` preset (`Neos.ContentRepositoryRegistry.presets.default`) to a
  factory that wraps Neos' own provider. An installation that configures its
  own `authProvider` there has to decide which one wins.
- Requires `medienreaktor/neos-api` ^1.13.0, which provides the node read
  filter interface the access roles plug into.

### Fixed

- Dialogs no longer let wide content, such as a long tab strip or an
  unbreakable string, spill out past their right edge.

## [1.12.1] - 2026-08-24

### Changed

- Requires `medienreaktor/neos-api` ^1.12.1.

### Fixed

- **The rich text editor stores lists and table cells like CKEditor.** It
  used to wrap the content of every list item, including nested ones, and of
  single-paragraph table cells in a `<p>` on the first edit, which leaked into
  the stored markup.

## [1.12.0] - 2026-08-24

### Changed

- **The link editor's "Asset" tab is called "Media"**, matching the Media
  Library, and browses media like the Media Library. It no longer shows a
  caption for the linked asset.
- Panels and their toolbars are roomier, and the search and filter controls in
  the Documents tree, the node creation panel and the Media Library header
  float on their own translucent surface over a toolbar that fades into the
  content below.
- Requires `medienreaktor/neos-api` ^1.12.0.

### Fixed

- In Safari, scrolled content no longer shows as a thin line above the panel
  toolbars.

## [1.11.2] - 2026-08-24

### Added

- **Property help in the inspector.** `ui.help.message` and
  `ui.help.thumbnail` on a property render as a question-mark icon beside its
  label, opening a popover with the message and thumbnail, as in the classic
  UI. `resource://` thumbnails resolve. The scope hint opens the same way, by
  clicking its icon rather than the whole label.

### Changed

- Requires `medienreaktor/neos-api` ^1.11.2.

### Fixed

- The link editor keeps its height when the document tree is expanded, which
  now scrolls instead of growing the dialog past the viewport.

## [1.11.1] - 2026-08-19

### Changed

- The active tab carries a subtle top border.
- Requires `medienreaktor/neos-api` ^1.11.1.

## [1.11.0] - 2026-08-19

### Added

- **A menu next to the logo lists the classic Neos backend modules**, filtered
  by the user's privileges and labelled in their interface language. Its
  Content group links to Neos Studio and, when `Neos.Neos.Ui` is installed, to
  the classic UI. It is on by default; set
  `Medienreaktor.NeosStudio.enableLegacyModules` to `false` to hide it.

### Changed

- **The notification bell only appears while something is unread**, and the
  "Clear notifications" action is gone. Notifications and tasks are polled
  every five minutes instead of every 30 seconds; your own actions still
  update them immediately.
- The sidebar toggle shows a panel icon instead of a hamburger.
- Requires `medienreaktor/neos-api` ^1.11.0.

## [1.10.0] - 2026-08-19

### Added

- **Node creation handlers run.** The creation dialog sends all its element
  values along with the create command, so a node type's server-side
  `nodeCreationHandlers` (promoted elements, packages like
  `Flowpack.NodeTemplates`) work as in the classic UI. Elements named after a
  property still set that property, and win over handler output.

### Changed

- Requires `medienreaktor/neos-api` ^1.10.0, which runs the node creation
  handlers.

## [1.9.10] - 2026-08-18

### Added

- **Preview button in the top bar**, next to Share: opens the selected
  document in a new tab as visitors see it, in the active workspace and
  dimension. Deleted pages still render. It replaces the open-in-new-tab
  button that went away with the preview toolbar in 1.7.

### Changed

- The header toolbar switches to icon-only buttons at wider widths than before,
  so presence avatars or a Synchronize button on an outdated workspace can no
  longer push it past the edge. Synchronize and Publish now lose their labels
  too, and a long workspace title in the switcher is truncated.
- Requires `medienreaktor/neos-api` ^1.9.10.

## [1.9.9] - 2026-08-18

### Changed

- Requires `medienreaktor/neos-api` ^1.9.9.

### Fixed

- **Sites that wrap an element's metadata twice** (once around the element,
  again around its inner content area) no longer nest the element inside itself
  each time an edit re-renders it in place. Selection, edit locks and outlines
  all treat the outermost wrapper as the element.
- Content collections no longer get a background tint on hover or selection.

## [1.9.8] - 2026-08-18

### Changed

- No functional changes; requires `medienreaktor/neos-api` ^1.9.8.

## [1.9.7] - 2026-08-18

### Changed

- Requires `medienreaktor/neos-api` ^1.9.7.

### Fixed

- **Safari kept showing outdated content** even after 1.9.6, because it still
  answered from responses it had cached earlier. In-place element renders and
  preview loads now use a unique URL each time. The Studio shell page is sent
  `no-store` too, so a cached shell can no longer hold on to an old bundle
  after a deploy.

## [1.9.6] - 2026-08-18

### Changed

- Requires `medienreaktor/neos-api` ^1.9.6.

### Fixed

- **Safari showed stale previews and element renders after an edit.** The
  preview is now sent with `Cache-Control: private, no-store` instead of
  `no-cache`, and the shell no longer lets the browser cache answer API reads.

## [1.9.5] - 2026-08-10

### Changed

- Requires `medienreaktor/neos-api` ^1.9.5.

### Fixed

- The realtime sidecar now actually sends `NEOS_HOST_HEADER`. Node's built-in
  `fetch` silently dropped the `Host` header, so behind a host-based redirect or
  rewrite every authentication check and feed read failed. The sidecar doesn't
  follow redirects and stops waiting for a request after 30 seconds.

## [1.9.4] - 2026-08-10

### Changed

- Requires `medienreaktor/neos-api` ^1.9.4.

### Fixed

- A document property with `ui.reloadIfChanged`, and hiding or unhiding a
  document, now reloads the preview right away, as in the classic UI. Before,
  Studio first tried an in-place update that could not work for documents, and
  that led to timeouts and flicker. Content elements still update in place.

## [1.9.3] - 2026-08-10

### Changed

- Requires `medienreaktor/neos-api` ^1.9.3.

### Fixed

- The image and asset editors in the inspector pick up changes made elsewhere.
  An image chosen through the preview's image overlay, or changed by a
  collaborator, used to show the old asset until a full browser reload.

## [1.9.2] - 2026-08-10

### Changed

- Requires `medienreaktor/neos-api` ^1.9.2.

### Fixed

- **Elements re-rendered in place keep their editing setup.** Inline editors in
  swapped fragments used to fall back to the default block settings: they
  accepted paragraphs and lost style classes. Root-level editors and
  collection add buttons also stayed missing.
- Assigning an image no longer discards the first pick when it reveals
  dependent fields in the inspector (`ClientEval` visibility changes).
- A caret left in an element no longer keeps your own changes from refreshing
  it while the preview window is not focused.

## [1.9.1] - 2026-08-10

### Added

- **Edit locks for collaborative editing.** The content element you select is
  locked for you. Colleagues see it read-only with a pencil badge, the
  inspector shows who holds the lock, and clicks and hovers inside it are
  ignored. When the holder moves on or disconnects, the next person waiting
  gets the lock. Documents are never locked.
- **Live typing.** While you hold a lock, colleagues see your text and caret
  update as you type, with your name on the caret.
- Edit locks and live typing need the realtime sidecar; without one,
  collaboration works as before.

### Changed

- **Inline edits save while you type**: 1.5 seconds after the last keystroke,
  at least every 5 seconds while you keep typing, and when you leave the field.
  This matches the classic UI.
- In the Workspaces history graph, a run of typing saves by one person on one
  node shows as a single step.
- Requires `medienreaktor/neos-api` ^1.9.1.

## [1.9.0] - 2026-08-06

### Added

- **Optional realtime sidecar** for collaboration: a WebSocket server based on
  Hocuspocus. Presence and colleagues' changes arrive in under a second.
  Polling now happens once per workspace instead of once per editor every 2
  seconds. If the sidecar is unreachable, Studio switches back to HTTP polling
  on its own, and uses the sidecar again once it is back.
- **Light, dark and system UI modes**, chosen per user in the profile settings
  from macOS-style preview tiles. The whole interface has been restyled for
  the light mode, and system mode follows the operating system. Dark is the
  default.
- The sidecar is the Node server in `Resources/Private/Realtime/` (Node 22 or
  newer, `npm install`, `npm start`), configured with `REALTIME_SHARED_SECRET`
  and `NEOS_BASE_URL`; TLS is expected to end at a reverse proxy in front of
  it. On the Neos side, the settings
  `Medienreaktor.NeosStudio.realtime.websocketUrl` and
  `Medienreaktor.NeosStudio.realtime.sharedSecret` connect it; the secret must
  equal the sidecar's `REALTIME_SHARED_SECRET`.
- The endpoint `/api/realtime/workspaces/{name}/events`, through which the
  sidecar reads the change feed with the shared secret. It answers 404 while
  `sharedSecret` is empty.

### Changed

- Requires `medienreaktor/neos-api` ^1.9.0.

## [1.8.0] - 2026-08-06

### Added

- **The interface is translated into all 14 languages Neos offers**: Danish,
  Spanish, Finnish, French, Khmer, Latvian, Dutch, Norwegian, Polish,
  Brazilian Portuguese, Russian and Simplified Chinese join English and German.
  Each language uses the same terms as the classic Neos UI.

### Changed

- The language dropdown in the profile settings shows each language's own name
  first, followed by its English name in grey.
- Requires `medienreaktor/neos-api` ^1.8.0.

## [1.7.6] - 2026-08-06

### Changed

- Requires `medienreaktor/neos-api` ^1.7.6.

### Fixed

- While an edited node reloads, the trees keep showing its row. Hiding or
  unhiding a node used to flash a loading placeholder and a stray expand arrow.

## [1.7.5] - 2026-08-06

### Added

- **Node decorators**, a new plugin registry (`nodeDecorators` on
  `window.NeosStudio`) that controls how a node looks in every tree: document
  tree, content outliner, search results and document pickers. A decorator can
  replace the type icon, add a badge to a corner of the icon, or change the
  color or opacity of the whole row. Studio's own type icons and its marks for
  hidden and hidden-in-menu nodes use the same registry.
- Deleted nodes, where they appear in a tree, are dimmed, and the deleted node
  itself has a trash-can badge.

### Changed

- Requires `medienreaktor/neos-api` ^1.7.5.

## [1.7.4] - 2026-08-06

### Changed

- No functional changes; requires `medienreaktor/neos-api` ^1.7.4.

## [1.7.3] - 2026-08-06

### Added

- Publishing all changes successfully sets off a burst of confetti.

### Changed

- **All Studio shortcuts are now ⌘⇧ (Ctrl+Shift on Windows and Linux) plus a
  letter.** These keys work everywhere, including while typing and on non-US
  keyboards. Toggle sidebar moves from ⌘B to ⌘⇧B, and Open settings moves from
  ⌘, to ⌘⇧O. ⌘/ no longer opens the shortcut overview; use `?`.
  Publish (⌘⇧P) and Reload preview (⌘⇧R) are unchanged.
- For plugin authors: a shortcut can declare `key: 'x'` instead of a full
  `combo`, which still works. A shortcut registered with `key` gets the ⌘⇧
  prefix automatically and also works inside inputs. Keys the browser always
  keeps for itself (`n`, `t`, `w`, `i`, `j`, `c`) are rejected with a console
  warning.

### Removed

- Arrow-key navigation in the document tree, content outliner, media folder
  tree and link picker tree.

## [1.7.2] - 2026-08-06

### Added

- **Shareable preview links.** The new Share button next to Review creates a
  link that shows the current page read-only, as a visitor would see it, to
  people without a login. This works for pages in private and shared
  workspaces too. Each link has a label and an expiry time (24 hours, 2 days
  or 7 days). The link is shown only once, when it is created. The dialog
  lists your active links and lets you revoke them. A link never shows more
  than the person who created it can see.
- `Medienreaktor.NeosStudio.previewLinks.defaultLifetime` (default `P2D`) and
  `Medienreaktor.NeosStudio.previewLinks.maxLifetime` (default `P7D`). No
  link can be valid for longer than `maxLifetime`.
- A database migration for the preview links table; run
  `./flow doctrine:migrate`.

### Security

- `/neos/studio/share/{token}` is open to anonymous visitors: the token in the
  URL is the only credential.
- Only a hash of each preview link's token is stored. Shared pages are sent
  with `noindex`, `no-store` and `Referrer-Policy: no-referrer`, and they
  never start a backend session. Invalid, expired and revoked links answer
  401.

## [1.7.1] - 2026-08-06

### Changed

- Media library cards and list rows fade in as more of them load, and each
  thumbnail fades in once its image has loaded.

### Fixed

- Expanding a folder in a tree no longer briefly replaces the folder's name
  with a loading placeholder.

## [1.7] - 2026-07-29

### Added

- **Task workflow: a task gets a workspace of its own, like a feature branch.**
  A task workspace is an ordinary shared Neos workspace. Its creator and the
  reviewers can manage it, the assignee can work in it, and editors who are not
  involved don't see it.
- **Tasks board**, a new panel with Open, In review and Done columns. Cards
  show the assignee, the comment count and whether the task has unpublished
  changes. Dragging a card to In review submits the task, and dragging it back
  to Open reopens it. Dropping it on Done opens the Review Changes dialog for
  the task's workspace. A task with nothing to publish is completed directly.
  Clicking a card opens a read-only view, and editing is a separate action.
- **Tasks in the workspace switcher**: they are grouped under Tasks, with
  badges colored by status. The switcher itself takes the color of the current
  task's status (purple for a plain collaborative workspace). A submenu offers
  Send to review, Complete and Reopen. "Add task workspace…" creates a task and
  switches to it right away, which is also what happens when you create a task
  from the board.
- **Tasks complete themselves**: when everything in a task workspace has been
  published, the task is marked done and the people involved are notified, no
  matter where the publish was started.
- **Comments on tasks.** Anyone who can read the task workspace can join the
  discussion. Send to review can include a comment for the reviewers. New
  comments notify the creator, the assignee and earlier commenters.
- **Notifications**: a bell in the top bar collects assignments, review
  requests, reopened tasks, comments and completed tasks. Clicking one opens
  its task, and read notifications can be cleared. Other packages can send
  their own notifications through
  `Medienreaktor\NeosStudio\Service\NotificationService` (`notify()`,
  `notifyUsers()`, `notifyUsersWithRole()`).
- **Workspace decorators**, a new plugin registry (`workspaceDecorators`) for
  badges and groups in the workspace switcher and the Workspaces
  administration, based on a workspace's `extensions` data. The plugin API now
  also includes `apiFetch` and `ApiError`, for calling Studio's API with the
  signed-in user's token, and `presenceColor` and `presenceInitials`, for
  drawing avatars that match Studio's.
- API endpoints under `/api/tasks` and `/api/notifications`, protected by the
  same OAuth bearer tokens as the NeosApi.
- Database migrations for the notification, task and task comment tables
  (MySQL/MariaDB only); run `./flow doctrine:migrate`.
- Tasks complete through a hook registered on the content repository preset
  `default`; a content repository under another preset needs
  `Medienreaktor.NeosStudio:TaskWorkspaceLifecycle` registered there too.
- `Medienreaktor.NeosStudio.taskWorkflow.reviewerRole` names the reviewers
  (default `Neos.Neos:LivePublisher`). Editors get the privileges to read and
  work on tasks; approving a task is granted to `Neos.Neos:LivePublisher`.

### Changed

- The trees show placeholder rows shaped like the real rows while they load,
  rows fade in, and the expand arrow turns instead of switching icons.
- Requires `medienreaktor/neos-api` ^1.7, which provides the extension point
  that adds task data to workspaces in API responses.

### Removed

- The preview's reload and open-in-new-tab buttons. Reload the preview with
  ⌘⇧R (Ctrl+Shift+R).
- The "Just you" hint next to the workspace switcher. When nobody else is in
  the workspace, no avatars are shown.

## [1.6] - 2026-07-28

### Added

- **Styles from `styleDefinitions`.** The rich-text toolbars, inline and in
  the inspector, offer a styles picker that assigns CSS classes from the same
  `ui.inline.editorOptions.formatting.styleDefinitions` configuration the
  classic UI's CKEditor reads, so a site needs no Studio-specific keys. Block
  elements (`p`, `h2`, ...) become block styles, anything else an inline
  style. Only configured classes survive saving, so pasted markup cannot bring
  its own; malformed or unsupported definitions are dropped with a console
  warning. Inline, each entry previews itself in the site's own CSS.
- **Replace Asset is back in the media library**, from the asset details
  dialog and the asset context menu: a dropzone limited to the asset's type,
  the current file for comparison, upload progress, the option to keep the
  filename, and a note when the asset is in use. Cropped variants do not offer
  it.

### Changed

- The workspace switcher disables other base workspaces while the personal
  workspace has unpublished changes, with a hint to publish or discard first,
  instead of letting the rebase fail. The current base and the collaborative
  entries stay available.
- The small favicons are sharper.
- Requires `medienreaktor/neos-api` ^1.6, which can list deleted pages
  without their content elements and guards asset replacement.

### Fixed

- A property rendered inline (`Neos.Neos:Editable` without `block`) no longer
  accepts paragraphs, headings, lists or other block markup when it declares
  no editor options; Enter no longer splits it, and alignment and table
  buttons no longer appear where they had no effect.
- An empty inline-editable property no longer shows an extra empty line above
  its placeholder.

## [1.5.2] - 2026-07-28

### Changed

- The favicons show the new Neos Studio logo.

## [1.5.1] - 2026-07-28

### Changed

- **New Neos Studio logo** in the sidebar header.
- The Trash panel lists deleted pages only. It no longer reports a count of
  deleted content elements with advice to discard their changes, which was
  wrong for content inherited from the base workspace.

## [1.5] - 2026-07-27

### Added

- **Trash panel**: the deleted pages of the current workspace, newest first,
  with who deleted them and when. Restoring needs no confirmation unless
  deleted ancestors come back with the page. Opening an entry shows the page
  as it was, read-only, with a banner offering to restore it.
- **History panel**: the unpublished editing steps of the open page, newest
  first, as recorded since the workspace forked. Selecting a step inspects the
  node it changed. Collaborators' edits appear on their own.

### Changed

- **Deleting a node is a soft removal**, as in the classic Neos UI: the
  subtree is tagged `removed` and disappears for editors, but the deletion
  stays a pending change that can be reviewed, published or discarded per
  document, and discarding restores the node. The content repository removes
  it for good in live once the deletion is published.
- **Workspaces graph and change logs restyled.** Slimmer, monochrome
  workspace cards with a "HEAD" tab on the checked-out workspace instead of an
  "Editing" chip; the legend is gone. Changes are coloured consistently across
  the history, the graph and the review dialog: additions green, modifications
  blue, removals red, dimension variants purple. Tagging steps (hidden, shown,
  removed, restored) no longer fold out.
- The review dialog names the kind of change ("Properties changed",
  "References changed", "Renamed", "Moved", "Variant created") where it is
  unambiguous, and uses the same icons and selection look as the trees.
- The workspace history tells a deletion from hiding ("Removed" / "Restored"
  instead of "Visibility changed").
- Node Types cards show their text in white on dark cards.
- Requires `medienreaktor/neos-api` ^1.5, for the deleted-node opt-in and the
  subtree tag on the events feed.

### Fixed

- A deleted node can be reviewed, published and discarded per document. It
  used to show up as a raw identifier badged "changed", and publishing or
  discarding it failed.
- A panel added after the layout was stored (by an update or a plugin) joins
  the tab group of its siblings instead of opening a group of its own.
- The `dev-main` branch alias follows the current minor version; it had
  stayed at `1.0.x-dev`.

## [1.4] - 2026-07-24

### Changed

- **Requires `medienreaktor/neos-api` ^1.4.** That release unifies the API
  contract and is a breaking server change; Studio 1.4 and API 1.4 have to be
  updated together. A plugin calling the API directly must follow the same
  changes: `/nodetypes` and `/datasources` are now `/node-types` and
  `/data-sources`, node and variant responses are wrapped in `node` and
  `variants`, asset writes go to `/media/assets/neos/{id}`, tags and
  collections are added and removed as sub-resources, and no endpoint takes a
  `DELETE` body any more.

## [1.3] - 2026-07-23

### Added

- **Workspaces panel**: every workspace as a git-style branch off its base,
  with live as the trunk. Branches split off at their actual fork point, carry
  their pending changes as commit dots (one dot per editing step) and end in a
  card showing classification, change count and outdated or read-only state.
  Selecting a card highlights its publish path to live.
- **Checkout and Rebase on workspace cards.** "Checkout" moves the editing
  context into a personal or writable shared workspace; "Rebase" synchronizes
  the checked-out workspace with its base, or moves it onto another root or
  shared workspace. "Review changes" opens the review dialog for that
  workspace.
- **Branch history** in the Workspaces panel: a log of a branch's editing
  steps, each unfolding into per-property before/after diffs.
- **Net diff in the review dialog**: each document row unfolds into what
  publishing would actually apply, one block per changed node, so five edits
  of the same text read as one change.

### Changed

- Shorter topbar labels: "Publish all" and, in German, "Änderungen prüfen".
- Requires `medienreaktor/neos-api` ^1.3, for the pending-events and
  document-diff resources.

### Fixed

- Change counts on the Publish and Review buttons count distinct nodes, so a
  node changed in two dimensions no longer counts twice.

## [1.2.6] - 2026-07-22

### Added

- **Review any workspace.** A dedicated Review button in the topbar opens the
  review dialog with a source ("Changes in") and a target ("Publishing to");
  the pickers only offer a workspace and its base. Changes of a shared
  workspace can now be published to live without entering it collaboratively.
  Publishing requires the publish permission, discarding requires write access
  to the reviewed workspace.

### Changed

- The pending-changes count moves from the Publish button to the Review
  button; "Review changes" is no longer in the Publish menu.

## [1.2.5] - 2026-07-22

### Added

- **Keyboard shortcuts** with an overview dialog (Shift+?): toggle the sidebar
  (Mod+B), open settings (Ctrl+, on macOS, Mod+, elsewhere), publish all
  changes (Mod+Shift+P) and reload the preview (Mod+Shift+R). Plugins can
  register their own or override built-ins through `shortcuts` and
  `useKeyboardShortcut` on `window.NeosStudio`.

### Fixed

- Dragging a tab to the last position of its group lands there; in a group of
  two, the move did nothing.

## [1.2.4] - 2026-07-22

### Added

- **Node Types panel**: the content model as a pannable, zoomable graph next
  to the Media Library. Every node type is a card with its own and inherited
  properties and references, connected along its supertypes; selecting one
  highlights its inheritance chain, and a search finds and centres matches.
  The property sections are collapsible.

## [1.2.3] - 2026-07-22

### Added

- Panels can be hidden and shown again from the tab context menu, which also
  resets the layout to its default.
- The secondary dock can be resized; its width is remembered.

### Changed

- The toolbar adapts to narrow widths by hiding switcher labels and presence
  avatars.

## [1.2.2] - 2026-07-22

### Changed

- The secondary dock with the inspector collapses instead of disappearing
  while the Media Library or another main panel is showing, and can still be
  expanded there.

## [1.2.1] - 2026-07-22

### Fixed

- The sidebar header has the same height as the toolbar.

## [1.2] - 2026-07-22

### Added

- **Settings screens for users, sites and workspaces**, replacing the classic
  backend modules. Users: search, create, edit, reset passwords, activate,
  deactivate and delete, with self-lockout actions disabled. Sites: create,
  edit, take offline, put online and delete, with full domain management.
  Workspaces: create, edit, delete and manage access through role assignments.
  Each section is shown according to the corresponding classic module's
  privilege.
- **User menu** next to the logo: an initials avatar with a shortcut to the
  profile settings and a logout that also ends the Neos backend session.

### Changed

- A site that is not yet reachable in the current workspace says
  "(synchronize to access)" in the site switcher. Offline sites are no longer
  listed there.
- The German interface addresses editors informally ("Du") throughout.
- Requires `medienreaktor/neos-api` ^1.2, for the administration endpoints.

### Fixed

- Selecting a node whose node type uses numeric inspector group or tab ids no
  longer crashes the inspector.

## [1.1] - 2026-07-22

### Added

- **Collaborative editing (multiplayer).** Every shared workspace has a
  "Collaborative" entry in the workspace switcher that moves the editing
  context into that workspace, so changes are made directly in it together
  with everyone else working there. Personal pending changes stay untouched.
  Colleagues show up as avatars in the toolbar, as markers in the trees and as
  coloured outlines with name tags in the visual editor. Their content edits
  appear in place without reloading the page, and publishing, discarding or
  rebasing refreshes the view. It runs on plain HTTP polling; no WebSocket
  server is needed.
- Collaborative editing needs the presence and event feed endpoints of
  `medienreaktor/neos-api` 1.1. The Composer constraint still allows 1.0, so
  update the API package along with Studio.

## [1.0.1] - 2026-07-21

### Changed

- No changes; the tag points to the same commit as 1.0 and carries the
  GitHub release "1.0: First Release".

## [1.0] - 2026-07-21

### Added

- **A new editing UI for Neos 9**, a React single-page application served at
  `/neos/studio` and talking to Neos only through `medienreaktor/neos-api`.
  It needs no `Neos.Neos.Ui`, appears as "Neos Studio" above "Content" in the
  backend menu, and is where editors land after login.
- **Silent authentication.** Studio registers its own first-party OAuth client
  on first load; logged-in backend users get a token without a consent screen,
  and tokens are refreshed automatically.
- **Dockable panel system**: Visual Editor, Media Library, Documents, Outline,
  Create, Clipboard and Inspector are panels that can be docked, grouped as
  tabs, resized and collapsed. The layout is remembered.
- **Document tree and content outliner**, loading lazily and honouring the
  Neos `loadingDepth` settings, with node type icons, hidden states and
  pending-change markers. The documents panel searches by title and filters by
  node type.
- **Live preview with inline editing.** The page renders in an iframe through
  a Studio endpoint; elements are selected by clicking, with a handle for
  hiding, deleting and moving. Property changes re-render only the affected
  element where `reloadIfChanged` allows it.
- **Inline rich-text editing on TipTap 3**, with floating inline and block
  toolbars, tables and a shared Link Editor for links in the page and in the
  inspector.
- **Context menus and drag and drop**: copy, cut, paste, delete and hide on
  every node in the trees and the preview; constraint-aware moves in the
  trees; and a clipboard panel that survives navigation.
- **Node creation**: drag a node type from the Create panel into the preview,
  or use the insert dialog (before, inside, after), filtered by node type
  constraints.
- **Inspector** with tabs and groups from the node type schema and editors for
  text, text area, rich text, select boxes (also backed by data sources),
  references, assets, images with cropping, links, date and time, ranges,
  booleans, code, node type and URI path segment.
- **Inspector views and validation**: node info, column, table and time
  series views; the `Neos.Neos/Validation` validators with inline errors, tab
  badges and blocked saving; `ClientEval:` expressions for hidden properties
  and dynamic editor options.
- **Content dimensions**: a dimension switcher, shine-through indicators,
  one-click variant creation in the inspector and the preview, and a marker on
  properties that apply to all variants.
- **Media Library** with upload, asset details, tags and collections, usage
  information, context menus, and a picker mode for asset and image
  properties, including picking images directly in the preview.
- **Workspaces and publishing**: site and workspace switchers, a publish split
  button scoped to the current site, a review dialog, a Synchronize button for
  outdated workspaces and a conflict-resolution dialog for publish and sync.
- **Settings dialog** with self-service profile settings for every editor
  (name, email, password, interface language) and a read-only user list for
  administrators.
- **English and German interface**, translated through the Neos XLIFF
  infrastructure.
- **Plugin API.** Third-party packages register panels, inspector editors,
  views, validators, Link Editor tabs, modals and settings sections through
  observable registries on `window.NeosStudio`, with TypeScript declarations
  in `Resources/Private/StudioApi`. A plugin bundle is loaded through a single
  `Medienreaktor.NeosStudio.plugins` entry in `Settings.yaml`.

[Unreleased]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.16.0...HEAD
[2.16.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.15.0...2.16.0
[2.15.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.14.2...2.15.0
[2.14.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.14.1...2.14.2
[2.14.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.14.0...2.14.1
[2.14.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.13.0...2.14.0
[2.13.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.12.0...2.13.0
[2.12.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.11.2...2.12.0
[2.11.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.11.1...2.11.2
[2.11.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.11.0...2.11.1
[2.11.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.10.1...2.11.0
[2.10.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.10.0...2.10.1
[2.10.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.9.0...2.10.0
[2.9.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.8.1...2.9.0
[2.8.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.8.0...2.8.1
[2.8.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.7.0...2.8.0
[2.7.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.6.1...2.7.0
[2.6.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.6.0...2.6.1
[2.6.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.5.0...2.6.0
[2.5.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.4.0...2.5.0
[2.4.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.3.1...2.4.0
[2.3.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.3.0...2.3.1
[2.3.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.2.1...2.3.0
[2.2.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.2.0...2.2.1
[2.2.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.1.1...2.2.0
[2.1.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.1.0...2.1.1
[2.1.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.0.5...2.1.0
[2.0.5]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.0.4...2.0.5
[2.0.4]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.0.3...2.0.4
[2.0.3]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.0.2...2.0.3
[2.0.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.0.1...2.0.2
[2.0.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.19.1...2.0.0
[1.19.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.19.0...1.19.1
[1.19.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.18.1...1.19.0
[1.18.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.18.0...1.18.1
[1.18.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.15...1.18.0
[1.17.15]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.14...1.17.15
[1.17.14]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.13...1.17.14
[1.17.13]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.12...1.17.13
[1.17.12]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.11...1.17.12
[1.17.11]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.10...1.17.11
[1.17.10]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.9...1.17.10
[1.17.9]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.8...1.17.9
[1.17.8]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.7...1.17.8
[1.17.7]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.6...1.17.7
[1.17.6]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.5...1.17.6
[1.17.5]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.4...1.17.5
[1.17.4]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.3...1.17.4
[1.17.3]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.2...1.17.3
[1.17.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.1...1.17.2
[1.17.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.17.0...1.17.1
[1.17.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.16.2...1.17.0
[1.16.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.16.1...1.16.2
[1.16.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.16.0...1.16.1
[1.16.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.15.0...1.16.0
[1.15.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.14.3...1.15.0
[1.14.3]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.14.2...1.14.3
[1.14.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.14.1...1.14.2
[1.14.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.14.0...1.14.1
[1.14.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.13.0...1.14.0
[1.13.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.12.1...1.13.0
[1.12.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.12.0...1.12.1
[1.12.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.11.2...1.12.0
[1.11.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.11.1...1.11.2
[1.11.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.11.0...1.11.1
[1.11.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.10.0...1.11.0
[1.10.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.10...1.10.0
[1.9.10]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.9...1.9.10
[1.9.9]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.8...1.9.9
[1.9.8]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.7...1.9.8
[1.9.7]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.6...1.9.7
[1.9.6]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.5...1.9.6
[1.9.5]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.4...1.9.5
[1.9.4]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.3...1.9.4
[1.9.3]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.2...1.9.3
[1.9.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.1...1.9.2
[1.9.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.9.0...1.9.1
[1.9.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.8.0...1.9.0
[1.8.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.7.6...1.8.0
[1.7.6]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.7.5...1.7.6
[1.7.5]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.7.4...1.7.5
[1.7.4]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.7.3...1.7.4
[1.7.3]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.7.2...1.7.3
[1.7.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.7.1...1.7.2
[1.7.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.7...1.7.1
[1.7]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.6...1.7
[1.6]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.5.2...1.6
[1.5.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.5.1...1.5.2
[1.5.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.5...1.5.1
[1.5]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.4...1.5
[1.4]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.3...1.4
[1.3]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.2.6...1.3
[1.2.6]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.2.5...1.2.6
[1.2.5]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.2.4...1.2.5
[1.2.4]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.2.3...1.2.4
[1.2.3]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.2.2...1.2.3
[1.2.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.2.1...1.2.2
[1.2.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.2...1.2.1
[1.2]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.1...1.2
[1.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.0.1...1.1
[1.0.1]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/compare/1.0...1.0.1
[1.0]: https://github.com/medienreaktor/Medienreaktor.NeosStudio/releases/tag/1.0
