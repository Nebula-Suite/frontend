<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Controller\Geo\Scope as Controller;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Geo\Scope;
use PHPUnit\Framework\TestCase;

class GeoScopeControllerTest extends TestCase
{
    /**
     * @param array<string, string> $config
     * @param array<string, string> $headers
     * @return array{Json, Controller}
     */
    private function build(bool $enabled, array $config, array $headers): array
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($enabled);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => $config[$path] ?? null);
        $configModel = new Config($scopeConfig);

        $request = $this->createStub(Http::class);
        $request->method('getHeader')->willReturnCallback(static fn (string $name) => $headers[$name] ?? false);

        $json = $this->createMock(Json::class);
        $factory = $this->createStub(ResultFactory::class);
        $factory->method('create')->willReturn($json);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return [$json, new Controller($request, $factory, $configModel, $storeManager, new Scope($configModel))];
    }

    public function testAnswersFromTheCountryHeaderAndNeverCaches(): void
    {
        [$json, $controller] = $this->build(true, [
            Config::XML_PATH_REGIONS => 'EEA, CH, US-CA',
            Config::XML_PATH_COUNTRY_HEADER => 'CF-IPCountry',
            Config::XML_PATH_REGION_HEADER => 'CF-Region-Code',
        ], ['CF-IPCountry' => 'US', 'CF-Region-Code' => 'CA']);
        $json->expects(self::once())->method('setHeader')->with('Cache-Control', 'no-store, private', true);
        $json->expects(self::once())->method('setData')->with(['applies' => true])->willReturnSelf();

        $controller->execute();
    }

    public function testVisitorOutsideTheRegionsIsNotAsked(): void
    {
        [$json, $controller] = $this->build(true, [
            Config::XML_PATH_REGIONS => 'EEA, CH',
            Config::XML_PATH_COUNTRY_HEADER => 'CF-IPCountry',
        ], ['CF-IPCountry' => 'BR']);
        $json->expects(self::once())->method('setData')->with(['applies' => false])->willReturnSelf();

        $controller->execute();
    }

    public function testNoHeaderConfiguredAsksEveryone(): void
    {
        [$json, $controller] = $this->build(true, [Config::XML_PATH_REGIONS => 'CH'], ['CF-IPCountry' => 'BR']);
        $json->expects(self::once())->method('setData')->with(['applies' => true])->willReturnSelf();

        $controller->execute();
    }

    public function testAnswers404WhileTheModuleIsOff(): void
    {
        [$json, $controller] = $this->build(false, [], []);
        $json->expects(self::once())->method('setHttpResponseCode')->with(404)->willReturnSelf();
        $json->method('setData')->willReturnSelf();

        $controller->execute();
    }
}
