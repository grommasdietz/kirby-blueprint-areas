import { expect, type Page, test } from "@playwright/test";
import { URLS } from "./utils/constants";
import { loginToPanel } from "./utils/panel";

// The playground's Home area sets `open: area` and lists its subpage
// `home/welcome` in the Notes tab. The Journal area extends the page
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

  test("sends the area's own page to its page view", async ({ page }) => {
    await loginToPanel(page);
    await page.goto(`${URLS.PANEL}/home/pages/home`);

    await expect(page).toHaveURL(/\/panel\/pages\/home$/);
    await expect(page.locator(".k-page-view")).toBeVisible({
      timeout: 15_000,
    });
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
