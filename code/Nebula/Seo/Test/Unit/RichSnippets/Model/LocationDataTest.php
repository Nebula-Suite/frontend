<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Nebula\Seo\RichSnippets\Model\LocationData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LocationDataTest extends TestCase
{
    public function testValidateCleansAValidLocation(): void
    {
        [$row, $errors] = LocationData::validate(self::post([
            'name' => ' <b>De Gouw</b>   Utrecht ',
            'business_type' => 'LocalBusiness',
            'country_id' => 'nl',
            'latitude' => '52,0907374',
            'longitude' => '5.12142019',
            'store_ids' => ['2', '1', '2'],
            'hours_mo_opens' => '08:00',
            'hours_mo_closes' => '17:00',
            'hours_sa_opens' => '09:00',
            'hours_sa_closes' => '12:30',
        ]));

        self::assertSame([], $errors);
        self::assertSame('De Gouw Utrecht', $row['name']);
        self::assertSame('', $row['business_type']);
        self::assertSame('NL', $row['country_id']);
        self::assertSame(52.0907374, $row['latitude']);
        self::assertSame(5.1214202, $row['longitude']);
        self::assertSame([1, 2], $row['store_ids']);
        self::assertSame(1, $row['is_active']);
        self::assertSame(
            ['Mo' => ['opens' => '08:00', 'closes' => '17:00'], 'Sa' => ['opens' => '09:00', 'closes' => '12:30']],
            json_decode((string) $row['opening_hours'], true)
        );
    }

    public function testAllStoreViewsWinsAndNothingChosenIsAll(): void
    {
        self::assertSame([0], LocationData::validate(self::post(['store_ids' => ['0', '3']]))[0]['store_ids']);
        self::assertSame([0], LocationData::validate(self::post(['store_ids' => []]))[0]['store_ids']);
    }

    public function testNoHoursAndNoGeoAreNull(): void
    {
        [$row, $errors] = LocationData::validate(self::post([]));

        self::assertSame([], $errors);
        self::assertNull($row['opening_hours']);
        self::assertNull($row['latitude']);
        self::assertNull($row['longitude']);
    }

    /**
     * @param array<string, mixed> $post
     * @param list<string> $expected
     */
    #[DataProvider('invalidPosts')]
    public function testValidateRefusesWhatItWouldDrop(array $post, array $expected): void
    {
        self::assertSame($expected, LocationData::validate(self::post($post))[1]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
     */
    public static function invalidPosts(): array
    {
        return [
            'missing name and city' => [['name' => ' ', 'city' => ''], ['name', 'city']],
            'country not ISO2' => [['country_id' => 'NLD'], ['country_id']],
            'unknown business type' => [['business_type' => 'Restaurant'], ['business_type']],
            'phone and e-mail' => [['telephone' => 'call us', 'email' => 'not an address'], ['telephone', 'email']],
            'latitude out of range' => [['latitude' => '91', 'longitude' => '5'], ['latitude', 'geo']],
            'longitude out of range' => [['latitude' => '52', 'longitude' => '-180.5'], ['longitude', 'geo']],
            'only one coordinate' => [['latitude' => '52.1'], ['geo']],
            'time not HH:MM' => [['hours_tu_opens' => '8:00', 'hours_tu_closes' => '17:00'], ['hours_tu']],
            'closes before opens' => [['hours_we_opens' => '17:00', 'hours_we_closes' => '08:00'], ['hours_we']],
            'closes equals opens' => [['hours_th_opens' => '09:00', 'hours_th_closes' => '09:00'], ['hours_th']],
            'only one time' => [['hours_su_opens' => '10:00'], ['hours_su']],
            'hour 24' => [['hours_fr_opens' => '08:00', 'hours_fr_closes' => '24:00'], ['hours_fr']],
        ];
    }

    public function testReadCleansAStoredRowAgain(): void
    {
        $location = LocationData::read([
            'location_id' => '7',
            'name' => 'Utrecht',
            'business_type' => 'Restaurant',
            'street' => 'Industrieweg 1',
            'postcode' => '3542 AD',
            'city' => 'Utrecht',
            'region' => '',
            'country_id' => 'nl',
            'telephone' => 'call us',
            'email' => 'utrecht@example.com',
            'latitude' => '52.0907374',
            'longitude' => '200.0000000',
            'opening_hours' => '{"Mo":{"opens":"08:00","closes":"17:00"},"Tu":{"opens":"18:00","closes":"08:00"},"Xx":{"opens":"08:00","closes":"09:00"}}',
        ]);

        self::assertNotNull($location);
        self::assertSame(7, $location['id']);
        self::assertSame('', $location['business_type']);
        self::assertSame('NL', $location['country_id']);
        self::assertSame('', $location['telephone']);
        self::assertSame('utrecht@example.com', $location['email']);
        self::assertNull($location['latitude'], 'one invalid coordinate drops both');
        self::assertNull($location['longitude']);
        self::assertSame(['Mo' => ['opens' => '08:00', 'closes' => '17:00']], $location['opening_hours']);
    }

    public function testReadDropsARowWithoutAnAddress(): void
    {
        self::assertNull(LocationData::read(['location_id' => 1, 'name' => 'Utrecht', 'city' => 'Utrecht', 'country_id' => 'NL']));
        self::assertNull(LocationData::read(['location_id' => 1, 'name' => 'Utrecht', 'street' => 'Weg 1', 'city' => 'Utrecht']));
    }

    public function testHourFieldsSpreadTheStoredHours(): void
    {
        $fields = LocationData::hourFields('{"We":{"opens":"08:30","closes":"17:00"}}');

        self::assertCount(14, $fields);
        self::assertSame('08:30', $fields['hours_we_opens']);
        self::assertSame('17:00', $fields['hours_we_closes']);
        self::assertSame('', $fields['hours_mo_opens']);
    }

    /**
     * A complete location with the given fields replaced.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function post(array $values): array
    {
        return $values + [
            'is_active' => '1',
            'name' => 'Utrecht',
            'street' => 'Industrieweg 1',
            'postcode' => '3542 AD',
            'city' => 'Utrecht',
            'country_id' => 'NL',
            'telephone' => '+31 30 123 45 67',
            'email' => 'utrecht@example.com',
            'store_ids' => ['0'],
        ];
    }
}
