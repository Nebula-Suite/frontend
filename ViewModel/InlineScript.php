<?php

declare(strict_types=1);

namespace Nebula\CspUtilities\ViewModel;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * FPC-safe, ergonomic CSP inline <script> for templates.
 *
 * Lets a template author write a NORMAL, editor-highlighted <script> block
 * instead of passing JavaScript to $secureRenderer->renderTag() as a PHP string.
 * begin() opens an output buffer; end() captures each <script>…</script>,
 * registers a content HASH with the CSP policy, and re-emits the tag.
 *
 * Why not just $secureRenderer->renderTag('script', …)? Magento's InlineUtil
 * allows inline <script> by a per-request NONCE (Helper/InlineUtil.php:215) — and
 * nonces are stripped from full-page cache, so a cached page's baked-in nonce no
 * longer matches the header and the script is blocked under enforce. This wrapper
 * registers the sha256 hash itself — the same DynamicCollector path Magento uses
 * for styles — so the allowance is content-derived and deterministic.
 *
 * A hash registered that way is NOT enough on its own: DynamicCollector lives for
 * one request, and a full-page-cache hit never renders the template, so the hash
 * is never registered and the header loses it. Styles hit the same gap (core only
 * replays them for block_html). Plugin\PageCachePolicies closes it for the
 * built-in cache by storing the page's dynamic policies inside the page's own FPC
 * entry and replaying them on a hit, so a hit carries exactly the hashes its miss
 * produced and nothing from other pages. See docs/nft-csp-posture.html.
 *
 * Usage (the block/partial must expose this view model):
 *   <?php $inline->begin(); ?>
 *   <script>
 *     (function () { ... readable, highlighted JS ... })();
 *   </script>
 *   <?= $inline->end() ?>
 *
 * **Declare attributes rather than relying on them being read back.** The tag is
 * re-emitted from parsed markup, and markup is the one input this class does not
 * control:
 *
 *   <?php $inline->begin(['type' => 'module']); ?>
 *
 * Anything passed there replaces the attributes on every script element in the
 * buffer, and nothing is parsed. That is the supported route for a script whose
 * `type` decides whether it runs at all, because a lost `type="module"` turns a
 * module into a classic script and its `import` statements fail with no CSP
 * violation, no PHP error and a page that looks right.
 *
 * **More than one script element is supported.** Every one in the buffer is
 * hashed and re-emitted in place, and everything around them passes through
 * untouched. It used to keep the first and silently drop the rest of the buffer,
 * surrounding markup included.
 */
class InlineScript implements ArgumentInterface
{
    /**
     * A <script> element: its attribute region, then its body.
     *
     * The attribute region skips over quoted sections so a `>` inside an attribute
     * value does not end the tag early.
     */
    private const SCRIPT = '/<script\b((?:"[^"]*"|\'[^\']*\'|[^>])*)>(.*?)<\/script>/is';

    /**
     * One attribute: a name, then optionally `=` and a double-quoted, single-quoted
     * or unquoted value. The optional value is what makes `defer` and `async`
     * survive; a name-only pattern lost them, and a double-quote-only pattern lost
     * every single-quoted and unquoted attribute along with them.
     */
    private const ATTRIBUTE = '/([A-Za-z_:][\w:.\-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/';

    /** @var array<string, string|true> attributes declared by the current begin() */
    private array $declared = [];

    public function __construct(
        private readonly DynamicCollector $dynamicCollector
    ) {
    }

    /**
     * Start capturing the inline <script> block.
     *
     * @param array<string, string|true> $attributes attributes for the emitted tag.
     *        `true` renders a boolean attribute. Given, nothing is parsed from the
     *        captured markup, so the tag cannot lose an attribute to a quoting form.
     */
    public function begin(array $attributes = []): void
    {
        $this->declared = $attributes;
        ob_start();
    }

    /**
     * Close the buffer, whitelist every captured script by content hash, and return
     * the buffer with those scripts re-emitted.
     */
    public function end(): string
    {
        $captured = ob_get_clean();
        $declared = $this->declared;
        $this->declared = [];

        if ($captured === false) {
            return '';
        }

        // A buffer with no script element comes back unchanged rather than empty:
        // dropping a template's output because it did not contain what was expected
        // is the failure this class exists to avoid.
        return (string) preg_replace_callback(
            self::SCRIPT,
            function (array $match) use ($declared): string {
                $body = trim($match[2]);
                $this->whitelistHash($body);

                return $this->renderScriptTag(
                    $declared !== [] ? $declared : $this->parseAttributes($match[1]),
                    $body
                );
            },
            $captured
        );
    }

    /** Add a sha256 content hash to the script-src policy (FPC-safe, mirrors InlineUtil's style path). */
    private function whitelistHash(string $body): void
    {
        $this->dynamicCollector->add(
            new FetchPolicy(
                'script-src',
                false,
                [],
                [],
                false,
                false,
                false,
                [],
                [base64_encode(hash('sha256', $body, true)) => 'sha256']
            )
        );
    }

    /**
     * @param array<string, string|true> $attributes
     */
    private function renderScriptTag(array $attributes, string $body): string
    {
        $rendered = '';
        foreach ($attributes as $name => $value) {
            $rendered .= $value === true
                ? ' ' . $name
                : ' ' . $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
        }

        // The body is emitted exactly as it was hashed. Anything that alters it here
        // — escaping, re-indenting, a trailing newline — invalidates the hash and the
        // browser blocks the script with the policy still looking correct.
        return '<script' . $rendered . '>' . $body . '</script>';
    }

    /**
     * Read the attributes off a captured tag.
     *
     * Values are decoded to plain PHP strings, because the renderer escapes and the
     * captured text is already escaped: passing it through twice turned `a&amp;b`
     * into `a&amp;amp;b`. Decoding here means one escaping path for both parsed and
     * declared attributes.
     *
     * A repeated name keeps the first occurrence, which is what a browser does.
     *
     * @return array<string, string|true>
     */
    private function parseAttributes(string $raw): array
    {
        $attributes = [];

        if (!preg_match_all(self::ATTRIBUTE, $raw, $matches, PREG_SET_ORDER)) {
            return $attributes;
        }

        foreach ($matches as $attribute) {
            $name = $attribute[1];

            if (array_key_exists($name, $attributes)) {
                continue;
            }

            // Which group carried the value tells the quoting form apart from a
            // boolean attribute, which has no group at all.
            $value = $attribute[2] ?? '';
            if (($attribute[3] ?? '') !== '') {
                $value = $attribute[3];
            }
            if (($attribute[4] ?? '') !== '') {
                $value = $attribute[4];
            }

            $attributes[$name] = count($attribute) > 2
                ? htmlspecialchars_decode($value, ENT_QUOTES)
                : true;
        }

        return $attributes;
    }
}
