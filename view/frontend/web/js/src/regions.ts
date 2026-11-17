/**
 * The region (state / province) field of a checkout address, per country.
 *
 * The server sends `Directory::getRegions()`: for each country with a region list or a required
 * region, whether it is required and the list. A country with a list takes a select and posts the
 * chosen id; any other country takes free text. Magento refuses an order to a list country with no
 * region id ("regionId is required"), so the id is what matters there.
 */

export interface RegionOption {
    id: string;
    name: string;
}

export interface CountryRegions {
    required: boolean;
    regions: RegionOption[];
}

export type RegionConfig = Record<string, CountryRegions>;

/**
 * @param {RegionConfig} config regions per country, from the page config
 * @param {string} countryId the address's country
 * @returns {CountryRegions} the country's region field; optional free text when it has none
 */
export function regionField(config: RegionConfig, countryId: string): CountryRegions {
    return config[countryId] || { required: false, regions: [] };
}

/**
 * @param {CountryRegions} field the country's region field
 * @param {string} regionId the chosen id, for a country with a list
 * @param {string} regionText the typed region, for a country without one
 * @returns {{region_id: string, region: string}} what the address controllers take
 */
export function regionPayload(field: CountryRegions, regionId: string, regionText: string): { region_id: string; region: string } {
    if (field.regions.length) {
        const chosen = field.regions.find((r) => r.id === regionId);
        return chosen ? { region_id: chosen.id, region: chosen.name } : { region_id: '', region: '' };
    }
    return { region_id: '', region: regionText.trim() };
}

/**
 * @param {CountryRegions} field the country's region field
 * @param {string} regionId the chosen id, for a country with a list
 * @param {string} regionText the typed region, for a country without one
 * @returns {boolean} whether the region is filled in as far as the country requires
 */
export function regionComplete(field: CountryRegions, regionId: string, regionText: string): boolean {
    if (!field.required) {
        return true;
    }
    const payload = regionPayload(field, regionId, regionText);
    return field.regions.length ? payload.region_id !== '' : payload.region !== '';
}

/**
 * The region id to keep when the country changes: a saved or chosen id that the new country's
 * list does not hold would post a region from another country.
 *
 * @param {CountryRegions} field the new country's region field
 * @param {string} regionId the id chosen so far
 * @returns {string} the id, or '' when the new country does not have it
 */
export function keptRegionId(field: CountryRegions, regionId: string): string {
    return field.regions.some((r) => r.id === regionId) ? regionId : '';
}
