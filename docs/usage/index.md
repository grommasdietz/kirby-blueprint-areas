# Usage

Kirby Blueprint Areas registers each area blueprint as a Panel area and stores values on the resolved model (site by default).

## Area blueprint

Define area blueprints like Kirby’s default site, page or file blueprints as YAML files in `site/blueprints/areas/*.yml`.

### Example

```yml
# site/blueprints/areas/settings.yml
title: Settings
icon: cog

tabs:
  general:
    label: General
    columns:
      - width: 1/1
        sections:
          settings:
            type: fields
            fields:
              settings_headline:
                label: Headline
                type: text
              settings_maintenance:
                label: Maintenance mode
                type: toggle
              settings_cdn:
                label: CDN base URL
                type: url
```

> [!NOTE]
> All native Kirby fields and core sections work in area blueprints. Custom sections work when they register a Panel component and expose API routes.

Plugins and themes can also supply areas. See [Plugin blueprints](./plugin-blueprints.md) for registration, project overrides and integration limits.

## Translating the area label

The Panel label (menu entry) and the view title are taken from the area blueprint’s `title`.

To translate it, either use a translation key:

```yml
# site/blueprints/areas/settings.yml
title: areas.settings
```

…and define the translations in your language files:

```php
// site/languages/en.php
return [
  // ...
  'translations' => [
    'areas.settings' => 'Settings',
  ],
];
```

Or provide per-locale values directly in the blueprint:

```yml
title:
  en: Settings
  de: Einstellungen
```

## Menu icon

The menu entry shows the blueprint's `icon`, including one from a blueprint it [extends](https://getkirby.com/docs/guide/blueprints/extending-blueprints). Without one, an area bound to a page by a [query](#query) shows the icon of that page's blueprint. Every other area shows `box`. The site's icon stays with Kirby's site area.

## Content languages

Area fields read and write the current content language of the resolved model.
The playground `translations` area demonstrates this with one text field that
contains different seeded values in English and German. Use the language switch
in the Panel header to compare them.

## Query

Add a `query` to bind an area to another model:

```yml
# site/blueprints/areas/home.yml
title: Home
icon: home
query: site.find("home")
```

The area then reads and writes values on the resolved model instead of the site. The query uses Kirby’s query language and must resolve to a `ModelWithContent`, or the Panel view returns an error. The menu entry stays available meanwhile, with the blueprint's own title and icon.

The query selects the model whose content the area edits, the way a page view edits its page. It does not list the model's children like the `parent` of a `pagelist` field. Add such a field to the area for that.

## Opening pages

By default, a page that an area links to, for example from a `pagelist` field, opens in its own view in Kirby's site area. Set `open` to keep the subpages of an area's page in the area:

```yml
# site/blueprints/areas/office.yml
title: Office
query: site.find("office")
open: area

fields:
  clients:
    type: pagelist
    parent: site.find("office/clients")
```

| Value    | Effect                                                                                                             |
| -------- | ------------------------------------------------------------------------------------------------------------------ |
| `view`   | Pages open in their own view in the site area. The default                                                         |
| `area`   | Subpages of the area's page open inside the area                                                                   |
| `drawer` | Fields that offer drawers open their pages in a drawer. Everything else opens inside the area, as with `area`      |

Inside the area, the area's menu entry stays active and the breadcrumb starts with the area, e.g. `Office / Clients / Acme` at `/panel/office/pages/office+clients+acme`. This applies to every subpage of the area's page and to the files of that page and its subpages, as long as the user navigates from within the area. Creating, renaming or deleting one of these pages stays in the area as well. The links keep pointing to the pages' own views, so a new tab or a shared link opens the page view as usual. The area's page itself keeps its own view, as the area may show only some of its fields.

Custom links work the same way, for example in the column of a table:

```yml
fields:
  clients:
    type: pagelist
    layout: table
    text: false
    columns:
      title:
        label: Client
        type: html
        value: "{< page.title.toLink(page.panel.url) >}"
```

`area` and `drawer` need an area bound to a page. In a site-backed area, every page belongs to the site area, so pages keep opening in their own view. `drawer` still applies to the area's list fields.

> [!NOTE]
> A page inside the area is Kirby's page view with the page's own blueprint, buttons, dialogs and permissions. Its dialogs, drawers and dropdowns belong to Kirby's site area, so the user's role needs `access.site` for page views inside the area as well.

### Drawers

`open` is also the default `open` prop of the area's fields that link to models: list fields such as `pagelist` and `filelist`, picker fields such as `pagepicker` and `filepicker`, and `buttons`. Kirby's own versions of these fields ignore it. A plugin that opens their models in drawers can read it, so `open: drawer` on the area applies to every such field that sets no `open` itself:

```yml
fields:
  clients:
    type: pagelist
  archive:
    type: pagelist
    # This list keeps opening pages, inside the area
    open: view
```

Fields that open drawers or dialogs reach them through the area, at `/panel/drawers/grommasdietz/blueprint-areas/blueprints/{area}/fields/{field}/…` and the matching `/panel/dialogs/…` route. Opening one needs read access to the area, submitting one needs update access.

## Access control

Restrict a single area via its blueprint:

```yml
title: Settings
icon: cog

options:
  access:
    *: false
    admin: true
```

> [!NOTE]
> `access` targets role ids (e.g. `admin`, `editor`) and can only further restrict access.

Or restrict a registered Panel area via Kirby's native `access` permissions in user role blueprints:

```yml
permissions:
  access:
    home: false
```

> [!NOTE]
> Each area blueprint is registered as a Panel area, so Kirby automatically accepts `permissions.access.<area-id>` for it. No additional permission registration is required. With [`panel.areaPrefix`](./architecture.md#routes-and-area-ids), the area ID includes the prefix.

To allow only some areas, deny all and list the ones a role keeps. The wildcard also covers Kirby's own areas, so list those the role needs too:

```yml
permissions:
  access:
    "*": false
    panel: true
    site: true
    account: true
    home: true
```

> [!WARNING]
> The `areas` permission category of earlier versions is deprecated. It still denies an area and reports a deprecation in debug mode. Version 5 removes it. Move each rule to `access`, such as `areas: { home: false }` to `access: { home: false }`. Since version 4, role rules only match the Panel area ID, so with `areaPrefix` an unprefixed ID no longer applies.

> [!IMPORTANT]
> Area access never overrides the resolved model permissions. Site-backed areas require `site.access`. Page-backed areas require both `pages.access` and `pages.read`. Saving, publishing, discarding and mutating field/section API routes additionally require the model's `update` permission. A role can therefore be read-only by allowing access/read while denying update. The Panel then hides save controls and disables field inputs.

## Sudo mode

With [Kirby Sudo](https://github.com/grommasdietz/kirby-sudo) installed, an area or single fields of it can stay locked until the signed-in user confirms it is them with a passkey, an authenticator code or their password. Without Kirby Sudo, Kirby ignores the `sudo` key.

| Value | Effect |
| --- | --- |
| `true` | Locked until the user unlocks. One unlock opens every place that sudo mode protects, until it times out |
| `strict` | Asks again on every visit, also in sudo mode, and locks again as soon as the user leaves the area |

### The whole area

Set `sudo` at the top of the area blueprint:

```yml
# site/blueprints/areas/settings.yml
title: Settings
sudo: true
```

While the area is locked, Kirby Sudo shows a locked view in its place, and the area's API routes answer `423`.

### Single fields

Set `sudo` on a field, like in a page or site blueprint:

```yml
# site/blueprints/areas/settings.yml
title: Settings

fields:
  company:
    type: text
  apiKey:
    type: text
    sudo: true
```

The area stays open, and each locked field shows a locked placeholder without its value. The header offers **Unlock**. Changes to other fields still save, while changes to a locked field and its field routes answer `423`. One strict field makes the whole area strict: the strict fields ask again on every visit, and the other protected fields open with sudo mode. Single fields need Kirby Sudo 1.1 or later.

> [!NOTE]
> The values stay on the model the area saves to, the site by default. Kirby's REST API returns them with the model's content, as it does for every field that Kirby Sudo protects. A field that also appears in the model's own blueprint needs `sudo` there too, so that the model's views hide it as well.

Kirby Sudo's `areas` option overrides the blueprint, for example to turn sudo mode off for one site. With [`panel.areaPrefix`](./architecture.md#routes-and-area-ids), the option uses the prefixed area ID.

## API payloads

Save and draft endpoints use an explicit values envelope:

```json
{
  "values": {
    "settings_headline": "Example"
  }
}
```

Legacy direct field maps remain enabled by default so existing integrations keep working. Set `api.legacyPayload` to `false` only after all callers use the envelope.

Field and section API proxies require read permission for `GET`/`HEAD` and update permission for mutating methods. A custom non-mutating `POST` route can opt into read authorization explicitly:

```php
[
  'pattern' => 'search',
  'method' => 'POST',
  'blueprintAreasAccess' => 'read',
  'action' => function () {
    // Return read-only data.
  },
]
```

Use this override only for routes that cannot change model or external state.

## Buttons

Customize the view header buttons via the `buttons` property:

```yml
# site/blueprints/areas/settings.yml
title: Settings
icon: cog

buttons:
  - preview
  - open

tabs:
  # ...
```

### Available buttons

| Name        | Description                              |
| ----------- | ---------------------------------------- |
| `languages` | Language switcher (multi-language sites) |
| `open`      | Open model URL in new tab                |
| `preview`   | Preview draft changes                    |
| `settings`  | Model settings dialog                    |
| `status`    | Page status (pages only)                 |
| `versions`  | Version history                          |

> [!NOTE]
> When no `buttons` are defined, only the language switcher appears on multi-language sites.

### Disabling buttons

Set `buttons` to `false` to hide all buttons:

```yml
buttons: false
```

## Options

Configure via `site/config/config.php`:

```php
return [
  'grommasdietz.blueprint-areas' => [
    'panel' => [
      // Show/hide all auto-registered menu entries
      'enabled'    => true,

      // Show a numeric badge instead of a dot on menu items
      'badgeCount' => false,

      // Optional Panel area ID/URL prefix; empty preserves existing URLs
      'areaPrefix' => '',
    ],

    // Override the blueprint directory
    'blueprints.root' => kirby()->root('blueprints') . '/areas',

    'api' => [
      // Accept direct field maps as well as the canonical values envelope
      'legacyPayload' => true,

      // Reject excessively nested value payloads
      'maxPayloadDepth' => 32,

      // Optional encoded payload limit in bytes
      'maxPayloadBytes' => null,
    ],
  ]
];
```

---

Next: Continue with [Architecture](./architecture.md)
