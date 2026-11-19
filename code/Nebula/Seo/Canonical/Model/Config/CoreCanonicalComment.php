<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Config;

use Magento\Backend\Model\UrlInterface;
use Magento\Config\Model\Config\CommentInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;

/**
 * The note under core's canonical fields. It links to the Nebula Canonical & Hreflang settings
 * only where that Pro section exists, so Free never shows a dead link.
 */
class CoreCanonicalComment implements CommentInterface
{
    public const PRO_SECTION = 'nebula_canonical_hreflang';

    public function __construct(
        private readonly Structure $structure,
        private readonly UrlInterface $url,
        private readonly RequestInterface $request,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @param string $elementValue
     * @return string
     */
    public function getCommentText($elementValue): string
    {
        // Structure answers an unknown section with an empty element that has an id but no label.
        if ($this->structure->getElement(self::PRO_SECTION)->getLabel() === '') {
            return $this->escaper->escapeHtml(
                (string) __('Managed by Nebula SEO: one canonical tag per page, this setting is not used.')
            );
        }

        $params = ['section' => self::PRO_SECTION];
        foreach (['website', 'store'] as $scope) {
            $id = $this->request->getParam($scope);
            if ($id !== null && $id !== '') {
                $params[$scope] = $id;
            }
        }

        return sprintf(
            '%s <a href="%s">%s</a>',
            $this->escaper->escapeHtml(
                (string) __('Managed by Nebula SEO: one canonical tag per page, this setting is not used.')
            ),
            $this->escaper->escapeUrl($this->url->getUrl('adminhtml/system_config/edit', $params)),
            $this->escaper->escapeHtml((string) __('Open the canonical settings'))
        );
    }
}
