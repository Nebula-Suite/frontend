import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import checkout from '../src/components/checkout';

/** A component on the payment step, ready to order apart from the terms. */
function payable(required: string[]) {
    const component = checkout();
    const focused: string[] = [];
    const refs = Object.fromEntries(
        required.map((id) => [`agreement-${id}`, { focus: () => focused.push(id) }]),
    );
    Object.assign(component, {
        paymentMethod: 'checkmo',
        _requiredAgreements: required,
        $refs: refs,
        $nextTick: (callback: () => void) => callback(),
    });
    return { component, focused };
}

describe('terms and conditions on place order', () => {
    const fetcher = vi.fn();
    const assign = vi.fn();

    beforeEach(() => {
        fetcher.mockReset().mockResolvedValue({
            ok: true,
            redirected: false,
            headers: { get: () => 'application/json' },
            json: async () => ({ success: true, redirect_url: '/done' }),
        });
        assign.mockReset();
        vi.stubGlobal('fetch', fetcher);
        vi.stubGlobal('document', { cookie: '', querySelector: () => null });
        vi.stubGlobal('window', { location: { assign } });
    });

    afterEach(() => vi.unstubAllGlobals());

    it('sends no order and focuses the first box that is not ticked', async () => {
        const { component, focused } = payable(['3', '7', '9']);
        component.acceptedAgreements = ['3'];

        await component.placeOrder();

        expect(fetcher).not.toHaveBeenCalled();
        expect(focused).toEqual(['7']);
        expect(component.isAgreementMissing('3')).toBe(false);
        expect(component.isAgreementMissing('7')).toBe(true);
        expect(component.isAgreementMissing('9')).toBe(true);
    });

    it('shows no error before the first attempt and clears it once the box is ticked', async () => {
        const { component } = payable(['3']);
        expect(component.isAgreementMissing('3')).toBe(false);

        await component.placeOrder();
        expect(component.isAgreementMissing('3')).toBe(true);

        component.acceptedAgreements = ['3'];
        expect(component.isAgreementMissing('3')).toBe(false);
    });

    it('sends every accepted id', async () => {
        const { component } = payable(['3', '7']);
        component.acceptedAgreements = ['3', '7'];

        await component.placeOrder();

        const body = fetcher.mock.calls[0][1].body as URLSearchParams;
        expect(body.getAll('agreement_ids[]')).toEqual(['3', '7']);
        expect(assign).toHaveBeenCalledWith('/done');
    });

    it('orders as before when the store has no terms', async () => {
        const { component } = payable([]);

        await component.placeOrder();

        const body = fetcher.mock.calls[0][1].body as URLSearchParams;
        expect(body.has('agreement_ids[]')).toBe(false);
        expect(assign).toHaveBeenCalledWith('/done');
    });
});
