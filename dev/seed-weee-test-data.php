<?php

declare(strict_types=1);

/**
 * Nebula Storefront — Weee (Fixed Product Tax) test-data seed (dev only).
 *
 * The Weee/FPT display self-suppresses unless a Weee attribute exists, is set on
 * products, and Weee is enabled — so it was untestable out of the box. This
 * idempotent seed enables Weee, creates a `fixed_product_tax` Weee attribute on
 * the Default attribute set, and sets an FPT amount on two test products.
 *
 *   php package-source/frontend/dev/seed-weee-test-data.php
 *
 * Safe to re-run. Dev tool in the devdocs package, NOT a production data patch.
 */

use Magento\Framework\App\Bootstrap;

require dirname(__DIR__, 4) . '/app/bootstrap.php';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');

$configWriter = $om->get(\Magento\Framework\App\Config\Storage\WriterInterface::class);
$eavSetupFactory = $om->get(\Magento\Eav\Setup\EavSetupFactory::class);
$moduleDataSetup = $om->get(\Magento\Framework\Setup\ModuleDataSetupInterface::class);
$attributeRepository = $om->get(\Magento\Catalog\Api\ProductAttributeRepositoryInterface::class);
$productRepository = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);

const ATTR = 'fixed_product_tax';

// 1. Enable Weee + a visible display mode (price + FPT + description).
$configWriter->save('tax/weee/enable', '1');
$configWriter->save('tax/weee/display', '1');
$configWriter->save('tax/weee/display_list', '1');
$configWriter->save('tax/weee/display_sales', '1');
$configWriter->save('tax/weee/include_in_subtotal', '0');
// FPT is resolved for the tax default destination country — align it with the
// FPT values below (NL), or catalog pages show no FPT (an empty tax country
// falls back to US, which has no FPT here).
$configWriter->save('tax/defaults/country', 'NL');
echo "Weee enabled (display = price incl. FPT + description); tax default country = NL.\n";

// 2. Create the Weee attribute if missing.
try {
    $attributeRepository->get(ATTR);
    echo "Attribute '" . ATTR . "' already exists.\n";
} catch (\Magento\Framework\Exception\NoSuchEntityException) {
    /** @var \Magento\Eav\Setup\EavSetup $eavSetup */
    $eavSetup = $eavSetupFactory->create(['setup' => $moduleDataSetup]);
    $eavSetup->addAttribute(
        \Magento\Catalog\Model\Product::ENTITY,
        ATTR,
        [
            'type' => 'static',
            'label' => 'Eco Tax (FPT)',
            'input' => 'weee',
            'backend' => \Magento\Weee\Model\Attribute\Backend\Weee\Tax::class,
            'required' => false,
            'global' => \Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface::SCOPE_WEBSITE,
            'visible' => true,
            'user_defined' => true,
            'group' => 'Product Details',
            'used_in_product_listing' => true,
        ]
    );
    echo "Created Weee attribute '" . ATTR . "'.\n";
}

// 3. Set an FPT amount (per-country) on two test products.
$fptValue = [
    ['website_id' => 0, 'country' => 'NL', 'state' => 0, 'price' => 2.00, 'delete' => ''],
    ['website_id' => 0, 'country' => 'DE', 'state' => 0, 'price' => 1.50, 'delete' => ''],
];
foreach (['24-MB01' => 'Joust Duffle Bag', '24-WB04' => 'Affirm Water Bottle'] as $sku => $name) {
    try {
        $product = $productRepository->get($sku, true);
        $product->setData(ATTR, $fptValue);
        $productRepository->save($product);
        echo "Set FPT on {$sku} ({$name}): NL €2.00 / DE €1.50\n";
    } catch (\Throwable $e) {
        echo "  {$sku}: " . $e->getMessage() . "\n";
    }
}

echo "Done. Run: bin/magento cache:flush\n";
