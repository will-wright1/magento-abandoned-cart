<?php
/**
 * Abandoned Cart Log Model
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model;

use Magento\Framework\Model\AbstractModel;
use Vanimal\AbandonedCart\Model\ResourceModel\Log as ResourceModel;

class Log extends AbstractModel
{
    public const DELIVERY_PENDING = 'pending';
    public const DELIVERY_SENT = 'sent';
    public const DELIVERY_UNCONFIRMED = 'unconfirmed';

    protected $_eventPrefix = 'vanimal_abandonedcart_log';

    protected function _construct(): void
    {
        $this->_init(ResourceModel::class);
    }

    public function getLogId(): ?int
    {
        return $this->getData('log_id') ? (int) $this->getData('log_id') : null;
    }

    public function getQuoteId(): ?int
    {
        return $this->getData('quote_id') ? (int) $this->getData('quote_id') : null;
    }

    public function setQuoteId(int $quoteId): self
    {
        return $this->setData('quote_id', $quoteId);
    }

    public function getCustomerEmail(): ?string
    {
        return $this->getData('customer_email');
    }

    public function setCustomerEmail(string $email): self
    {
        return $this->setData('customer_email', $email);
    }

    public function getEmailStage(): int
    {
        return (int) $this->getData('email_stage');
    }

    public function setEmailStage(int $stage): self
    {
        return $this->setData('email_stage', $stage);
    }

    public function getSentAt(): ?string
    {
        return $this->getData('sent_at');
    }

    public function setSentAt(string $dateTime): self
    {
        return $this->setData('sent_at', $dateTime);
    }

    public function getCartValue(): float
    {
        return (float) $this->getData('cart_value');
    }

    public function setCartValue(float $value): self
    {
        return $this->setData('cart_value', $value);
    }

    public function getConverted(): bool
    {
        return (bool) $this->getData('converted');
    }

    public function setConverted(bool $converted): self
    {
        return $this->setData('converted', $converted ? 1 : 0);
    }

    public function getConvertedAt(): ?string
    {
        return $this->getData('converted_at');
    }

    public function setConvertedAt(string $dateTime): self
    {
        return $this->setData('converted_at', $dateTime);
    }

    public function getToken(): ?string
    {
        return $this->getData('token');
    }

    public function setToken(string $token): self
    {
        return $this->setData('token', $token);
    }
}
