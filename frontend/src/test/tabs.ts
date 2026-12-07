/** Pestañas cuyo `aria-controls` apunta a un elemento que no está en el documento. */
export function tabsWithoutPanel(tabs: HTMLElement[]): HTMLElement[] {
  return tabs.filter((tab) => document.getElementById(tab.getAttribute('aria-controls') ?? '') === null)
}
