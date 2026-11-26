<?php
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Plugin;

use Magento\Email\Model\Template\Filter;
use Vanimal\AbandonedCart\Model\CartItemsRegistry;

class TemplateFilterPlugin
{
    public function __construct(
        private readonly CartItemsRegistry $registry
    ) {
    }

    public function afterFilter(Filter $subject, string $result): string
    {
        $html = $this->registry->getHtml();

        if ($html !== null && str_contains($result, CartItemsRegistry::PLACEHOLDER)) {
            $result = str_replace(CartItemsRegistry::PLACEHOLDER, $html, $result);
            $this->registry->clear();
        }

        return $result;
    }
}
