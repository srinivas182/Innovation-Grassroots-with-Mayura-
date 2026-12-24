/**
 * Issues 24 Dec: after a form is checked, bring the first field with a problem into view and put the cursor in it,
 * so a long form never fails without showing where. Runs after React has drawn the error messages.
 */
export function focusFirstError(root: ParentNode = document): void {
    window.requestAnimationFrame(() =>
        window.requestAnimationFrame(() => {
            const marks = Array.from(root.querySelectorAll<HTMLElement>('[aria-invalid="true"], [data-field-error]')).filter(
                (el) => el.offsetParent !== null,
            );
            marks.sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
            const first = marks[0] ?? root.querySelector<HTMLElement>('[role="alert"]');
            if (!first) return;
            const field = first.matches('input, select, textarea, button')
                ? first
                : first.parentElement?.querySelector<HTMLElement>('input:not([type="hidden"]):not([aria-hidden="true"]), select, textarea');
            const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            (field ?? first).scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
            field?.focus({ preventScroll: true });
        }),
    );
}
