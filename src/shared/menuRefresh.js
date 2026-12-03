// Apply Kirby's menu state without reopening the current view.
const requests = new WeakMap();

export async function refreshMenu(panel, area) {
  if (!panel.user?.id || !panel.view.path) return;

  requests.get(panel)?.abort();
  const controller = new AbortController();
  requests.set(panel, controller);
  const timestamp = panel.view.timestamp;
  try {
    const { menu } = await panel.get(panel.view.url(), {
      headers: { "X-Panel-Only": "menu" },
      signal: controller.signal,
    });
    if (
      controller.signal.aborted ||
      panel.view.timestamp !== timestamp ||
      !Array.isArray(menu)
    )
      return;

    if (!area) {
      panel.menu.items = menu;
      return;
    }

    const entry = menu.find((item) => item?.props?.id === area);
    if (entry)
      panel.menu.items = panel.menu.items.map((item) =>
        item?.props?.id === area ? entry : item,
      );
  } catch {
    // Navigation or the next refresh will retry optional menu metadata.
  } finally {
    if (requests.get(panel) === controller) requests.delete(panel);
  }
}
