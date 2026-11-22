<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\DataProvider;

use Nebula\Seo\RichSnippets\Model\DataProvider\SettingsFormProvider;
use Nebula\Seo\RichSnippets\Model\Reviews\UnratedReviewCount;
use Nebula\Seo\RichSnippets\Model\ScopedSettings;
use PHPUnit\Framework\TestCase;

class SettingsFormProviderTest extends TestCase
{
    public function testUnratedReviewsGetAWarningWithTheirCount(): void
    {
        $notices = $this->notices(4);

        self::assertCount(2, $notices);
        self::assertSame('warning', $notices[1]['type']);
        self::assertStringStartsWith('Approved product reviews without a star rating (4)', $notices[1]['message']);
    }

    public function testNoUnratedReviewsNoWarning(): void
    {
        self::assertCount(1, $this->notices(0));
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    private function notices(int $unrated): array
    {
        $settings = $this->createMock(ScopedSettings::class);
        $settings->method('read')->with(3)->willReturn(['reviews_enabled' => '1']);
        $count = $this->createMock(UnratedReviewCount::class);
        $count->method('get')->with(3)->willReturn($unrated);

        $data = (new SettingsFormProvider($settings, $count))->getData([], ['entityId' => 3]);

        return $data['_notices'];
    }
}
