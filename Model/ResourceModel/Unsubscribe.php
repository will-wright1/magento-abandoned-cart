<?php
/**
 * Abandoned Cart Unsubscribe Resource Model
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Unsubscribe extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('vanimal_abandonedcart_unsubscribe', 'unsubscribe_id');
    }

    /**
     * Check if an email address is unsubscribed
     */
    public function isUnsubscribed(string $email): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['unsubscribe_id'])
            ->where('customer_email = ?', strtolower($email))
            ->limit(1);

        return (bool) $connection->fetchOne($select);
    }
}
