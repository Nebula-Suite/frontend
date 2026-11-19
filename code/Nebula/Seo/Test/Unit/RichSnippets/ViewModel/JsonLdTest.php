<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\ViewModel;

use PHPUnit\Framework\TestCase;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\Schema\SchemaBuilderInterface;
use Nebula\Seo\RichSnippets\ViewModel\JsonLd;

class JsonLdTest extends TestCase
{
    public function testEncodeCannotCloseTheScriptElement(): void
    {
        $json = JsonLd::encode(['@type' => 'Product', 'name' => 'A </script><script>alert(1)</script> & é']);

        self::assertIsString($json);
        self::assertStringNotContainsString('</script', $json);
        self::assertStringNotContainsString('<', $json);
        self::assertStringContainsString('é', $json);
        self::assertStringContainsString('"@context":"https://schema.org"', $json);
        self::assertSame('A </script><script>alert(1)</script> & é', json_decode($json, true)['name']);
    }

    public function testDocumentsFollowTheListedCodesAndSkipEmptyOnes(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $view = new JsonLd($config, [
            'one' => $this->builder(['@type' => 'WebSite']),
            'none' => $this->builder(null),
            'two' => $this->builder(['@type' => 'Organization']),
        ]);

        $documents = $view->getDocuments(['two', 'none', 'missing', 'one']);

        self::assertCount(2, $documents);
        self::assertSame('Organization', json_decode($documents[0], true)['@type']);
        self::assertSame('WebSite', json_decode($documents[1], true)['@type']);
    }

    public function testNothingWhenSwitchedOff(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(false);
        $view = new JsonLd($config, ['one' => $this->builder(['@type' => 'WebSite'])]);

        self::assertSame([], $view->getDocuments(['one']));
        self::assertSame([], $view->getDocuments(null));
    }

    /**
     * @param array<string, mixed>|null $node
     */
    private function builder(?array $node): SchemaBuilderInterface
    {
        $builder = $this->createMock(SchemaBuilderInterface::class);
        $builder->method('build')->willReturn($node);

        return $builder;
    }
}
