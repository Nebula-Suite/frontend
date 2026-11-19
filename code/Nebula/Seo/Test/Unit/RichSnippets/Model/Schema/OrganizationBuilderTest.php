<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use Nebula\Seo\RichSnippets\Api\LocationsInterface;
use Nebula\Seo\RichSnippets\Api\StoreDetailsInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\Location;
use Nebula\Seo\RichSnippets\Model\LogoUrl;
use Nebula\Seo\RichSnippets\Model\Schema\OrganizationBuilder;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;
use PHPUnit\Framework\TestCase;

class OrganizationBuilderTest extends TestCase
{
    public function testTwoContactPoints(): void
    {
        $node = $this->builder([
            [
                'contact_type' => 'customer service',
                'telephone' => '+31 10 123 45 67',
                'email' => '',
                'area_served' => ['NL', 'BE'],
                'available_language' => ['Dutch'],
            ],
            [
                'contact_type' => 'sales',
                'telephone' => '',
                'email' => 'sales@example.com',
                'area_served' => [],
                'available_language' => ['Dutch', 'English'],
            ],
        ])->build();

        self::assertSame([
            [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'telephone' => '+31 10 123 45 67',
                'areaServed' => ['NL', 'BE'],
                'availableLanguage' => 'Dutch',
            ],
            [
                '@type' => 'ContactPoint',
                'contactType' => 'sales',
                'email' => 'sales@example.com',
                'availableLanguage' => ['Dutch', 'English'],
            ],
        ], $node['contactPoint'] ?? null);
        self::assertSame('+31 10 000 00 00', $node['telephone']);
    }

    public function testNoContactPointsPrintsNone(): void
    {
        self::assertArrayNotHasKey('contactPoint', $this->builder([])->build() ?? []);
    }

    public function testNoLocationsPrintsNoLocationKey(): void
    {
        self::assertArrayNotHasKey('location', $this->builder([])->build() ?? []);
    }

    public function testLocationsWithGroupedHoursAndGeo(): void
    {
        $node = $this->builder([], [
            self::location(1, [
                'business_type' => 'HardwareStore',
                'latitude' => 52.0907374,
                'longitude' => 5.1214201,
                'opening_hours' => [
                    'Mo' => ['opens' => '08:00', 'closes' => '17:00'],
                    'Tu' => ['opens' => '08:00', 'closes' => '17:00'],
                    'We' => ['opens' => '08:00', 'closes' => '17:00'],
                    'Th' => ['opens' => '08:00', 'closes' => '17:00'],
                    'Fr' => ['opens' => '08:00', 'closes' => '16:00'],
                    'Sa' => ['opens' => '09:00', 'closes' => '12:00'],
                ],
            ]),
        ])->build();

        self::assertSame([
            [
                '@type' => 'HardwareStore',
                '@id' => 'https://example.test/#location-1',
                'name' => 'De Gouw Utrecht',
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => 'Industrieweg 1',
                    'postalCode' => '3542 AD',
                    'addressLocality' => 'Utrecht',
                    'addressCountry' => 'NL',
                ],
                'telephone' => '+31 30 123 45 67',
                'openingHoursSpecification' => [
                    [
                        '@type' => 'OpeningHoursSpecification',
                        'dayOfWeek' => [
                            'https://schema.org/Monday',
                            'https://schema.org/Tuesday',
                            'https://schema.org/Wednesday',
                            'https://schema.org/Thursday',
                        ],
                        'opens' => '08:00',
                        'closes' => '17:00',
                    ],
                    [
                        '@type' => 'OpeningHoursSpecification',
                        'dayOfWeek' => 'https://schema.org/Friday',
                        'opens' => '08:00',
                        'closes' => '16:00',
                    ],
                    [
                        '@type' => 'OpeningHoursSpecification',
                        'dayOfWeek' => 'https://schema.org/Saturday',
                        'opens' => '09:00',
                        'closes' => '12:00',
                    ],
                ],
                'geo' => [
                    '@type' => 'GeoCoordinates',
                    'latitude' => 52.0907374,
                    'longitude' => 5.1214201,
                ],
            ],
        ], $node['location'] ?? null);
    }

    public function testLocationWithoutBothCoordinatesOrHoursHasNoGeoAndNoHours(): void
    {
        $node = $this->builder([], [
            self::location(2, ['latitude' => 52.1, 'longitude' => null, 'email' => 'utrecht@example.com']),
        ])->build();

        $location = $node['location'][0] ?? [];
        self::assertSame('LocalBusiness', $location['@type'] ?? null);
        self::assertSame('https://example.test/#location-2', $location['@id'] ?? null);
        self::assertSame('utrecht@example.com', $location['email'] ?? null);
        self::assertArrayNotHasKey('geo', $location);
        self::assertArrayNotHasKey('openingHoursSpecification', $location);
    }

    public function testTheLocationsCacheTagIsAnIdentityEvenWithoutLocations(): void
    {
        self::assertSame([Location::CACHE_TAG], $this->builder([])->getIdentities());
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function location(int $id, array $values): array
    {
        return $values + [
            'id' => $id,
            'name' => 'De Gouw Utrecht',
            'business_type' => '',
            'street' => 'Industrieweg 1',
            'postcode' => '3542 AD',
            'city' => 'Utrecht',
            'region' => '',
            'country_id' => 'NL',
            'telephone' => '+31 30 123 45 67',
            'email' => '',
            'latitude' => null,
            'longitude' => null,
            'opening_hours' => [],
        ];
    }

    /**
     * @param list<array<string, mixed>> $contactPoints
     * @param list<array<string, mixed>> $locations
     */
    private function builder(array $contactPoints, array $locations = []): OrganizationBuilder
    {
        $config = $this->createStub(Config::class);
        $config->method('isOrganizationEnabled')->willReturn(true);
        $config->method('getOrganizationType')->willReturn('Organization');
        $config->method('getOrganizationDescription')->willReturn('');
        $config->method('includeSocials')->willReturn(false);
        $config->method('getContactPoints')->willReturn($contactPoints);

        $identity = $this->createStub(StoreIdentity::class);
        $identity->method('getName')->willReturn('Garnica');
        $identity->method('getBaseUrl')->willReturn('https://example.test/');

        $details = $this->createStub(StoreDetailsInterface::class);
        $details->method('getTelephone')->willReturn('+31 10 000 00 00');
        $details->method('getEmail')->willReturn('');
        $details->method('getAddress')->willReturn([]);

        $logo = $this->createStub(LogoUrl::class);
        $logo->method('get')->willReturn('');

        $locationsSource = $this->createStub(LocationsInterface::class);
        $locationsSource->method('getLocations')->willReturn($locations);

        return new OrganizationBuilder($config, $identity, $details, $logo, $locationsSource);
    }
}
