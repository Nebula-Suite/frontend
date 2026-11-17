<?php

declare(strict_types=1);

namespace Nebula\CspUtilities\Test\Unit;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\CspUtilities\ViewModel\InlineScript;

/**
 * The inline-script wrapper, and the two ways it used to lose things quietly.
 *
 * This class re-emits a template's `<script>` tag from parsed markup, which means every
 * mistake in it produces a page that renders, a policy that reads correctly, and a script
 * that behaves differently from the one that was written. There is no error anywhere.
 *
 * **Attributes.** The parser matched double-quoted assignments only, so `type='module'`
 * yielded nothing at all and `type="module" defer` lost the `defer`. A module re-emitted as a
 * classic script fails on its first `import` statement, and the CSP hash still matches
 * because the hash covers the body, not the tag. That is why the quoting forms get a case
 * each rather than one representative case.
 *
 * **Everything that was not the first script.** `preg_match` found one element and the return
 * value was that element, so a buffer holding two scripts, or a script with any markup around
 * it, came back with the rest deleted.
 *
 * The hash is asserted against the emitted body throughout, because a wrapper that whitelists
 * something other than what it prints is worse than one that whitelists nothing: the policy
 * looks right and the browser blocks the script.
 */
final class InlineScriptTest extends TestCase
{
    /** @var list<PolicyInterface> every policy handed to the collector during a test */
    private array $collected = [];

    private function inlineScript(): InlineScript
    {
        $this->collected = [];

        // A stub rather than a mock: what is asserted is the hash that came out, in the tests
        // that care, not that add() was reached.
        $collector = $this->createStub(DynamicCollector::class);
        $collector->method('add')->willReturnCallback(function (PolicyInterface $policy): void {
            $this->collected[] = $policy;
        });

        return new InlineScript($collector);
    }

    /**
     * Run a template fragment through the wrapper.
     *
     * @param array<string, string|true> $declared attributes passed to begin()
     */
    private function render(string $markup, array $declared = []): string
    {
        $inline = $this->inlineScript();
        $inline->begin($declared);
        echo $markup;

        return $inline->end();
    }

    /**
     * The sha256 values the wrapper whitelisted, in order.
     *
     * @return list<string>
     */
    private function hashes(): array
    {
        $hashes = [];
        foreach ($this->collected as $policy) {
            $this->assertInstanceOf(FetchPolicy::class, $policy);
            $this->assertSame('script-src', $policy->getId());
            foreach (array_keys($policy->getHashes()) as $hash) {
                $hashes[] = (string) $hash;
            }
        }

        return $hashes;
    }

    /** The hash a body should have produced. */
    private function hashOf(string $body): string
    {
        return base64_encode(hash('sha256', $body, true));
    }

    // ── Attributes, which decide whether the script runs at all ──────────────────────────────

    #[DataProvider('quotingForms')]
    public function testTheModuleTypeSurvivesEveryQuotingForm(string $attribute): void
    {
        // A module re-emitted as a classic script fails on its first `import`, and nothing
        // reports it: not the CSP header, which hashes the body, and not PHP.
        $html = $this->render("<script {$attribute}>export {};</script>");

        $this->assertStringContainsString('type="module"', $html);
    }

    /**
     * @return array<string, array{0:string}>
     */
    public static function quotingForms(): array
    {
        return [
            'double quoted' => ['type="module"'],
            'single quoted' => ["type='module'"],
            'unquoted' => ['type=module'],
            'spaced around the equals' => ['type = "module"'],
        ];
    }

    public function testBooleanAttributesSurviveAndStayBare(): void
    {
        // `defer=""` is not the same attribute to a human reading the source, and the old
        // pattern could not express it either way: it required an `=` and lost the name.
        $html = $this->render('<script type="module" defer async>export {};</script>');

        $this->assertStringContainsString('type="module"', $html);
        $this->assertMatchesRegularExpression('/<script[^>]*\sdefer(\s|>)/', $html);
        $this->assertMatchesRegularExpression('/<script[^>]*\sasync(\s|>)/', $html);
        $this->assertStringNotContainsString('defer=', $html);
    }

    public function testAValueIsNotEscapedTwice(): void
    {
        // The captured text is already escaped, and the renderer escapes. Running both turned
        // `a&amp;b` into `a&amp;amp;b`, which is a different URL.
        $html = $this->render('<script src="/x?a=1&amp;b=2">;</script>');

        $this->assertStringContainsString('src="/x?a=1&amp;b=2"', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function testAQuoteInsideAnAttributeDoesNotEndTheTag(): void
    {
        $html = $this->render('<script data-note="a > b" type="module">export {};</script>');

        $this->assertStringContainsString('type="module"', $html);
        $this->assertStringContainsString('data-note="a &gt; b"', $html);
    }

    public function testARepeatedNameKeepsTheFirst(): void
    {
        // What a browser does with the source. Keeping the last would silently change which
        // value wins between the written tag and the emitted one.
        $html = $this->render('<script type="module" type="text/javascript">export {};</script>');

        $this->assertStringContainsString('type="module"', $html);
        $this->assertStringNotContainsString('text/javascript', $html);
    }

    // ── Declared attributes, which is the route that cannot lose one ─────────────────────────

    public function testDeclaredAttributesReplaceWhateverTheMarkupSaid(): void
    {
        $html = $this->render("<script type='text/javascript'>export {};</script>", ['type' => 'module']);

        $this->assertStringContainsString('type="module"', $html);
        $this->assertStringNotContainsString('text/javascript', $html);
    }

    public function testDeclaredBooleanAttributesRenderBare(): void
    {
        $html = $this->render('<script>x();</script>', ['type' => 'module', 'defer' => true]);

        $this->assertStringContainsString('<script type="module" defer>', $html);
    }

    public function testDeclaredValuesAreEscaped(): void
    {
        // These arrive as PHP values rather than markup, so unlike parsed ones they have never
        // been escaped and the renderer is the only thing standing between them and the tag.
        $html = $this->render('<script>x();</script>', ['data-label' => 'a"b<c']);

        $this->assertStringContainsString('data-label="a&quot;b&lt;c"', $html);
        $this->assertStringNotContainsString('a"b<c', $html);
    }

    public function testDeclaredAttributesDoNotLeakIntoTheNextCapture(): void
    {
        $inline = $this->inlineScript();
        $inline->begin(['type' => 'module']);
        echo '<script>a();</script>';
        $inline->end();

        $inline->begin();
        echo '<script>b();</script>';

        $this->assertSame('<script>b();</script>', $inline->end());
    }

    // ── The hash, which has to describe what is actually printed ─────────────────────────────

    public function testTheWhitelistedHashIsOfTheEmittedBody(): void
    {
        $html = $this->render("<script>\n  answer(42);\n</script>");

        $this->assertSame('<script>answer(42);</script>', $html);
        $this->assertSame([$this->hashOf('answer(42);')], $this->hashes());
    }

    public function testChangingOnlyTheAttributesLeavesTheHashAlone(): void
    {
        // The hash covers the body, so the tag is free to change — which is also why a lost
        // attribute produces no CSP violation and no clue that anything went wrong.
        $this->render('<script>answer(42);</script>');
        $parsed = $this->hashes();

        $this->render('<script>answer(42);</script>', ['type' => 'module']);

        $this->assertSame($parsed, $this->hashes());
    }

    // ── More than one script element, and everything around them ─────────────────────────────

    public function testEveryScriptInTheBufferIsEmittedAndHashed(): void
    {
        // It used to keep the first and return only that, so the second script and any markup
        // beside it were deleted from the page with nothing to show for it.
        $html = $this->render('<script>one();</script><script type="module">two();</script>');

        $this->assertStringContainsString('<script>one();</script>', $html);
        $this->assertStringContainsString('<script type="module">two();</script>', $html);
        $this->assertSame([$this->hashOf('one();'), $this->hashOf('two();')], $this->hashes());
    }

    public function testMarkupAroundAScriptSurvives(): void
    {
        $html = $this->render('<link rel="preload"><script>x();</script><!-- after -->');

        $this->assertSame('<link rel="preload"><script>x();</script><!-- after -->', $html);
    }

    public function testDeclaredAttributesApplyToEveryScriptInTheBuffer(): void
    {
        $html = $this->render('<script>one();</script><script>two();</script>', ['type' => 'module']);

        $this->assertSame(
            '<script type="module">one();</script><script type="module">two();</script>',
            $html
        );
    }

    // ── Buffers that are not what the caller expected ────────────────────────────────────────

    public function testABufferWithNoScriptComesBackWhole(): void
    {
        // Returning '' here would delete a template's output because it did not contain what
        // this class was looking for, which is the failure mode it exists to avoid.
        $html = $this->render('<p>nothing to see</p>');

        $this->assertSame('<p>nothing to see</p>', $html);
        $this->assertSame([], $this->hashes());
    }

    public function testAnEmptyScriptIsStillHashed(): void
    {
        $html = $this->render('<script></script>');

        $this->assertSame('<script></script>', $html);
        $this->assertSame([$this->hashOf('')], $this->hashes());
    }
}
