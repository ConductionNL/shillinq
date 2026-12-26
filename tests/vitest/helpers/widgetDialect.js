/**
 * Readers for a manifest page's widgets in the canonical widget dialect:
 * `page.widgets[]`, each with its own `widgetKey`, `slot`, grid cell
 * (`gridX`, `gridY`, `gridWidth`, `gridHeight`) and `props`; sidebar tabs
 * are the widgets whose `slot` is `sidebar`, grouped by `tabGroup`.
 *
 * `src/manifest.json` is canonical. The fragments in `src/manifest.d/` are
 * not converted yet and still use the legacy dialect (`config.widgets`,
 * `config.layout`, `config.sidebarProps.tabs`), so every reader here also
 * accepts a legacy page and returns the same canonical shape for it.
 */

function legacyBody (page) {
	const cells = new Map((page?.config?.layout ?? []).map((cell) => [cell.widgetId, cell]))
	return (page?.config?.widgets ?? []).map((w) => {
		const { id, type, content, ...props } = w
		const cell = cells.get(id) ?? {}
		return {
			id,
			widgetKey: type,
			slot: 'body',
			gridX: cell.gridX,
			gridY: cell.gridY,
			gridWidth: cell.gridWidth,
			gridHeight: cell.gridHeight,
			props: { ...props, ...(content === undefined ? {} : { content }) },
		}
	})
}

function legacySidebar (page) {
  return (page?.config?.sidebarProps?.tabs ?? []).flatMap(
	(tab) => (tab.widgets ?? []).map(({ type, ...rest }) => ({
		widgetKey: type,
		slot: 'sidebar',
		tabGroup: tab.id,
		props: rest,
	})),
)
}

/**
 * The widgets a page declares in its body.
 *
 * @param {object} page The manifest page.
 * @return {Array<object>} The body widgets.
 */
export function bodyWidgets (page) {
  return page?.widgets
	? page.widgets.filter((w) => w.slot !== 'sidebar')
	: legacyBody(page)
}

/**
 * The widgets a page declares in one sidebar tab.
 *
 * @param {object} page The manifest page.
 * @param {string} [tabGroup] The tab id; omit for every sidebar widget.
 * @return {Array<object>} The sidebar widgets.
 */
export function sidebarWidgets (page, tabGroup) {
  return (page?.widgets
	? page.widgets.filter((w) => w.slot === 'sidebar')
	: legacySidebar(page))
	.filter((w) => tabGroup === undefined || w.tabGroup === tabGroup)
}

/**
 * A widget's content block (what the widget renders from).
 *
 * @param {object} widget The widget.
 * @return {object} Its `props.content`, or an empty object.
 */
export const contentOf = (widget) => widget?.props?.content ?? {}
