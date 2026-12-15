const MOLLIE_METHOD_PREFIX = 'mollie_methods_';

/**
 * Whether a payment method code belongs to mollie/magento2.
 *
 * @param method payment method code
 * @returns true for a mollie_methods_* code
 */
export function isMollieMethod(method: string): boolean {
    return method.startsWith(MOLLIE_METHOD_PREFIX);
}

/**
 * Asks Mollie to create the payment token for the current cart. Mollie moves the
 * cart's tokens onto the order when it is placed, which is what lets the
 * redirect resolver find one; without this call the shopper skips the hosted page.
 *
 * @param method selected payment method code
 * @param guestCartId masked cart id of a guest cart, empty when signed in
 * @param fetcher fetch implementation, injectable for tests
 * @returns once the token exists, or at once when the method is not Mollie's
 * @throws when Mollie answers with an error status
 */
export async function requestMolliePaymentToken(
    method: string,
    guestCartId: string,
    fetcher: typeof fetch = fetch
): Promise<void> {
    if (!isMollieMethod(method)) {
        return;
    }
    const path = guestCartId
        ? `/rest/V1/guest-carts/${encodeURIComponent(guestCartId)}/mollie/payment-token`
        : '/rest/V1/carts/mine/mollie/payment-token';
    const res = await fetcher(path, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    });
    if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
    }
}
