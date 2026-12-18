import { expect, type Page, test } from "@playwright/test";
import { URLS } from "./utils/constants";
import { loginToPanel } from "./utils/panel";

// The playground's Home area sets `open: area` and lists its subpage
// `home/welcome` in the Notes tab. Its Links tab links to the same page with
// absolute Panel URLs, as `page.panel.url` returns them. The Journal area extends the page
// blueprint `pages/journal`, sets `open: drawer` and lists its subpage
// `journal/first-entry`.

function menuEntry(page: Page, name: string) {
  return page
    .getByRole("navigation", { name: "Menu" })
    .getByRole("link", { name, exact: true });
}

function breadcrumb(page: Page) {
  return page.locator(".k-breadcrumb");
}

async function openLinks(page: Page) {
  await loginToPanel(page);
  await page.goto(`${URLS.PANEL}/home?tab=links`);
  await expect(page.locator(".k-areas-view")).toBeVisible({
    timeout: 15_000,
  });
  // Lost when the browser loads the Panel again instead of routing
  await page.evaluate(() => document.body.setAttribute("data-routed", ""));
}

type PreviewWindow = Window & {
  panel: { view: { open: (url: string) => unknown } };
};

type PanelWindow = Window & {
  panel: { dialog: { open: (path: string, options: object) => unknown } };
};

async function openDialog(page: Page, path: string, query = {}) {
  await page.evaluate(
    ([path, query]) =>
      (window as unknown as PanelWindow).panel.dialog.open(path, { query }),
    [path, query] as const,
  );
  await expect(page.getByRole("dialog")).toBeVisible();
}

async function submitDialog(page: Page) {
  await page.getByRole("dialog").locator("button[type=submit]").click();
}

test.describe("open: area", () => {
  test("opens subpages inside the area", async ({ page }) => {
    const pageErrors: string[] = [];
    page.on("pageerror", (error) => pageErrors.push(error.message));

    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/home?tab=notes`);
    await expect(page.locator(".k-areas-view")).toBeVisible({
      timeout: 15_000,
    });

    // The list keeps Kirby's own link, so a new tab opens the page view.
    const entry = page
      .locator(".k-field-name-notes")
      .getByRole("link", { name: "Welcome" });
    await expect(entry).toHaveAttribute(
      "href",
      /\/panel\/pages\/home\+welcome$/,
    );

    await entry.click();

    await expect(page).toHaveURL(/\/panel\/home\/pages\/home\+welcome$/);
    await expect(page.locator(".k-page-view")).toBeVisible();
    await expect(page.locator(".k-field-name-text textarea")).toHaveValue(
      "A subpage of Home. The Home area opens it inside the area.",
    );

    await expect(menuEntry(page, "Home")).toHaveAttribute(
      "aria-current",
      "true",
    );
    await expect(menuEntry(page, "Kirby Playground")).not.toHaveAttribute(
      "aria-current",
      "true",
    );

    const crumbs = breadcrumb(page).getByRole("link");
    await expect(crumbs).toHaveText(["Home", "Welcome"]);

    await crumbs.first().click();
    await expect(page).toHaveURL(/\/panel\/home$/);
    await expect(page.locator(".k-areas-view")).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test("keeps the page view outside the area", async ({ page }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/pages/home+welcome`);

    await expect(page.locator(".k-page-view")).toBeVisible({
      timeout: 15_000,
    });
    await expect(breadcrumb(page).getByRole("link")).toHaveText([
      "Kirby Playground",
      "Home",
      "Welcome",
    ]);

    // Without an area view, page links keep opening Kirby's page views.
    await breadcrumb(page).getByRole("link", { name: "Home" }).click();
    await expect(page).toHaveURL(/\/panel\/pages\/home$/);
  });

  test("areas without open keep Kirby's navigation", async ({ page }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/fields?tab=sections`);
    await expect(page.locator(".k-areas-view")).toBeVisible({
      timeout: 15_000,
    });

    await page
      .locator(".k-field-name-sitepages")
      .getByRole("link", { name: "Home", exact: true })
      .click();

    await expect(page).toHaveURL(/\/panel\/pages\/home$/);
    await expect(menuEntry(page, "Kirby Playground")).toHaveAttribute(
      "aria-current",
      "true",
    );
  });

  test("closes a preview into the area it was opened from", async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on("pageerror", (error) => pageErrors.push(error.message));

    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/home/pages/home+welcome`);
    await expect(page.locator(".k-page-view")).toBeVisible({
      timeout: 15_000,
    });

    await page.locator(".k-preview-view-button").click();
    await expect(page).toHaveURL(/\/panel\/pages\/home\+welcome\/preview\//);
    await expect(page.locator(".k-preview-view")).toBeVisible();

    const back = page.locator(".k-preview-view-header .k-button").first();
    await back.click();
    await expect(page).toHaveURL(/\/panel\/home\/pages\/home\+welcome$/);
    await expect(menuEntry(page, "Home")).toHaveAttribute(
      "aria-current",
      "true",
    );

    // Another page of the area, as the page tree of the preview opens it
    await page.locator(".k-preview-view-button").click();
    await expect(page.locator(".k-preview-view")).toBeVisible();
    await page.evaluate(() =>
      (window as unknown as PreviewWindow).panel.view.open(
        "pages/home/preview/form",
      ),
    );
    await expect(page).toHaveURL(/\/panel\/pages\/home\/preview\/form$/);
    await back.click();
    await expect(page).toHaveURL(/\/panel\/home$/);
    await expect(page.locator(".k-areas-view")).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test("closes a preview from the site area into the site area", async ({
    page,
  }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/pages/home+welcome`);
    await expect(page.locator(".k-page-view")).toBeVisible({
      timeout: 15_000,
    });

    await page.locator(".k-preview-view-button").click();
    await expect(page.locator(".k-preview-view")).toBeVisible();
    await page.locator(".k-preview-view-header .k-button").first().click();
    await expect(page).toHaveURL(/\/panel\/pages\/home\+welcome$/);
  });

  test("sends the area's own page to its page view", async ({ page }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/home/pages/home`);

    await expect(page).toHaveURL(/\/panel\/pages\/home$/);
    await expect(page.locator(".k-page-view")).toBeVisible({
      timeout: 15_000,
    });
  });
});

test.describe("links with an absolute URL", () => {
  for (const [name, selector] of [
    ["html column", ".k-field-name-notestable .k-html-field-preview a"],
    ["url column", ".k-field-name-notestable .k-url-field-preview a"],
    ["button", ".k-field-name-notesbuttons a:has-text('Welcome')"],
  ]) {
    test(`opens a subpage from a ${name} inside the area`, async ({ page }) => {
      await openLinks(page);

      const link = page.locator(selector);
      await expect(link).toHaveAttribute(
        "href",
        /^http.*\/panel\/pages\/home\+welcome$/,
      );
      await link.click();

      await expect(page).toHaveURL(/\/panel\/home\/pages\/home\+welcome$/);
      await expect(page.locator(".k-page-view")).toBeVisible();
      await expect(page.locator("body")).toHaveAttribute("data-routed", "");
      await expect(menuEntry(page, "Home")).toHaveAttribute(
        "aria-current",
        "true",
      );

      await page.goBack();
      await expect(page).toHaveURL(/\/panel\/home\?tab=links$/);
    });
  }

  test("opens other pages in their own view", async ({ page }) => {
    await openLinks(page);
    await page
      .locator(".k-field-name-notesbuttons")
      .getByRole("link", { name: "First entry" })
      .click();

    await expect(page).toHaveURL(/\/panel\/pages\/journal\+first-entry$/);
    await expect(menuEntry(page, "Kirby Playground")).toHaveAttribute(
      "aria-current",
      "true",
    );
  });

  test("opens a new tab at the page's own view", async ({ page, context }) => {
    await openLinks(page);

    const tab = context.waitForEvent("page");
    await page
      .locator(".k-field-name-notestable .k-html-field-preview a")
      .click({ modifiers: ["ControlOrMeta"] });

    await expect(await tab).toHaveURL(/\/panel\/pages\/home\+welcome$/);
    await expect(page).toHaveURL(/\/panel\/home\?tab=links$/);
  });

  test("leaves a click to a field that handles it", async ({ page }) => {
    await openLinks(page);

    // Like a list field that opens its pages in a drawer
    await page.locator(".k-field-name-notestable").evaluate((field) => {
      field.addEventListener(
        "click",
        (event) => {
          event.preventDefault();
          event.stopPropagation();
          field.setAttribute("data-handled", "");
        },
        true,
      );
    });
    await page
      .locator(".k-field-name-notestable .k-html-field-preview a")
      .click();

    await expect(page.locator(".k-field-name-notestable")).toHaveAttribute(
      "data-handled",
      "",
    );
    await page.waitForLoadState("networkidle");
    await expect(page).toHaveURL(/\/panel\/home\?tab=links$/);
  });
});

test.describe("redirects", () => {
  test("stay inside the area after creating, renaming and deleting a page", async ({
    page,
  }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/home?tab=notes`);

    await page
      .locator(".k-field-name-notes")
      .getByRole("button", { name: "Add" })
      .first()
      .click();
    await page
      .getByRole("dialog")
      .locator("input[name=title]")
      .fill("Temporary note");
    await submitDialog(page);
    await expect(page).toHaveURL(
      /\/panel\/home\/pages\/home\+temporary-note$/,
    );

    await openDialog(page, "pages/home+temporary-note/changeTitle", {
      select: "slug",
    });
    await page.getByRole("dialog").locator("input[name=slug]").fill("renamed");
    await submitDialog(page);
    await expect(page).toHaveURL(/\/panel\/home\/pages\/home\+renamed$/);

    // The area stands for its page, which is the parent of the deleted one.
    await openDialog(page, "pages/home+renamed/delete");
    await submitDialog(page);
    await expect(page).toHaveURL(/\/panel\/home$/);
    await expect(page.locator(".k-areas-view")).toBeVisible();
  });

  test("the back button returns to a page's own view", async ({ page }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/pages/home+welcome`);
    await expect(page.locator(".k-page-view")).toBeVisible({
      timeout: 15_000,
    });

    await menuEntry(page, "Home").click();
    await expect(page.locator(".k-areas-view")).toBeVisible();

    await page.goBack();
    await expect(page.locator(".k-page-view")).toBeVisible();
    await expect(page).toHaveURL(/\/panel\/pages\/home\+welcome$/);
  });
});

test.describe("menu entry", () => {
  test("takes title and icon from the extended page blueprint", async ({
    page,
  }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/journal`);
    await expect(page.locator(".k-areas-view")).toBeVisible({
      timeout: 15_000,
    });

    const entry = menuEntry(page, "Journal");
    await expect(entry).toHaveAttribute("aria-current", "true");
    await expect(entry.locator(".k-icon")).toHaveAttribute(
      "data-type",
      "book",
    );
  });
});

test.describe("open: drawer", () => {
  test("opens subpages inside the area without drawer fields", async ({
    page,
  }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/journal`);
    await expect(page.locator(".k-areas-view")).toBeVisible({
      timeout: 15_000,
    });

    // Kirby's own `pagelist` ignores `open`, so `drawer` acts as `area`.
    await page
      .locator(".k-field-name-entries")
      .getByRole("link", { name: "First entry" })
      .click();

    await expect(page).toHaveURL(
      /\/panel\/journal\/pages\/journal\+first-entry$/,
    );
    await expect(page.locator(".k-page-view")).toBeVisible();
    await expect(breadcrumb(page).getByRole("link")).toHaveText([
      "Journal",
      "First entry",
    ]);
    await expect(menuEntry(page, "Journal")).toHaveAttribute(
      "aria-current",
      "true",
    );
  });
});
