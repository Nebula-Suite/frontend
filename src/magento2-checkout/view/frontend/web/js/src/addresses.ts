/**
 * The signed-in customer's address book at checkout: filling a form from a
 * saved address, and telling whether the form still holds that address.
 *
 * A form is described by a map from saved-address keys to the component's flat
 * property names, so the shipping and billing forms share one implementation.
 */

/** One address-book entry as Block\Checkout::getCustomerAddresses() emits it. */
export interface SavedAddress {
    id: string;
    label: string;
    firstname: string;
    lastname: string;
    company: string;
    street: string;
    city: string;
    postcode: string;
    region: string;
    region_id: string;
    country_id: string;
    telephone: string;
}

/** Saved-address key to component property. */
export type AddressFieldMap = Partial<Record<keyof SavedAddress, string>>;

export const SHIPPING_FIELDS: AddressFieldMap = {
    firstname: 'firstname',
    lastname: 'lastname',
    company: 'company',
    street: 'street',
    postcode: 'postcode',
    city: 'city',
    region: 'region',
    region_id: 'regionId',
    country_id: 'countryId',
    telephone: 'telephone',
};

/** The billing form has no company field. */
export const BILLING_FIELDS: AddressFieldMap = {
    firstname: 'billingFirstname',
    lastname: 'billingLastname',
    street: 'billingStreet',
    postcode: 'billingPostcode',
    city: 'billingCity',
    region: 'billingRegion',
    region_id: 'billingRegionId',
    country_id: 'billingCountryId',
    telephone: 'billingTelephone',
};

/**
 * Finds an address-book entry by id.
 *
 * @param {SavedAddress[]} addresses the address book
 * @param {string} id the entry's id; empty means a new address
 * @returns {SavedAddress|undefined} the entry, or undefined when there is none
 */
export function findAddress(addresses: SavedAddress[], id: string): SavedAddress | undefined {
    return id === '' ? undefined : addresses.find((a) => a.id === id);
}

/**
 * Writes a saved address into a form, or empties the form for a new address
 * (the country stays, it is the store's default or the last one chosen).
 *
 * @param {object} target the component
 * @param {AddressFieldMap} fields the form's field map
 * @param {SavedAddress|undefined} address the entry, undefined for a new address
 * @returns {void}
 */
export function fillAddress(target: object, fields: AddressFieldMap, address: SavedAddress | undefined): void {
    for (const [key, prop] of Object.entries(fields) as [keyof SavedAddress, string][]) {
        if (address) {
            (target as Record<string, unknown>)[prop] = address[key];
        } else if (key !== 'country_id') {
            (target as Record<string, unknown>)[prop] = '';
        }
    }
}

/**
 * Whether the form still holds the saved address unchanged. An edited form is
 * sent as a new address: sending the entry's id would make core replace the
 * edits with the stored address.
 *
 * @param {object} source the component
 * @param {AddressFieldMap} fields the form's field map
 * @param {SavedAddress|undefined} address the entry picked
 * @returns {boolean} true when every mapped field equals the entry's value
 */
export function formHoldsAddress(source: object, fields: AddressFieldMap, address: SavedAddress | undefined): boolean {
    if (!address) {
        return false;
    }
    return (Object.entries(fields) as [keyof SavedAddress, string][]).every(
        ([key, prop]) => String((source as Record<string, unknown>)[prop] ?? '').trim() === address[key].trim()
    );
}
