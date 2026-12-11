/**
 * Keeps the subpages of an area's page inside the area.
 *
 * Kirby links every page to its own view, `/pages/{id}`, which belongs to
 * the site area. Areas with `open: area` or `open: drawer` also serve these
 * views below their own path, `/{area}/pages/{id}`. While the current view
 * belongs to such an area, this adapter moves navigation to a subpage of
 * the area's page, or to a file of that page or a subpage, into the area.
 *
 * The links themselves keep pointing to Kirby's views, so a new tab or a
 * copied link opens the page in its own view, as everywhere in the Panel.
 */
const LIST_ENDPOINT = "grommasdietz/blueprint-areas/blueprints";
const PAGE_PATH = /^pages\/([^/?#]+)((?:\/files\/[^/?#]+)?)\/?$/;

const requests = new WeakMap();

/**
 * Areas that open subpages of their page inside the area, by Panel ID
 */
function scopedAreas(panel) {
  const user = panel.user?.id;

  if (!user) return Promise.resolve(new Map());

  const cached = requests.get(panel);
  if (cached?.user === user) return cached.request;

  const request = panel.api
    .get(LIST_ENDPOINT, undefined, { silent: true })
    .then((areas) => {
      const scoped = new Map();

      for (const area of Array.isArray(areas) ? areas : []) {
        if (area?.link && area?.scope) scoped.set(area.link, area);
      }

      return scoped;
    })
    .catch(() => {
      // Retry with the next navigation instead of caching the failure.
      requests.delete(panel);
      return new Map();
    });

  requests.set(panel, { user, request });
  return request;
}

function panelBase() {
  const base = new URL(
    document.querySelector("base")?.href ?? window.location.origin,
  );
  base.pathname = base.pathname.replace(/\/?$/, "/");
  return base;
}

/**
 * Resolves a Panel link like Kirby does: relative paths start at the Panel
 */
function toUrl(url, base) {
  if (url instanceof URL) return new URL(url);

  const value = String(url);
  if (/^https?:\/\//.test(value)) return new URL(value);

  return new URL(value.replace(/^\//, ""), base);
}

/**
 * The area path of a link to a subpage of the scope, or to a file of the
 * scope or one of its subpages. `null` for every other link.
 */
export function areaPath(path, area) {
  const match = PAGE_PATH.exec(path);
  if (!match) return null;

  const [, segment, files] = match;
  const id = decodeURIComponent(segment).replaceAll("+", "/");
  const below = id.startsWith(area.scope + "/");
  const ownFile = id === area.scope && files !== "";

  if (!below && !ownFile) return null;

  return `${area.link}/pages/${segment}${files}`;
}

async function rewrite(panel, url) {
  const area = panel.view?.id;
  if (!area || url === undefined || url === null) return url;

  const base = panelBase();
  const target = toUrl(url, base);

  const isPanelUrl =
    target.origin === base.origin &&
    target.pathname.startsWith(base.pathname);

  if (!isPanelUrl) return url;

  const path = target.pathname.slice(base.pathname.length);
  if (!PAGE_PATH.test(path)) return url;

  const scoped = (await scopedAreas(panel)).get(area);
  const moved = scoped ? areaPath(path, scoped) : null;
  if (!moved) return url;

  target.pathname = base.pathname + moved;
  return target;
}

export function installAreaNavigation(panel) {
  const view = panel?.view;

  if (!view || view.__gdAreasNavigation || typeof view.load !== "function") {
    return;
  }

  // `view.open()` and `$go()` load URLs through `view.load()`
  const load = view.load;
  view.__gdAreasNavigation = true;
  view.load = async function (url, options) {
    return load.call(this, await rewrite(panel, url), options);
  };
}
