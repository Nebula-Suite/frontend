/**
 * Native checkout Alpine component.
 *
 * Owns the reactive checkout state: the shipping address, the estimated
 * shipping rates, the chosen method, payment method, billing and the step the
 * shopper is on. Talks to the same-origin nft/checkout/* JSON controllers
 * (form_key + checkout session, no REST token), which wrap Magento's native
 * checkout service contracts.
 *
 * Address fields are flat top-level properties (not a nested object): the
 * @alpinejs/csp evaluator binds x-model reliably to a plain member, not to a
 * nested path.
 */
import { BILLING_FIELDS, SHIPPING_FIELDS, fillAddress, findAddress, formHoldsAddress } from '../addresses';
import type { SavedAddress } from '../addresses';
import { readConfig } from '../config';
import { requestMolliePaymentToken } from '../mollie';
import { getToken } from '../recaptcha';
import { mountAgreementHtml } from '../agreements';
import { keptRegionId, regionComplete, regionField, regionPayload } from '../regions';
import type { CountryRegions, RegionConfig, RegionOption } from '../regions';

const formKey = (): string => (document.cookie.match(/form_key=([^;]+)/) || [])[1] || '';

interface Rate {
    code: string;
    carrier_code: string;
    method_code: string;
    carrier_title: string;
    method_title: string;
    amount: number;
    amount_label: string;
}

interface PaymentMethod {
    code: string;
    title: string;
}

type Totals = Record<string, string | null>;

interface CheckoutConfig {
    loggedIn?: boolean;
    /** Masked cart id for the guest REST routes; empty when signed in. */
    guestCartId?: string;
    /** Nothing to ship (virtual/downloadable only): the first step takes billing details, no rates. */
    isVirtual?: boolean;
    defaultCountry?: string;
    /** reCAPTCHA v3 site key for the place_order form; empty when disabled. */
    recaptchaSiteKey?: string;
    requiredAgreements?: string[];
    /** Logged-in customer's saved address, billing for a virtual quote (country pre-guarded server-side). */
    prefill?: Partial<Record<string, string>>;
    /** A coupon already on the quote (e.g. applied on the cart page). */
    appliedCoupon?: string;
    /** Region list and requirement per country (Directory::getRegions()). */
    regions?: RegionConfig;
    /** The signed-in customer's address book, entries in disallowed countries left out. */
    addresses?: SavedAddress[];
    defaultShippingAddressId?: string;
    defaultBillingAddressId?: string;
}

export interface CheckoutComponent {
    step: 'shipping' | 'payment' | 'review';
    loggedIn: boolean;
    _guestCartId: string;
    isVirtual: boolean;
    email: string;
    firstname: string;
    lastname: string;
    company: string;
    street: string;
    postcode: string;
    city: string;
    region: string;
    regionId: string;
    countryId: string;
    telephone: string;
    rates: Rate[];
    selectedRate: string;
    paymentMethods: PaymentMethod[];
    paymentMethod: string;
    poNumber: string;
    billingSame: boolean;
    billingFirstname: string;
    billingLastname: string;
    billingStreet: string;
    billingPostcode: string;
    billingCity: string;
    billingRegion: string;
    billingRegionId: string;
    billingCountryId: string;
    billingTelephone: string;
    /** Address-book entry picked for the first step; empty for a new address. */
    shippingAddressId: string;
    billingAddressId: string;
    saveInAddressBook: boolean;
    billingSaveInAddressBook: boolean;
    _addresses: SavedAddress[];
    onShippingAddressPick(): void;
    onBillingAddressPick(): void;
    /** The picked entry is still in the form unedited, so it is sent by id. */
    readonly shippingAddressIsSaved: boolean;
    readonly billingAddressIsSaved: boolean;
    totals: Totals;
    couponCode: string;
    appliedCoupon: string;
    couponError: string;
    applyingCoupon: boolean;
    loadingRates: boolean;
    savingShipping: boolean;
    placingOrder: boolean;
    ratesRequested: boolean;
    error: string;
    init(): void;
    onAddressChange(): void;
    estimateRates(): Promise<void>;
    saveShipping(): Promise<void>;
    editDelivery(): void;
    placeOrder(): Promise<void>;
    /** Ids of the ticked terms and conditions. */
    acceptedAgreements: string[];
    /** A required box still not ticked after the shopper tried to order. */
    isAgreementMissing(id: string): boolean;
    _requiredAgreements: string[];
    _agreementsChecked: boolean;
    applyCoupon(): Promise<void>;
    removeCoupon(): Promise<void>;
    readonly canEstimate: boolean;
    readonly canContinue: boolean;
    /** The shipping country's region list; empty for a free-text region. */
    readonly regionOptions: RegionOption[];
    readonly hasRegionList: boolean;
    readonly regionRequired: boolean;
    readonly billingRegionOptions: RegionOption[];
    readonly billingHasRegionList: boolean;
    readonly billingRegionRequired: boolean;
    readonly shippingRegionField: CountryRegions;
    readonly billingRegionField: CountryRegions;
    _regions: RegionConfig;
    onBillingCountryChange(): void;
    readonly canPlaceOrder: boolean;
    /** Chosen shipping method as "Method · €x.xx" for the collapsed delivery summary. */
    readonly selectedRateLabel: string;
    /** One-line recap of the completed delivery step (email · address · method). */
    readonly deliverySummary: string;
}

/** Thrown when the checkout session is gone (a login/redirect or non-JSON reply). */
class SessionLostError extends Error {}

async function post(url: string, data: Record<string, string | string[]>): Promise<any> {
    const body = new URLSearchParams({ form_key: formKey() });
    for (const [name, value] of Object.entries(data)) {
        for (const item of [value].flat()) {
            body.append(name, item);
        }
    }
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
        credentials: 'same-origin',
        body,
    });
    if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
    }
    // A redirected or non-JSON response means the session bounced us (expired
    // session, login wall) — recover by sending the shopper back to the cart.
    const contentType = res.headers.get('content-type') || '';
    if (res.redirected || !contentType.includes('json')) {
        throw new SessionLostError();
    }
    return res.json();
}

/** The cart/session is gone: leave the checkout for the cart page. */
function bounceToCart(): void {
    window.location.assign('/checkout/cart');
}

export default function checkout(): CheckoutComponent {
    return {
        step: 'shipping',
        loggedIn: false,
        isVirtual: false,
        email: '',
        firstname: '',
        lastname: '',
        company: '',
        street: '',
        postcode: '',
        city: '',
        region: '',
        regionId: '',
        countryId: '',
        telephone: '',
        rates: [],
        selectedRate: '',
        paymentMethods: [],
        paymentMethod: '',
        poNumber: '',
        billingSame: true,
        billingFirstname: '',
        billingLastname: '',
        billingStreet: '',
        billingPostcode: '',
        billingCity: '',
        billingRegion: '',
        billingRegionId: '',
        billingCountryId: '',
        billingTelephone: '',
        shippingAddressId: '',
        billingAddressId: '',
        saveInAddressBook: false,
        billingSaveInAddressBook: false,
        _addresses: [] as SavedAddress[],
        couponCode: '',
        appliedCoupon: '',
        couponError: '',
        applyingCoupon: false,
        totals: {},
        loadingRates: false,
        savingShipping: false,
        placingOrder: false,
        ratesRequested: false,
        error: '',
        _debounce: 0 as unknown as ReturnType<typeof setTimeout>,
        acceptedAgreements: [] as string[],
        _requiredAgreements: [] as string[],
        _agreementsChecked: false,
        _recaptchaSiteKey: '',
        _guestCartId: '',
        _regions: {} as RegionConfig,

        init() {
            // Signal a successful boot for the framework-free watchdog (watchdog.js).
            window.__nftCheckoutBooted = true;
            const cfg = readConfig<CheckoutConfig>(this.$el, {});
            this.loggedIn = !!cfg.loggedIn;
            this._guestCartId = cfg.guestCartId || '';
            this.isVirtual = !!cfg.isVirtual;
            this.countryId = cfg.defaultCountry || '';
            this.billingCountryId = cfg.defaultCountry || '';
            this._recaptchaSiteKey = cfg.recaptchaSiteKey || '';
            this._requiredAgreements = cfg.requiredAgreements || [];
            mountAgreementHtml(this.$el);
            this.appliedCoupon = cfg.appliedCoupon || '';
            this._regions = cfg.regions || {};
            this._addresses = Array.isArray(cfg.addresses) ? cfg.addresses : [];

            // Prefill the shipping form from the logged-in customer's saved address.
            const p = cfg.prefill;
            if (p) {
                for (const key of ['firstname', 'lastname', 'company', 'street', 'postcode', 'city', 'region', 'telephone'] as const) {
                    if (p[key]) {
                        (this as Record<string, unknown>)[key] = p[key];
                    }
                }
                if (p.country_id) {
                    this.countryId = p.country_id;
                }
                this.regionId = keptRegionId(this.shippingRegionField, p.region_id || '');
            }

            // Preselect the default entries of the address book, as core checkout does. A virtual
            // quote's first step takes billing details, so it starts from the default billing one.
            const firstStepDefault = this.isVirtual ? cfg.defaultBillingAddressId : cfg.defaultShippingAddressId;
            const shippingDefault = findAddress(this._addresses, firstStepDefault || '');
            if (shippingDefault) {
                this.shippingAddressId = shippingDefault.id;
                fillAddress(this, SHIPPING_FIELDS, shippingDefault);
            }
            const billingDefault = findAddress(this._addresses, cfg.defaultBillingAddressId || '');
            if (billingDefault) {
                this.billingAddressId = billingDefault.id;
                fillAddress(this, BILLING_FIELDS, billingDefault);
            }

            if (p || shippingDefault) {
                // Estimate straight away when we have enough to.
                if (!this.isVirtual && this.canEstimate) {
                    void this.estimateRates();
                }
            }

            // Mobile: collapse the order-summary disclosure to save vertical space
            // (Shopify UX). It ships open (no-JS fallback / desktop); we only collapse
            // on small viewports. Progressive enhancement.
            try {
                if (window.matchMedia('(max-width: 1023px)').matches) {
                    (this as any).$el.querySelector('.c-summary-disclosure')?.removeAttribute('open');
                }
            } catch {
                /* best-effort */
            }
        },

        get canEstimate() {
            return this.countryId !== '' && this.postcode.trim() !== '';
        },

        get selectedRateLabel() {
            const r = this.rates.find((x) => x.code === this.selectedRate);
            return r ? `${r.method_title} · ${r.amount_label}` : '';
        },

        get deliverySummary() {
            const parts: string[] = [];
            if (this.email) parts.push(this.email);
            const addr = [this.street, this.postcode, this.city].filter(Boolean).join(', ');
            if (addr) parts.push(addr);
            if (this.selectedRateLabel) parts.push(this.selectedRateLabel);
            return parts.join('  ·  ');
        },

        get canContinue() {
            return (
                (this.isVirtual || this.selectedRate !== '') &&
                !!this.firstname.trim() &&
                !!this.lastname.trim() &&
                !!this.street.trim() &&
                !!this.city.trim() &&
                !!this.telephone.trim() &&
                regionComplete(this.shippingRegionField, this.regionId, this.region) &&
                (this.loggedIn || !!this.email.trim())
            );
        },

        onShippingAddressPick() {
            fillAddress(this, SHIPPING_FIELDS, findAddress(this._addresses, this.shippingAddressId));
            this.onAddressChange();
        },

        onBillingAddressPick() {
            fillAddress(this, BILLING_FIELDS, findAddress(this._addresses, this.billingAddressId));
            this.onBillingCountryChange();
        },

        get shippingAddressIsSaved() {
            return formHoldsAddress(this, SHIPPING_FIELDS, findAddress(this._addresses, this.shippingAddressId));
        },

        get billingAddressIsSaved() {
            return formHoldsAddress(this, BILLING_FIELDS, findAddress(this._addresses, this.billingAddressId));
        },

        onBillingCountryChange() {
            this.billingRegionId = keptRegionId(this.billingRegionField, this.billingRegionId);
        },

        onAddressChange() {
            this.regionId = keptRegionId(this.shippingRegionField, this.regionId);
            clearTimeout(this._debounce);
            if (this.isVirtual) {
                return;
            }
            if (!this.canEstimate) {
                this.rates = [];
                this.selectedRate = '';
                return;
            }
            this._debounce = setTimeout(() => void this.estimateRates(), 400);
        },

        get shippingRegionField() {
            return regionField(this._regions, this.countryId);
        },

        get billingRegionField() {
            return regionField(this._regions, this.billingCountryId);
        },

        get regionOptions() {
            return this.shippingRegionField.regions;
        },

        get hasRegionList() {
            return this.shippingRegionField.regions.length > 0;
        },

        get regionRequired() {
            return this.shippingRegionField.required;
        },

        get billingRegionOptions() {
            return this.billingRegionField.regions;
        },

        get billingHasRegionList() {
            return this.billingRegionField.regions.length > 0;
        },

        get billingRegionRequired() {
            return this.billingRegionField.required;
        },

        async estimateRates() {
            this.loadingRates = true;
            this.error = '';
            try {
                const data = await post('/nft/checkout/estimateShipping', {
                    country_id: this.countryId,
                    postcode: this.postcode,
                    city: this.city,
                    ...regionPayload(this.shippingRegionField, this.regionId, this.region),
                });
                this.rates = Array.isArray(data.rates) ? data.rates : [];
                this.ratesRequested = true;
                // Drop a stale selection; auto-select when only one rate.
                if (!this.rates.some((r) => r.code === this.selectedRate)) {
                    this.selectedRate = this.rates.length === 1 ? this.rates[0].code : '';
                }
                if (data.error) {
                    this.error = data.error;
                }
            } catch {
                this.rates = [];
                this.error = 'We could not estimate shipping for that address.';
            } finally {
                this.loadingRates = false;
            }
        },

        // Save the first step: address + shipping method, or for a virtual quote
        // the billing address alone (it has nothing to ship, as in Luma).
        async saveShipping() {
            const rate = this.rates.find((r) => r.code === this.selectedRate);
            if ((!this.isVirtual && !rate) || !this.canContinue) {
                return;
            }
            this.savingShipping = true;
            this.error = '';
            try {
                const address = {
                    firstname: this.firstname,
                    lastname: this.lastname,
                    company: this.company,
                    street: this.street,
                    postcode: this.postcode,
                    city: this.city,
                    ...regionPayload(this.shippingRegionField, this.regionId, this.region),
                    country_id: this.countryId,
                    telephone: this.telephone,
                    email: this.email,
                    customer_address_id: this.shippingAddressIsSaved ? this.shippingAddressId : '',
                    save_in_address_book: this.loggedIn && !this.shippingAddressIsSaved && this.saveInAddressBook ? '1' : '0',
                };
                const data = rate
                    ? await post('/nft/checkout/shippingInformation', {
                          ...address,
                          carrier_code: rate.carrier_code,
                          method_code: rate.method_code,
                      })
                    : await post('/nft/checkout/billingInformation', address);
                if (!data.success) {
                    if (data.cart_empty) {
                        bounceToCart();
                        return;
                    }
                    this.error = data.error || 'We could not save your details.';
                    return;
                }
                this.paymentMethods = Array.isArray(data.payment_methods) ? data.payment_methods : [];
                if (this.paymentMethods.length === 0) {
                    this.error = 'No payment methods are available for this order.';
                    return;
                }
                // Auto-select when there is exactly one payment method.
                if (this.paymentMethods.length === 1) {
                    this.paymentMethod = this.paymentMethods[0].code;
                }
                this.totals = data.totals || {};
                this.step = 'payment';
                this.focusRef('paymentHeading');
            } catch (e) {
                if (e instanceof SessionLostError) {
                    bounceToCart();
                    return;
                }
                this.error = 'We could not save your details.';
            } finally {
                this.savingShipping = false;
            }
        },

        // Re-open the collapsed delivery step to edit it.
        editDelivery() {
            this.step = 'shipping';
            this.focusRef('deliveryHeading');
        },

        // Move focus once the DOM has updated, to a newly active step's heading or to the
        // field that needs attention (a11y). Best-effort.
        focusRef(ref: string) {
            (this as any).$nextTick?.(() => {
                try {
                    ((this as any).$refs?.[ref] as HTMLElement | undefined)?.focus();
                } catch {
                    /* focus is best-effort */
                }
            });
        },

        get canPlaceOrder() {
            if (this.paymentMethod === '') {
                return false;
            }
            if (this.billingSame) {
                return true;
            }
            return (
                !!this.billingFirstname.trim() &&
                !!this.billingLastname.trim() &&
                !!this.billingStreet.trim() &&
                !!this.billingCity.trim() &&
                !!this.billingPostcode.trim() &&
                !!this.billingTelephone.trim() &&
                regionComplete(this.billingRegionField, this.billingRegionId, this.billingRegion)
            );
        },

        isAgreementMissing(id: string) {
            return this._agreementsChecked && !this.acceptedAgreements.includes(id);
        },

        async placeOrder() {
            if (!this.canPlaceOrder) {
                return;
            }
            this._agreementsChecked = true;
            const missing = this._requiredAgreements.find((id) => this.isAgreementMissing(id));
            if (missing) {
                this.error = '';
                this.focusRef(`agreement-${missing}`);
                return;
            }
            this.placingOrder = true;
            this.error = '';
            try {
                // reCAPTCHA v3: mint a fresh token for place_order when enabled.
                // Race a timeout so a slow/blocked api.js fails gracefully rather
                // than leaving the Place Order button spinning forever.
                let recaptchaToken = '';
                if (this._recaptchaSiteKey) {
                    try {
                        recaptchaToken = await Promise.race([
                            getToken(this._recaptchaSiteKey, 'place_order'),
                            new Promise<string>((_, reject) => setTimeout(() => reject(new Error('timeout')), 15000)),
                        ]);
                    } catch {
                        this.error = 'Could not verify reCAPTCHA. Please try again.';
                        return;
                    }
                }
                await requestMolliePaymentToken(this.paymentMethod, this._guestCartId);
                const data = await post('/nft/checkout/paymentInformation', {
                    method: this.paymentMethod,
                    po_number: this.poNumber,
                    'agreement_ids[]': this.acceptedAgreements,
                    'g-recaptcha-response': recaptchaToken,
                    billing_same: this.billingSame ? '1' : '0',
                    billing_firstname: this.billingFirstname,
                    billing_lastname: this.billingLastname,
                    billing_street: this.billingStreet,
                    billing_postcode: this.billingPostcode,
                    billing_city: this.billingCity,
                    billing_region: regionPayload(this.billingRegionField, this.billingRegionId, this.billingRegion).region,
                    billing_region_id: regionPayload(this.billingRegionField, this.billingRegionId, this.billingRegion).region_id,
                    billing_country_id: this.billingCountryId,
                    billing_telephone: this.billingTelephone,
                    billing_customer_address_id: this.billingAddressIsSaved ? this.billingAddressId : '',
                    billing_save_in_address_book:
                        this.loggedIn && !this.billingAddressIsSaved && this.billingSaveInAddressBook ? '1' : '0',
                });
                if (!data.success) {
                    if (data.cart_empty) {
                        bounceToCart();
                        return;
                    }
                    this.error = data.error || 'We could not place your order.';
                    return;
                }
                // Success: hand off to the resolved redirect (gateway page for a
                // redirect PSP, else the native success page).
                window.location.assign(data.redirect_url || '/checkout/onepage/success');
            } catch (e) {
                if (e instanceof SessionLostError) {
                    bounceToCart();
                    return;
                }
                this.error = 'We could not place your order.';
            } finally {
                this.placingOrder = false;
            }
        },

        async applyCoupon() {
            const code = this.couponCode.trim();
            if (code === '' || this.applyingCoupon) {
                return;
            }
            await this.postCoupon({ coupon_code: code, remove: '0' });
        },

        async removeCoupon() {
            if (this.applyingCoupon) {
                return;
            }
            await this.postCoupon({ remove: '1' });
        },

        async postCoupon(payload: Record<string, string>) {
            this.applyingCoupon = true;
            this.couponError = '';
            try {
                const data = await post('/nft/checkout/coupon', payload);
                if (!data.success) {
                    if (data.cart_empty) {
                        bounceToCart();
                        return;
                    }
                    this.couponError = data.error || 'We could not apply that discount code.';
                    return;
                }
                this.appliedCoupon = data.applied_code || '';
                this.couponCode = '';
                this.totals = data.totals || this.totals;
            } catch (e) {
                if (e instanceof SessionLostError) {
                    bounceToCart();
                    return;
                }
                this.couponError = 'We could not apply that discount code.';
            } finally {
                this.applyingCoupon = false;
            }
        },
    } as CheckoutComponent & {
        _debounce: ReturnType<typeof setTimeout>;
        _recaptchaSiteKey: string;
        postCoupon(payload: Record<string, string>): Promise<void>;
        focusRef(ref: string): void;
    };
}
