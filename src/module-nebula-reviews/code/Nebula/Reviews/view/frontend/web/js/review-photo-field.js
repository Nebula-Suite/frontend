/**
 * Checks the photo count and size in the browser before the review is sent, so the customer keeps
 * what they typed. The server checks again, and alone judges the file type.
 */
(() => {
    /** @type {HTMLInputElement|null} */
    const input = document.querySelector('input[data-nebula-review-photo-input]');
    if (!input) {
        return;
    }

    const maxCount = Number(input.dataset.maxCount) || 0;
    const maxBytes = Number(input.dataset.maxBytes) || 0;

    /**
     * @returns {string} the first problem, empty when the selection may be sent
     */
    const problem = () => {
        const files = Array.from(input.files || []);
        if (maxCount > 0 && files.length > maxCount) {
            return input.dataset.tooMany || '';
        }
        const big = maxBytes > 0 ? files.find((file) => file.size > maxBytes) : undefined;

        return big ? (input.dataset.tooBig || '').replace('%1', big.name) : '';
    };

    input.addEventListener('change', () => {
        input.setCustomValidity(problem());
        input.reportValidity();
    });
})();
