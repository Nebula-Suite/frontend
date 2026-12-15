<?php

declare(strict_types=1);

/**
 * Seed a CMS page carrying the markup that `Acme_AlpineProbe` supplies the behaviour for,
 * then print its storefront path.
 *
 * The markup is merchant-authored rather than shipped by the module, and that is not a
 * convenience: a module cannot put markup on a page by itself here. Layout XML is how a module
 * would normally do it, and the layout strip drops `//block` from every module layout file,
 * so that route needs an `excludedFiles` entry in nft-core — a theme edit, which is exactly
 * what the criterion forbids. Behaviour has a module-owned route; markup does not. Splitting the
 * fixture this way tests the half that is actually claimed.
 *
 * Idempotent: re-running updates the page rather than adding a second one.
 *
 * Usage:  php seed-alpine-probe.php <magento-root> [--remove]
 * Output: the storefront path to fetch, on stdout. Any other output is a failure.
 */

$root = $argv[1] ?? null;
$remove = in_array('--remove', $argv, true);
$identifier = 'acme-alpine-probe';

if ($root === null || !is_file($root . '/app/bootstrap.php')) {
    fwrite(STDERR, "usage: php seed-alpine-probe.php <magento-root> [--remove]\n");
    exit(2);
}

require $root . '/app/bootstrap.php';

$bootstrap = \Magento\Framework\App\Bootstrap::create($root, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');

/** @var \Magento\Cms\Model\PageFactory $pageFactory */
$pageFactory = $om->get(\Magento\Cms\Model\PageFactory::class);
/** @var \Magento\Cms\Model\ResourceModel\Page $resource */
$resource = $om->get(\Magento\Cms\Model\ResourceModel\Page::class);

$page = $pageFactory->create();
$resource->load($page, $identifier, 'identifier');

if ($remove) {
    if ($page->getId()) {
        $resource->delete($page);
    }
    echo "removed\n";
    exit(0);
}

/*
 * One statement per Alpine expression. The CSP build parses expressions rather than evaluating
 * them, so `x-on:click="a; b"` is unparseable and fails at runtime with nothing at build time to
 * say so. `x-text` names a property, `x-on:click` names a method, and the module holds the logic.
 */
$page->setIdentifier($identifier)
    ->setTitle('Acme Alpine probe')
    ->setPageLayout('1column')
    ->setIsActive(1)
    ->setStores([0])
    ->setContent(
        '<div class="acme-alpine-probe" x-data="acmeGreeter">'
        . '<p data-test="acme-greeting" x-text="greeting">not started</p>'
        . '<button type="button" data-test="acme-shout" x-on:click="shout">Shout</button>'
        . '</div>'
    );

$resource->save($page);

echo '/' . $identifier . "\n";
