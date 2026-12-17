<?php

/**
 * Seeds what the e2e specs need on a sample install: a second store view with its own locale, one
 * sitemap per store view, the SEO switch on, and Google two-step for the admin the specs sign in
 * with (Nebula modules depend on Magento_TwoFactorAuth, so it cannot be disabled, and a headless
 * browser cannot answer the passkey provider). Prints one JSON line with the ids and page paths
 * the specs use.
 *
 *   php dev/ci-seed.php <magento root> <base url> <admin user> <base32 TOTP secret>
 */

declare(strict_types=1);

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\State;
use Magento\Sitemap\Model\SitemapFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Magento\TwoFactorAuth\Model\Provider\Engine\Google;
use Magento\User\Model\UserFactory;

[, $root, $baseUrl, $adminUser, $totpSecret] = $argv;
require $root . '/app/bootstrap.php';
$objectManager = Bootstrap::create($root, $_SERVER)->getObjectManager();
$objectManager->get(State::class)->setAreaCode('adminhtml');

/** @var WriterInterface $config */
$config = $objectManager->get(WriterInterface::class);
$stores = $objectManager->get(StoreManagerInterface::class);
$default = $stores->getDefaultStoreView();

$second = $objectManager->get(StoreFactory::class)->create()->load('nl', 'code');
if (!$second->getId()) {
    $second->setCode('nl')->setName('Nederlands')->setWebsiteId($default->getWebsiteId())
        ->setGroupId($default->getStoreGroupId())->setSortOrder(2)->setIsActive(1)->save();
}
$stores->reinitStores();

$config->save('web/url/use_store', '1', 'default', 0);
$config->save('web/unsecure/base_url', $baseUrl . '/', 'default', 0);
$config->save('web/secure/base_url', $baseUrl . '/', 'default', 0);
$config->save('general/locale/code', 'en_US', ScopeInterface::SCOPE_STORES, (int)$default->getId());
$config->save('general/locale/code', 'nl_NL', ScopeInterface::SCOPE_STORES, (int)$second->getId());
$config->save('nebula_sitemap_robots/general/enabled', '1', 'default', 0);
$config->save('twofactorauth/general/force_providers', Google::CODE, 'default', 0);

$adminId = (int)$objectManager->get(UserFactory::class)->create()->loadByUsername($adminUser)->getId();
$objectManager->get(Google::class)->setSharedSecret($adminId, $totpSecret);
$userConfig = $objectManager->get(UserConfigManagerInterface::class);
$userConfig->addProviderConfig($adminId, Google::CODE, [UserConfigManagerInterface::ACTIVE_CONFIG_KEY => true]);
$userConfig->setDefaultProvider($adminId, Google::CODE);

$sitemapIds = [];
foreach ([[(int)$default->getId(), 'sitemap.xml'], [(int)$second->getId(), 'sitemap_nl.xml']] as [$storeId, $file]) {
    $sitemap = $objectManager->get(SitemapFactory::class)->create()->load($file, 'sitemap_filename');
    $sitemap->setSitemapFilename($file)->setSitemapPath('/')->setStoreId($storeId)->save();
    $sitemapIds[] = (int)$sitemap->getId();
}

$product = $objectManager->get(ProductCollectionFactory::class)->create()
    ->addAttributeToSelect('url_key')->addAttributeToFilter('status', 1)->addAttributeToFilter('visibility', ['gt' => 1])
    ->setPageSize(1)->getFirstItem();
$category = $objectManager->get(CategoryCollectionFactory::class)->create()
    ->addAttributeToSelect('url_path')->addAttributeToFilter('level', ['gt' => 1])->addAttributeToFilter('is_active', 1)
    ->setPageSize(1)->getFirstItem();
$cms = $objectManager->get(PageCollectionFactory::class)->create()
    ->addFieldToFilter('is_active', 1)->addFieldToFilter('identifier', ['nin' => ['home', 'no-route', 'enable-cookies', 'privacy-policy-cookie-restriction-mode']])
    ->setPageSize(1)->getFirstItem();
// Sample CMS pages belong to the first store view only; the specs read the same page on both.
$cms->setStores([0])->save();

echo json_encode([
    'defaultStoreId' => (int)$default->getId(),
    'nlStoreId' => (int)$second->getId(),
    'sitemapIds' => $sitemapIds,
    'product' => $product->getUrlKey() . '.html',
    'category' => $category->getUrlPath() . '.html',
    'cms' => $cms->getIdentifier(),
]), "\n";
