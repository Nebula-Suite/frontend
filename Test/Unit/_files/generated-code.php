<?php

/**
 * The classes Magento GENERATES at `setup:di:compile`.
 *
 * None of them is shipped in any package. The compiler writes them into `generated/code/` — one
 * `*Factory` per type that is injected as one, and one `*ExtensionInterface` per type with
 * `<extension_attributes>` declared against it. A unit harness has no compiler and no generated
 * directory, so anything that type-hints one of these cannot be constructed at all.
 *
 * The four controllers here type-hint four between them:
 *
 *   - `PaymentInterfaceFactory`, `AddressInterfaceFactory` and
 *     `ShippingInformationInterfaceFactory`, injected and called per request;
 *   - `PaymentExtensionInterface`, the parameter type of `PaymentInterface::setExtensionAttributes()`,
 *     which is how the accepted checkout-agreement ids reach the plugin that enforces them.
 *
 * Declared here rather than worked around, because each is a real contract with a known shape and
 * the alternative is leaving the controller's constructor untestable. The two downloadable factories
 * are what the success page's order-line options read purchased link titles through. Every declaration is guarded,
 * so an environment that DOES have the generated code — a full install, or a harness that learns to
 * compile — keeps its own and this file does nothing.
 */

declare(strict_types=1);

$declare = static function (string $fqcn, string $namespace, string $code): void {
    if (!class_exists($fqcn, false) && !interface_exists($fqcn, false)) {
        // phpcs:ignore Squiz.PHP.Eval.Discouraged
        eval('namespace ' . $namespace . '; ' . $code);
    }
};

$declare(
    \Magento\Quote\Api\Data\PaymentExtensionInterface::class,
    'Magento\Quote\Api\Data',
    'interface PaymentExtensionInterface extends \Magento\Framework\Api\ExtensionAttributesInterface {'
    . ' public function getAgreementIds();'
    . ' public function setAgreementIds($agreementIds); }'
);

$declare(
    \Magento\Quote\Api\Data\PaymentInterfaceFactory::class,
    'Magento\Quote\Api\Data',
    'class PaymentInterfaceFactory {'
    . ' public function create(array $data = []): PaymentInterface { throw new \LogicException("stub"); } }'
);

$declare(
    \Magento\Quote\Api\Data\AddressInterfaceFactory::class,
    'Magento\Quote\Api\Data',
    'class AddressInterfaceFactory {'
    . ' public function create(array $data = []): AddressInterface { throw new \LogicException("stub"); } }'
);

$declare(
    \Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory::class,
    'Magento\\Checkout\\Api\\Data',
    'class ShippingInformationInterfaceFactory {'
    . ' public function create(array $data = []): ShippingInformationInterface { throw new \LogicException("stub"); } }'
);

$declare(
    \Magento\Directory\Model\ResourceModel\Country\CollectionFactory::class,
    'Magento\\Directory\\Model\\ResourceModel\\Country',
    'class CollectionFactory {'
    . ' public function create(array $data = []): Collection { throw new \LogicException("stub"); } }'
);

$declare(
    \Magento\Downloadable\Model\Link\PurchasedFactory::class,
    'Magento\\Downloadable\\Model\\Link',
    'class PurchasedFactory {'
    . ' public function create(array $data = []): Purchased { throw new \LogicException("stub"); } }'
);

$declare(
    \Magento\Downloadable\Model\ResourceModel\Link\Purchased\Item\CollectionFactory::class,
    'Magento\\Downloadable\\Model\\ResourceModel\\Link\\Purchased\\Item',
    'class CollectionFactory {'
    . ' public function create(array $data = []): Collection { throw new \LogicException("stub"); } }'
);

$declare(
    \Magento\Quote\Model\QuoteIdMaskFactory::class,
    'Magento\\Quote\\Model',
    'class QuoteIdMaskFactory {'
    . ' public function create(array $data = []): QuoteIdMask { throw new \LogicException("stub"); } }'
);
