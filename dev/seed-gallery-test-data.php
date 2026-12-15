<?php

declare(strict_types=1);

/**
 * Nebula Storefront — PDP gallery test-data seed (dev only).
 *
 * Luma sample data tops out at five images per product, too few to show whether
 * the desktop thumbnail rail stays within the main image. This idempotent seed
 * creates in-stock simple products with gallery images copied from the existing
 * catalog media:
 *
 *   - `nft-gallery-many`: eight images. `tests/e2e/gallery.spec.ts` runs against it.
 *   - `nft-gallery-showcase`: three photos and twelve spin frames, labelled `360:`,
 *     for the showcase layout. The second photo carries the focal point `focus:80,30`. `tests/e2e/gallery-showcase.spec.ts` runs against it.
 *
 *   php <shop>/<path-to>/frontend/dev/seed-gallery-test-data.php [shop root] [--repair]
 *
 * The shop root defaults to four levels up (package-source/<vendor>/<repo>/dev).
 * Labels are stored at store 0 so every store view inherits them. --repair
 * rewrites them for products an earlier run created with store 1 labels only.
 * Safe to re-run. Dev tool, NOT a production data patch.
 */

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ProductFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem;

const PRODUCTS = [
    'nft-gallery-many' => ['name' => 'Nebula Storefront Gallery Many Images', 'photos' => 8, 'frames' => 0],
    'nft-gallery-showcase' => ['name' => 'Nebula Storefront Gallery Showcase', 'photos' => 3, 'frames' => 12],
];
const IMAGE_COUNT = 15;

$repair = in_array('--repair', $argv, true);
$args = array_values(array_filter(array_slice($argv, 1), static fn (string $arg): bool => $arg !== '--repair'));
$root = rtrim($args[0] ?? dirname(__DIR__, 4), '/');
require $root . '/app/bootstrap.php';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
// Not adminhtml: Nebula Roles guards product saves there by the admin user's
// permissions, and a CLI run has no admin user, so every field is refused.
$om->get(\Magento\Framework\App\State::class)->setAreaCode('crontab');

$repository = $om->get(ProductRepositoryInterface::class);

$connection = $om->get(ResourceConnection::class)->getConnection();
$files = $connection->fetchCol(
    $connection->select()
        ->distinct()
        ->from($connection->getTableName('catalog_product_entity_media_gallery'), 'value')
        ->where('media_type = ?', 'image')
        ->where('disabled = 0')
        ->order('value_id')
        ->limit(IMAGE_COUNT)
);
$media = $om->get(Filesystem::class)->getDirectoryRead(DirectoryList::MEDIA);
$files = array_values(array_filter(
    $files,
    static fn (string $file): bool => $media->isFile('catalog/product' . $file)
));
if (count($files) < IMAGE_COUNT) {
    fwrite(STDERR, 'Only ' . count($files) . ' catalog images on disk, need ' . IMAGE_COUNT . ".\n");
    exit(1);
}

/**
 * Writes the seed labels at store 0 and drops store view overrides, so every store view inherits them.
 *
 * @param string $sku Seed product SKU.
 * @param array{name: string, photos: int, frames: int} $spec Seed product spec.
 * @param AdapterInterface $connection Database connection.
 * @param int $entityId Product entity id.
 * @return int Number of gallery images labelled.
 */
function labelGallery(string $sku, array $spec, AdapterInterface $connection, int $entityId): int
{
    $valueTable = $connection->getTableName('catalog_product_entity_media_gallery_value');
    $valueIds = $connection->fetchCol(
        $connection->select()
            ->from($connection->getTableName('catalog_product_entity_media_gallery_value_to_entity'), 'value_id')
            ->where('entity_id = ?', $entityId)
            ->order('value_id')
    );
    foreach ($valueIds as $n => $valueId) {
        $label = $n < $spec['photos']
            ? ($sku === 'nft-gallery-showcase' && $n === 1 ? 'focus:80,30 ' : '') . 'Photo ' . ($n + 1)
            : '360: Frame ' . ($n - $spec['photos'] + 1);
        $connection->delete($valueTable, ['value_id = ?' => $valueId, 'entity_id = ?' => $entityId, 'store_id > ?' => 0]);
        $updated = $connection->update(
            $valueTable,
            ['label' => $label],
            ['value_id = ?' => $valueId, 'entity_id = ?' => $entityId, 'store_id = ?' => 0]
        );
        if ($updated === 0 && !(int) $connection->fetchOne(
            $connection->select()->from($valueTable, 'COUNT(*)')->where('value_id = ?', $valueId)->where('store_id = 0')
        )) {
            $connection->insert($valueTable, [
                'value_id' => $valueId, 'store_id' => 0, 'entity_id' => $entityId,
                'label' => $label, 'position' => $n + 1, 'disabled' => 0,
            ]);
        }
    }
    return count($valueIds);
}

foreach (PRODUCTS as $sku => $spec) {
    try {
        $existing = $repository->get($sku);
        if ($repair) {
            $count = labelGallery($sku, $spec, $connection, (int) $existing->getId());
            echo "Repaired {$sku}: {$count} labels at store 0.\n";
            continue;
        }
        echo $sku . ' already exists with ' . count($existing->getMediaGalleryEntries() ?: []) . " images.\n";
        continue;
    } catch (NoSuchEntityException) {
    }

    $product = $om->get(ProductFactory::class)->create();
    $product->setSku($sku)
        ->setName($spec['name'])
        ->setUrlKey($sku)
        ->setTypeId(Type::TYPE_SIMPLE)
        ->setAttributeSetId($product->getDefaultAttributeSetId())
        ->setWebsiteIds([1])
        ->setStatus(Status::STATUS_ENABLED)
        ->setVisibility(Visibility::VISIBILITY_BOTH)
        ->setPrice(49)
        ->setWeight(1)
        ->setStockData(['use_config_manage_stock' => 1, 'qty' => 100, 'is_in_stock' => 1]);

    $total = $spec['photos'] + $spec['frames'];
    for ($i = 0; $i < $total; $i++) {
        $roles = $i === 0 ? ['image', 'small_image', 'thumbnail'] : null;
        // move=false copies the file into this product's own media path.
        $product->addImageToMediaGallery($media->getAbsolutePath('catalog/product' . $files[$i]), $roles, false, false);
    }
    $gallery = $product->getData('media_gallery');
    foreach (array_keys($gallery['images']) as $n => $key) {
        $gallery['images'][$key]['position'] = $n + 1;
    }
    $product->setData('media_gallery', $gallery);

    $saved = $repository->save($product);
    labelGallery($sku, $spec, $connection, (int) $saved->getId());
    echo "Created {$sku} with {$total} images: /{$sku}.html\n";
}
