<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http;
use Nebula\StorefrontCore\Plugin\PageCache\MarkCacheHit;
use PHPUnit\Framework\TestCase;

/**
 * Only a response the full page cache served gets marked.
 */
class MarkCacheHitTest extends TestCase
{
    public function testHitIsMarked(): void
    {
        $response = (new \ReflectionClass(Http::class))->newInstanceWithoutConstructor();

        $result = (new MarkCacheHit())->afterLoad($this->createStub(Kernel::class), $response);

        $this->assertSame($response, $result);
        $this->assertTrue($response->getMetadata(MarkCacheHit::METADATA_KEY));
    }

    public function testMissIsLeftAlone(): void
    {
        $this->assertFalse((new MarkCacheHit())->afterLoad($this->createStub(Kernel::class), false));
    }
}
