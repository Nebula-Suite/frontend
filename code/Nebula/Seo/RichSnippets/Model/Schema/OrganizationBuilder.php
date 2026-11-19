<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Framework\DataObject\IdentityInterface;
use Nebula\Seo\RichSnippets\Api\LocationsInterface;
use Nebula\Seo\RichSnippets\Api\StoreDetailsInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\Location;
use Nebula\Seo\RichSnippets\Model\LocationData;
use Nebula\Seo\RichSnippets\Model\LogoUrl;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;

/**
 * Organization (or a LocalBusiness subtype) from the store details (Api\StoreDetailsInterface), per store
 * view. On a shop with Siteation StoreInfo this replaces its own `Store` block, which stays stripped on NFT.
 * The business's locations (Api\LocationsInterface) are listed under `location`, one LocalBusiness each.
 */
class OrganizationBuilder implements SchemaBuilderInterface, IdentityInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreIdentity $storeIdentity,
        private readonly StoreDetailsInterface $storeDetails,
        private readonly LogoUrl $logoUrl,
        private readonly LocationsInterface $locations
    ) {
    }

    /**
     * The page cache tag of the locations, also while there are none, so the first one saved reaches
     * the cached home page too.
     *
     * @return list<string>
     */
    public function getIdentities(): array
    {
        return [Location::CACHE_TAG];
    }

    public function build(): ?array
    {
        if (!$this->config->isOrganizationEnabled()) {
            return null;
        }

        $type = $this->config->getOrganizationType();
        $baseUrl = $this->storeIdentity->getBaseUrl();
        $node = [
            '@type' => $type,
            '@id' => $baseUrl . '#organization',
            'name' => $this->storeIdentity->getName(),
            'description' => $this->config->getOrganizationDescription(),
            'url' => $baseUrl,
            'logo' => $this->logoUrl->get(),
            'telephone' => $this->storeDetails->getTelephone(),
            'email' => $this->storeDetails->getEmail(),
            'address' => $this->address(),
            'contactPoint' => $this->contactPoints(),
            'location' => $this->locations($baseUrl),
        ];

        // openingHours is a LocalBusiness property; a plain Organization has none.
        if ($type !== 'Organization') {
            $node['openingHours'] = $this->storeDetails->getOpeningHours();
        }
        if ($this->config->includeSocials()) {
            $node['sameAs'] = $this->storeDetails->getSocialLinks();
        }

        return array_filter($node, static fn ($value): bool => $value !== '' && $value !== [] && $value !== null);
    }

    /**
     * One ContactPoint per configured row. A single area or language prints as text, more as a list.
     *
     * @return list<array<string, mixed>>
     */
    private function contactPoints(): array
    {
        $nodes = [];
        foreach ($this->config->getContactPoints() as $row) {
            $nodes[] = array_filter([
                '@type' => 'ContactPoint',
                'contactType' => $row['contact_type'],
                'telephone' => $row['telephone'],
                'email' => $row['email'],
                'areaServed' => self::oneOrMany($row['area_served']),
                'availableLanguage' => self::oneOrMany($row['available_language']),
            ], static fn ($value): bool => $value !== '' && $value !== []);
        }

        return $nodes;
    }

    /**
     * One LocalBusiness (or the chosen subtype) per location.
     *
     * @return list<array<string, mixed>>
     */
    private function locations(string $baseUrl): array
    {
        $nodes = [];
        foreach ($this->locations->getLocations() as $location) {
            $node = [
                '@type' => $location['business_type'] !== '' ? $location['business_type'] : 'LocalBusiness',
                '@id' => $baseUrl . '#location-' . $location['id'],
                'name' => $location['name'],
                'address' => array_filter([
                    '@type' => 'PostalAddress',
                    'streetAddress' => $location['street'],
                    'postalCode' => $location['postcode'],
                    'addressLocality' => $location['city'],
                    'addressRegion' => $location['region'],
                    'addressCountry' => $location['country_id'],
                ], static fn (string $value): bool => $value !== ''),
                'telephone' => $location['telephone'],
                'email' => $location['email'],
                'openingHoursSpecification' => self::openingHours($location['opening_hours']),
            ];
            if ($location['latitude'] !== null && $location['longitude'] !== null) {
                $node['geo'] = [
                    '@type' => 'GeoCoordinates',
                    'latitude' => $location['latitude'],
                    'longitude' => $location['longitude'],
                ];
            }
            $nodes[] = array_filter($node, static fn ($value): bool => $value !== '' && $value !== []);
        }

        return $nodes;
    }

    /**
     * One OpeningHoursSpecification per distinct opens/closes pair, listing the days that share it (a
     * single day prints as text). Closed days are left out, which schema.org reads as closed.
     *
     * @param array<string, array{opens: string, closes: string}> $hours
     * @return list<array<string, mixed>>
     */
    private static function openingHours(array $hours): array
    {
        $groups = [];
        foreach (LocationData::DAYS as $day => $dayName) {
            if (!isset($hours[$day])) {
                continue;
            }
            $key = $hours[$day]['opens'] . '-' . $hours[$day]['closes'];
            $groups[$key] ??= ['opens' => $hours[$day]['opens'], 'closes' => $hours[$day]['closes'], 'days' => []];
            $groups[$key]['days'][] = 'https://schema.org/' . $dayName;
        }

        $specifications = [];
        foreach ($groups as $group) {
            $specifications[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => self::oneOrMany($group['days']),
                'opens' => $group['opens'],
                'closes' => $group['closes'],
            ];
        }

        return $specifications;
    }

    /**
     * @param list<string> $items
     * @return string|list<string>
     */
    private static function oneOrMany(array $items): string|array
    {
        return count($items) === 1 ? $items[0] : $items;
    }

    /**
     * @return array<string, string>
     */
    private function address(): array
    {
        $address = $this->storeDetails->getAddress();

        return $address === [] ? [] : ['@type' => 'PostalAddress'] + $address;
    }
}
