<?php

declare(strict_types=1);

/**
 * Seeds one category and one in-stock product with three gallery images into a freshly
 * installed shop, for the Free render smoke job (dev/ci-render-smoke.sh), and assigns the product one
 * product label on the listing, where product cards draw it.
 *
 *   php dev/ci-seed-render-smoke.php <shop root>
 *
 * Prints the category and product URL paths, one per line.
 */

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterfaceFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ProductFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use Magento\Store\Model\StoreManagerInterface;

$root = rtrim($argv[1] ?? '', '/');
require $root . '/app/bootstrap.php';

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');

$store = $om->get(StoreManagerInterface::class);
$store->setCurrentStore(0);
$rootCategoryId = 2;

$category = $om->get(CategoryInterfaceFactory::class)->create();
$category->setName('Smoke')->setUrlKey('smoke')->setIsActive(true)->setIsAnchor(true)
    ->setParentId($rootCategoryId)->setPath('1/' . $rootCategoryId);
$category = $om->get(CategoryRepositoryInterface::class)->save($category);
$db = $om->get(ResourceConnection::class)->getConnection();
$table = static fn (string $name): string => $om->get(ResourceConnection::class)->getTableName($name);
// The repository saves a new category under the admin store with its parent's path (1/2), which
// leaves it outside the store's root tree and its listing empty; give it its own path.
$db->update(
    $table('catalog_category_entity'),
    ['path' => '1/' . $rootCategoryId . '/' . $category->getId(), 'level' => 2],
    ['entity_id = ?' => (int) $category->getId()]
);

$tmp = $root . '/pub/media/ci-smoke';
is_dir($tmp) || mkdir($tmp);
$images = [];
foreach ([[200, 60, 60], [60, 200, 60], [60, 60, 200]] as $i => [$r, $g, $b]) {
    $image = imagecreatetruecolor(600, 600);
    imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));
    $images[] = $tmp . '/smoke-' . $i . '.png';
    imagepng($image, $images[$i]);
}

$product = $om->get(ProductFactory::class)->create();
$product->setSku('smoke-product')->setName('Smoke Product')->setUrlKey('smoke-product')
    ->setTypeId(Type::TYPE_SIMPLE)->setAttributeSetId(4)->setWebsiteIds([1])
    ->setVisibility(Visibility::VISIBILITY_BOTH)->setStatus(Status::STATUS_ENABLED)
    ->setPrice(19.95)->setWeight(1)->setCategoryIds([$category->getId()])
    ->setStockData(['use_config_manage_stock' => 1, 'qty' => 10, 'is_in_stock' => 1]);
foreach ($images as $i => $path) {
    $product->addImageToMediaGallery($path, $i === 0 ? ['image', 'small_image', 'thumbnail'] : [], false, false);
}
$product->save();

$db->insert($table('nebula_product_label'), [
    'name' => 'CI smoke', 'text' => 'CI Smoke Label', 'source' => 'manual', 'is_active' => 1,
    'type' => 'text', 'surfaces' => 'listing', 'position' => 'top-start',
]);
$labelId = (int) $db->lastInsertId($table('nebula_product_label'));
$db->insert($table('nebula_product_label_store'), ['label_id' => $labelId, 'store_id' => 0]);
$db->insert($table('nebula_product_label_product'), ['label_id' => $labelId, 'product_id' => (int) $product->getId()]);

echo 'smoke.html' . "\n" . 'smoke-product.html' . "\n";
