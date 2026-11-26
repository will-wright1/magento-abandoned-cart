<?php
/**
 * Unsubscribe page block
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Block;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Vanimal\AbandonedCart\Model\Unsubscribe as UnsubscribeModel;

class Unsubscribe extends Template
{
    public function __construct(
        Context $context,
        private readonly RequestInterface $request,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get the token from the current request
     */
    public function getToken(): string
    {
        return (string) $this->request->getParam('token');
    }

    /**
     * Get the form action URL
     */
    public function getFormActionUrl(): string
    {
        return $this->getUrl('abandonedcart/cart/unsubscribePost');
    }

    /**
     * Get unsubscribe reason options
     *
     * @return array<string, string>
     */
    public function getReasonOptions(): array
    {
        return ['' => 'Please select a reason (optional)'] + UnsubscribeModel::REASONS;
    }
}
