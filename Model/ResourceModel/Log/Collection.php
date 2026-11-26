<?php
/**
 * Abandoned Cart Log Collection
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model\ResourceModel\Log;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vanimal\AbandonedCart\Model\Log;
use Vanimal\AbandonedCart\Model\ResourceModel\Log as ResourceModel;

class Collection extends AbstractCollection
{
    protected $_eventPrefix = 'vanimal_abandonedcart_log_collection';
    protected $_idFieldName = 'log_id';

    protected function _construct(): void
    {
        $this->_init(Log::class, ResourceModel::class);
    }

    /**
     * Filter unconverted entries
     */
    public function addUnconvertedFilter(): self
    {
        $this->addFieldToFilter('converted', 0);
        return $this;
    }

    /**
     * Filter by quote ID
     */
    public function addQuoteFilter(int $quoteId): self
    {
        $this->addFieldToFilter('quote_id', $quoteId);
        return $this;
    }

    /**
     * Filter by customer email
     */
    public function addEmailFilter(string $email): self
    {
        $this->addFieldToFilter('customer_email', $email);
        return $this;
    }
}
