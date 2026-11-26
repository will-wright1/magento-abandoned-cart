<?php
/**
 * Unsubscribe Controller (GET) — renders the unsubscribe page
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Controller\Cart;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\View\Result\PageFactory;
use Vanimal\AbandonedCart\Model\ResourceModel\Log as LogResource;
use Vanimal\AbandonedCart\Model\ResourceModel\Unsubscribe as UnsubscribeResource;

class Unsubscribe implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly PageFactory $pageFactory,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager,
        private readonly LogResource $logResource,
        private readonly UnsubscribeResource $unsubscribeResource
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create()
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Referrer-Policy', 'no-referrer', true)
            ->setPath('/');
        $logData = $this->logResource->loadByUnsubscribeToken($this->request->getParam('token'));

        if (!$logData) {
            $this->messageManager->addErrorMessage(__('Invalid or expired unsubscribe link.'));
            return $redirect;
        }

        if ($this->unsubscribeResource->isUnsubscribed($logData['customer_email'])) {
            $this->messageManager->addNoticeMessage(__('You are already unsubscribed from basket reminder emails.'));
            return $redirect;
        }

        // Render the unsubscribe confirmation page
        $page = $this->pageFactory->create()
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Referrer-Policy', 'no-referrer', true);
        $page->getConfig()->getTitle()->set(__('Unsubscribe from Basket Reminders'));
        return $page;
    }
}
