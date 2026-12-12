# Kirby internals

This page lists the Kirby internals that Kirby Blueprint Areas relies on. These are not
part of the public API, so check them when updating Kirby.

---

## Panel internals

- `panel.content` manager: `updateLazy`, `discard`, `publish`, `env`, and
  `request` are used to drive drafts and saving. A scoped compatibility adapter
  intercepts only API paths beginning with this plugin's blueprint prefix and
  forwards every other request to Kirby's original implementation.
  - Core reference: `panel/src/panel/content.js`
- `panel.view.props.versions` and `panel.view.props.lock` are read to compute
  diffs and lock state in `AreasView`.
  - Core reference: `panel/src/components/Views/ModelView.vue`
- Kirby 6.0.1 includes badges from area menu callbacks in the initial menu and on navigation.
  The Panel requests the current view's menu state after content changes and updates
  `panel.menu.items` locally while the user edits a form.
  - Core references: `src/Panel/State.php`, `panel/src/panel/menu.js`
- The Panel uses `content.save`, `content.publish`, `content.discard` and `keydown.cmd.s`.
- `panel.open(url, options)`: views, redirects and the back button load every
  URL through it. The navigation adapter wraps it to move the subpages of an
  area's page into the area while the current view belongs to that area. It
  identifies the area by `panel.view.id` and skips the current location, which
  is what the back button opens.
  - Core reference: `panel/src/panel/panel.ts`, `panel/src/panel/feature.ts`,
    `panel/src/panel/app.ts`
- `panel.act(response)` runs the redirect of a submitted dialog. The adapter
  replaces a redirect to the area's page with the area.
  - Core reference: `panel/src/panel/modal.ts`
- `panel.request(url, options)` sends `panel.view.path` as `X-Panel-Referrer`.
  Kirby's delete and rename dialogs redirect only if it is the path of the
  model's own view, so the adapter sends that path from a page or file view
  inside an area.
  - Core reference: `src/Panel/Controller/Dialog/PageDeleteDialogController.php`,
    `src/Panel/Controller/Dialog/PageChangeTitleDialogController.php`
- `k-link` leaves absolute URLs to the browser. The adapter opens those of page
  and file views through `panel.view.open()` in blueprint areas.
  - Core reference: `panel/src/components/Navigation/Link.vue`

## API routing assumptions

Kirby core registers `(:all)/changes/*` API routes before plugin routes, which
causes `Find::parent()` to reject plugin-specific paths. We therefore route area
saves to custom endpoints (`.../save`, `.../publish`, `.../discard`) instead of
relying on `.../changes/*`. Do not register compatibility aliases below that
reserved suffix: Kirby's core wildcard routes will always capture them first. The
adapter sends the canonical `{ values: {...} }` payload while the PHP layer keeps
a configurable legacy payload fallback.

Field and section APIs are exposed through Kirby's own nested API router. The
plugin preflights the exact path and method first, applies read/update model
authorization, and then dispatches the matched route. Mutating methods require
update permission unless the route explicitly declares
`blueprintAreasAccess: read`.

- Core reference: `config/api/routes/changes.php`
- Model resolution: `src/Cms/Find.php`

## Panel routes and controllers

- Field dialogs and drawers use the field's API endpoint as their Panel route.
  Kirby registers these routes for pages, files, users and the site. Each area
  registers its own pattern and passes the field to Kirby's
  `FieldDialogController` and `FieldDrawerController`.
  - Core reference: `config/areas/site/dialogs.php`, `config/areas/site/drawers.php`,
    `src/Panel/Controller/FieldController.php`
- Page and file views inside an area extend `PageViewController` and
  `PageFileViewController`. They override `breadcrumb()`, `prev()`, `next()` and
  the tab links in `props()`, and keep `api` and `link` unchanged.
  - Core reference: `src/Panel/Controller/View/ModelViewController.php`,
    `src/Blueprint/Tab.php`
- Kirby checks the area's `access` permission before every area route, so
  page dialogs, drawers and dropdowns stay behind `access.site`.
  - Core reference: `src/Panel/Router.php`, `src/Panel/Access.php`
- Kirby 6 field classes skip unknown props. An area's `open` mode is therefore
  added only to subclasses of `ModelListField`, `ModelPickerField` and
  `ButtonsField`, which ignore it unless a plugin declares the prop. Other
  fields may declare an `open` prop of their own meaning.
  - Core reference: `src/Form/Field.php`, `src/Form/Field/ModelListField.php`,
    `src/Form/Field/ModelPickerField.php`, `src/Form/Field/ButtonsField.php`

## Content/lock behavior

Locks are computed from the `changes` version and are per-model (not per view).
If multiple areas resolve to the same model, they share the same lock state.

- Core reference: `src/Content/Lock.php`, `src/Content/Version.php`

## Upgrade checklist

When updating Kirby, verify:

- `panel/src/panel/content.js` still exposes the same `request` contract.
- `panel/src/components/Views/ModelView.vue` still reads `props.versions` and
  `props.lock` the same way.
- `config/api/routes/changes.php` route order and patterns are unchanged.
- `src/Api/Api.php` and `src/Http/Router.php` still preserve nested route
  attributes and method matching used by proxy authorization.
- `src/Cms/ModelPermissions.php` still exposes `access`, `read` and `update`
  through `can()` with the current blueprint/role precedence.
- `src/Content/Lock.php` and `src/Content/Version.php` lock semantics are
  compatible with our `changes`-based drafts.
- `panel.view.open()`, `panel.act()` and the `popstate` listener still load URLs
  through `panel.open()`, and `panel.view.id` is still the ID of the current
  view's area.
- `panel.request()` still lets its options override the referrer.
- `FieldDialogController` and `FieldDrawerController` still accept a field and
  a path, and `ModelViewController::props()` still carries `tab` and `tabs` with
  their `link`.

---

Next: Continue with [Documentation](./documentation.md)
