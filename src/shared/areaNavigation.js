/**
 * Keeps the subpages of an area's page inside the area.
 *
 * Kirby links every page to its own view, `/pages/{id}`, which belongs to
 * the site area. Areas with `open: area` or `open: drawer` also serve these
 * views below their own path, `/{area}/pages/{id}`. While the current view
 * belongs to such an area, this adapter moves navigation to a subpage of
 * the area's page, or to a file of that page or a subpage, into the area:
 *
 * - links, search results and redirects, as Kirby loads all of them
 *   through `panel.open()`
 * - links with an absolute URL, such as `page.panel.url` in a table column,
 *   which Kirby leaves to the browser
 * - the redirect after deleting or renaming the page or file of the view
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
 * Resolves a Panel link like Kirby does: relative paths start at the Panel.
 * `null` for everything that is no URL of this Panel.
 */
function panelUrl(url) {
  if (typeof url !== "string" && url instanceof URL === false) return null;

  const base = panelBase();
  const value = String(url);
  let target;

  try {
    target = /^https?:\/\//.test(value)
      ? new URL(value)
      : new URL(value.replace(/^\//, ""), base);
  } catch {
    return null;
  }

  if (
    target.origin !== base.origin ||
    !target.pathname.startsWith(base.pathname)
  ) {
    return null;
  }

  return { base, target, path: target.pathname.slice(base.pathname.length) };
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

/**
 * The path of the current page or file view outside the area, e.g.
 * `pages/office+clients+acme` for `office/pages/office+clients+acme`.
 * `null` for every view that is not a page or file view inside an area.
 */
export function nativePath(view) {
  const path = String(view?.path ?? "").replace(/^\/+/, "");
  const prefix = `${view?.id}/`;
  const native = path.startsWith(prefix) ? path.slice(prefix.length) : "";

  return PAGE_PATH.test(native) ? native : null;
}

/**
 * Moves the URL of a page or file view into the current area
 */
async function intoArea(panel, url) {
  const link = panelUrl(url);
  if (!link || !PAGE_PATH.test(link.path)) return url;

  // The back button opens the location the browser already shows.
  if (link.target.href === window.location.href) return url;

  const area = (await scopedAreas(panel)).get(panel.view?.id);
  const moved = area ? areaPath(link.path, area) : null;
  if (!moved) return url;

  link.target.pathname = link.base.pathname + moved;
  return link.target;
}

/**
 * Kirby redirects to the parent after deleting the page or file of a view.
 * The area stands for its own page, so it takes the place of that page.
 */
async function redirectIntoArea(panel, redirect) {
  const link = panelUrl(redirect);
  if (!link || !PAGE_PATH.test(link.path)) return redirect;

  const area = (await scopedAreas(panel)).get(panel.view?.id);
  const scope = area ? `pages/${area.scope.replaceAll("/", "+")}` : null;

  return link.path === scope ? `/${area.link}` : redirect;
}

/**
 * Follows links with the absolute URL of a page or file view like Kirby's
 * own links, which are relative. The browser would reload the Panel at that
 * URL and leave the area.
 */
function followPageLink(panel, event) {
  const link = event.currentTarget;

  if (
    event.defaultPrevented ||
    event.button !== 0 ||
    event.altKey ||
    event.ctrlKey ||
    event.metaKey ||
    event.shiftKey ||
    link.isContentEditable ||
    link.hasAttribute("download") ||
    (link.target && link.target !== "_self")
  ) {
    return;
  }

  const inArea =
    panel.view.component === "k-areas-view" || nativePath(panel.view) !== null;

  if (!inArea || !PAGE_PATH.test(panelUrl(link.href)?.path ?? "")) return;

  event.preventDefault();
  panel.view.open(link.href);
}

export function installAreaNavigation(panel) {
  if (
    !panel?.view ||
    panel.__gdAreasNavigation ||
    typeof panel.open !== "function"
  ) {
    return;
  }

  panel.__gdAreasNavigation = true;

  const { act, open, request } = panel;

  panel.open = async function (url, options) {
    return open.call(this, await intoArea(panel, url), options);
  };

  if (typeof act === "function") {
    panel.act = async function (response) {
      if (!response?.redirect) return act.call(this, response);

      const redirect = await redirectIntoArea(panel, response.redirect);
      return act.call(this, { ...response, redirect });
    };
  }

  // Kirby's dialogs compare the referrer with the page's own view to decide
  // whether to redirect after deleting or renaming the page or file.
  if (typeof request === "function") {
    panel.request = function (url, options) {
      const referrer = nativePath(panel.view);
      return request.call(
        this,
        url,
        referrer ? { referrer, ...options } : options,
      );
    };
  }

  const onLinkClick = (event) => followPageLink(panel, event);

  // Table cells stop the click at the link, so it never reaches the document.
  // Listening on the link itself also lets its own listeners run first, and
  // leaves the click to a field that handles it, e.g. to open a drawer.
  document.addEventListener(
    "click",
    (event) => {
      event.target
        ?.closest?.("a[href]")
        ?.addEventListener("click", onLinkClick, { once: true });
    },
    true,
  );
}
