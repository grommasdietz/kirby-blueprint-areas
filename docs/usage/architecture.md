# Architecture

Kirby Blueprint Areas uses the same blueprint shape as core views. This page explains how values are stored and how drafts, locks, and badges behave.

> [!IMPORTANT]
> Kirby 6 uses fields throughout its form layouts. Custom sections must be ported to native display fields and register their Panel components and field API routes.

## Kirby 6 layouts

Kirby's blueprint converter accepts native Kirby 5 `sections` layouts and unwraps `type: fields` containers. New layouts can declare `fields` directly. Custom section types need their own Kirby 6 display-field port.

Display fields and stored fields share one namespace in each blueprint. Give a pages list a distinct key such as `sitePages` when a relationship field already uses `pages`. Changing a display-field key does not rename stored content.

The area renders native model forms and proxies field API requests within its declared model and field scope. Legacy `/sections/{name}` endpoints remain aliases for the corresponding native field. Wrapper section names no longer identify fields. Read-only lists keep their entries and links while hiding creation, selection, sorting and item action controls. Mutating requests remain protected on the server.

## Storage

Values are stored on the resolved model using the field keys. Unpublished changes are stored on the model’s `changes` version (like drafts in Kirby’s Panel).

Draft and publish operations only merge the submitted, editable fields from the current area. Discard removes all fields declared by that area from the model’s `changes` version. In every case, unrelated latest content and unrelated pending changes on the same model remain untouched.

> [!IMPORTANT]
> If two areas point to the same model and reuse the same field keys, they will read and write the same values.

## Routes and area IDs

By default, the blueprint filename becomes the logical area ID and Panel URL segment. Existing filenames, role permissions, URLs and bookmarks therefore remain unchanged.

The plugin registers its areas during `system.loadPlugins:after`, once Kirby has applied the plugins' declared extensions. It skips IDs that collide with Kirby core areas or another registered Panel area. See [Plugin blueprints](./plugin-blueprints.md) for supported sources and project overrides. Installations with many custom areas can opt into a stable prefix to avoid such collisions:

```php
'grommasdietz.blueprint-areas' => [
  'panel' => [
    'areaPrefix' => 'blueprint-areas-',
  ],
],
```

A blueprint named `settings.yml` then keeps the logical API ID `settings`, while its Panel area ID and URL become `blueprint-areas-settings`. Role rules use the Panel area ID, such as `permissions.access.blueprint-areas-settings`.

### Page views inside an area

An area with [`open: area`](./index.md#opening-pages) adds two views below its own ID:

- `/panel/{area}/pages/{page}` for the subpages of the area's page
- `/panel/{area}/pages/{page}/files/{file}` for the files of the area's page and its subpages.

Both are Kirby's own page and file views. Only the breadcrumb, the tab links and the previous and next links point into the area. Content, dialogs, drawers and dropdowns keep the page's own API and Panel routes. A page or file outside the area's page redirects to its own view.

The Panel keeps linking pages to their own views. A small Panel adapter moves navigation into the area while the current view belongs to it. It covers every URL that the Panel opens, including the redirects of Kirby's dialogs, and links with the absolute URL of a page or file view, which Kirby leaves to the browser. Links that a field handles itself, links with a `target` and clicks with a modifier key stay as they are. Kirby's preview has no area, so the adapter remembers the area a preview was opened from in the session storage of the tab and sends the back button there, keeping the query of its address. It reads the areas' page scopes once per signed-in user from `GET grommasdietz/blueprint-areas/blueprints`, whose entries carry `link`, `open` and `scope`.

Area names are resolved from the discovered YAML-file allowlist. Request parameters cannot be converted directly into arbitrary filesystem paths.

## Authorization

All plugin API routes require Kirby authentication. Each view and read endpoint additionally requires:

- the registered Panel area permission
- the area blueprint's `options.access` rule
- the resolved model's `access` permission
- the resolved page's `read` permission for page-backed areas.

Writes and mutating field/section proxy routes additionally require the model's `update` permission. Areas without update permission render without save controls and with disabled field inputs. Proxy routes are matched before dispatch. Unsupported paths and methods are rejected rather than forwarded blindly.

Field dialogs and drawers, such as the create dialog of a `pagelist` field, use the area's Panel routes, at `/panel/dialogs/grommasdietz/blueprint-areas/blueprints/{area}/fields/{field}/…` and the matching `/panel/drawers/…` route. They have the same checks as the field API: read access to open them, update access to submit them. Page and file views inside an area need read access to the area, the page's own permissions and access to Kirby's site area, whose routes serve the page's dialogs, drawers and dropdowns.

With Kirby Sudo installed, an area that `sudo` at the top of its blueprint [protects](./index.md#sudo-mode) checks `Sudo::ensure()` with the Panel area ID in every route, including its field and section proxies, and answers `423` until the user unlocks. An area with protected fields is declared in Kirby Sudo's `values` mode. Its view leaves the values of locked fields out, and its save, draft and field routes refuse locked fields. The list of areas and the change counts carry no values and stay open.

## Request data

Mutation endpoints accept `{ "values": { ... } }`. Values are constrained to field names declared by the resolved area blueprint before they reach Kirby's form and model update APIs. Legacy direct field maps remain available by default for compatibility and can be disabled with `api.legacyPayload`.

## Drafts and locks

Areas share the same `changes` version and content lock as the resolved model. If the model is locked (for example by another user editing it), the area will reflect that lock as well.

## Badges

Badges are rendered on each area’s menu entry when unpublished changes exist on any field used by the area. They remain visible across reloads and can reflect changes made from other views/areas that write to the same model.

Badge summaries load after sign-in. The login page does not request protected changes data. Signing in initializes the badges without requiring a page reload.

---

Next: Continue with [Contributions](../contributions/index.md)
