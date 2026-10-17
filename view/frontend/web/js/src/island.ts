/**
 * Reads one of the two JSON payloads the template puts inside the consent root. They live in
 * inert `<script type="application/json">` blocks; the old `data-config` / `data-tags` attributes
 * stay readable for one release, for themes that override `consent.phtml`.
 */
export type IslandName = 'config' | 'tags';

/** The root element that carries the payload, or null when neither form is present. */
export function islandRoot(name: IslandName, root: ParentNode = document): HTMLElement | null {
    return root.querySelector<HTMLElement>(
        `.nebula-cookie-consent:has([data-nebula-consent-${name}]), .nebula-cookie-consent[data-${name}]`,
    );
}

/** The raw JSON text of the payload, or an empty string when absent. */
export function islandText(name: IslandName, root: ParentNode = document): string {
    const el = islandRoot(name, root);
    if (!el) {
        return '';
    }
    return el.querySelector(`script[data-nebula-consent-${name}]`)?.textContent || el.dataset[name] || '';
}
