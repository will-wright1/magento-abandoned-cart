<?php
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model;

class CartItemsRegistry
{
    public const PLACEHOLDER = 'VANIMAL_CART_ITEMS_HTML_PLACEHOLDER';

    private ?string $html = null;

    public function setHtml(string $html): void
    {
        $this->html = $html;
    }

    public function getHtml(): ?string
    {
        return $this->html;
    }

    public function clear(): void
    {
        $this->html = null;
    }
}
