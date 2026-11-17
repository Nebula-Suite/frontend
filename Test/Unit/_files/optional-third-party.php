<?php

/**
 * The Mollie contract this package resolves lazily, and the fakes that stand in for it.
 *
 * `MollieRedirectResolver` is the package's one optional-dependency seam: Mollie may or may not be
 * installed, so the contract is never type-hinted and is reached by name behind `interface_exists`.
 * A harness with no Mollie therefore exercises only the "declines" branch — which is the contract
 * this package makes, and also the half that says nothing about the URL it builds when Mollie IS
 * there.
 *
 * `interface_exists` cannot be true and false in one process, so the interface is declared here and
 * the tests cover the resolving half. The other half — that this package does not and must not
 * depend on Mollie — is asserted structurally instead, over the manifest and the constructor, which
 * is where breaking it would actually show up.
 */

declare(strict_types=1);

namespace Nebula\Checkout\Test\Unit;

if (!interface_exists(\Mollie\Payment\Api\PaymentTokenRepositoryInterface::class, false)) {
    // phpcs:ignore Squiz.PHP.Eval.Discouraged
    eval(
        'namespace Mollie\Payment\Api; '
        . 'interface PaymentTokenRepositoryInterface {'
        . '    public function getByOrder(\Magento\Sales\Api\Data\OrderInterface $order);'
        . '}'
    );
}

/** A Mollie payment token row: one order, one token. */
class MollieTokenFake
{
    public function __construct(private string $token)
    {
    }

    public function getToken(): string
    {
        return $this->token;
    }
}

/** The repository the resolver pulls from the object manager, answering whatever a test set. */
// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses
class MollieTokenRepositoryFake implements \Mollie\Payment\Api\PaymentTokenRepositoryInterface
{
    public static ?MollieTokenFake $byOrder = null;

    public function getByOrder(\Magento\Sales\Api\Data\OrderInterface $order): ?MollieTokenFake
    {
        return self::$byOrder;
    }
}
