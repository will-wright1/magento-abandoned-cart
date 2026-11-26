<?php
/**
 * Abandoned Cart Unsubscribe Collection
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model\ResourceModel\Unsubscribe;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Vanimal\AbandonedCart\Model\Unsubscribe;
use Vanimal\AbandonedCart\Model\ResourceModel\Unsubscribe as ResourceModel;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'unsubscribe_id';

    protected function _construct(): void
    {
        $this->_init(Unsubscribe::class, ResourceModel::class);
    }
}
