import { describe, expect, it, vi } from 'vitest';
import { isMollieMethod, requestMolliePaymentToken } from '../src/mollie';

const ok = () => vi.fn().mockResolvedValue({ ok: true, status: 200 });

describe('requestMolliePaymentToken', () => {
    it('requests the customer route for a signed-in shopper', async () => {
        const fetcher = ok();
        await requestMolliePaymentToken('mollie_methods_ideal', '', fetcher);
        expect(fetcher).toHaveBeenCalledOnce();
        expect(fetcher.mock.calls[0][0]).toBe('/rest/V1/carts/mine/mollie/payment-token');
    });

    it('requests the guest route with the masked cart id', async () => {
        const fetcher = ok();
        await requestMolliePaymentToken('mollie_methods_creditcard', 'abc123', fetcher);
        expect(fetcher.mock.calls[0][0]).toBe('/rest/V1/guest-carts/abc123/mollie/payment-token');
    });

    it('leaves other payment methods alone', async () => {
        const fetcher = ok();
        await requestMolliePaymentToken('checkmo', 'abc123', fetcher);
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('rejects when Mollie answers with an error status', async () => {
        const fetcher = vi.fn().mockResolvedValue({ ok: false, status: 500 });
        await expect(requestMolliePaymentToken('mollie_methods_ideal', '', fetcher)).rejects.toThrow('HTTP 500');
    });
});

describe('isMollieMethod', () => {
    it('matches only mollie_methods_ codes', () => {
        expect(isMollieMethod('mollie_methods_ideal')).toBe(true);
        expect(isMollieMethod('mollie')).toBe(false);
        expect(isMollieMethod('')).toBe(false);
    });
});
