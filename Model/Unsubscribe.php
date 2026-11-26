<?php
/**
 * Abandoned Cart Unsubscribe Model
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model;

use Magento\Framework\Model\AbstractModel;
use Vanimal\AbandonedCart\Model\ResourceModel\Unsubscribe as ResourceModel;

class Unsubscribe extends AbstractModel
{
    public const REASONS = [
        'already_purchased' => 'I already purchased',
        'not_interested' => 'I\'m not interested',
        'too_many_emails' => 'Too many emails',
        'other' => 'Other',
    ];

    protected $_eventPrefix = 'vanimal_abandonedcart_unsubscribe';

    protected function _construct(): void
    {
        $this->_init(ResourceModel::class);
    }

    public function getCustomerEmail(): ?string
    {
        return $this->getData('customer_email');
    }

    public function setCustomerEmail(string $email): self
    {
        return $this->setData('customer_email', $email);
    }

    public function getReason(): ?string
    {
        return $this->getData('reason');
    }

    public function setReason(?string $reason): self
    {
        return $this->setData('reason', $reason);
    }

    public function getUnsubscribedAt(): ?string
    {
        return $this->getData('unsubscribed_at');
    }
}
