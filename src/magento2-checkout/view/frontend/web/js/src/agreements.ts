/**
 * Moves each agreement's merchant HTML out of its inert <template>. Set through innerHTML, so a
 * <script> in it does not run.
 *
 * @param root The checkout element.
 */
export function mountAgreementHtml(root: Element): void {
    root.querySelectorAll('[data-agreement-html]').forEach((el) => {
        const template = el.querySelector('template');
        if (template) {
            el.innerHTML = template.innerHTML;
        }
    });
}
