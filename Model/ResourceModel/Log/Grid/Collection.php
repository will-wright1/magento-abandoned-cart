<?php
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model\ResourceModel\Log\Grid;

use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

class Collection extends SearchResult
{
    protected function _initSelect(): self
    {
        parent::_initSelect();

        // Only expose columns used by the grid and its export.
        $this->addFieldToSelect([
            'log_id',
            'quote_id',
            'customer_email',
            'email_stage',
            'delivery_status',
            'sent_at',
            'cart_value',
            'converted',
            'converted_at',
        ]);

        return $this;
    }
}
