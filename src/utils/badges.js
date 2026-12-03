export { refreshMenu as refreshBadges } from "../shared/menuRefresh.js";

export function updateMenuBadgeLocal(panel, menuId, count, showCount) {
  const badge =
    count > 0
      ? {
          text: showCount ? String(count) : "",
          theme: showCount ? "notice" : "orange",
        }
      : null;

  panel.menu.items = panel.menu.items.map((item) =>
    item?.props?.id === menuId
      ? { ...item, props: { ...item.props, badge } }
      : item,
  );
}
