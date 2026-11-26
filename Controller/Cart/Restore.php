<?php
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Controller\Cart;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Account\Redirect as AccountRedirect;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Vanimal\AbandonedCart\Model\ResourceModel\Log as LogResource;

class Restore implements HttpGetActionInterface
{
    private const LINK_LIFETIME = 7 * 86400;

    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager,
        private readonly LogResource $logResource,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly CheckoutSession $checkoutSession,
        private readonly CustomerSession $customerSession,
        private readonly AccountRedirect $accountRedirect,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Redirect
    {
        $redirect = $this->redirectFactory->create()
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Referrer-Policy', 'no-referrer', true);
        $token = $this->request->getParam('token');

        try {
            $entry = $this->logResource->loadByToken($token);
            if (!$entry || strtotime($entry['sent_at'] . ' UTC') < time() - self::LINK_LIFETIME) {
                return $this->unavailable($redirect);
            }

            $quoteId = (int) $entry['quote_id'];
            $quote = $this->cartRepository->getActive($quoteId);
            $store = $this->storeManager->getStore();
            $quoteStore = $this->storeManager->getStore($quote->getStoreId());
            $recipient = $entry['customer_email'];

            if ((int) $store->getWebsiteId() !== (int) $quoteStore->getWebsiteId()
                || (int) $quote->getItemsCount() < 1
                || strcasecmp($recipient, (string) $quote->getCustomerEmail()) !== 0
            ) {
                return $this->unavailable($redirect);
            }

            $ownerId = (int) $quote->getCustomerId();
            $customerId = (int) $this->customerSession->getCustomerId();
            if ($ownerId && !$customerId) {
                $returnUrl = $store->getUrl('abandonedcart/cart/restore', [
                    '_secure' => $store->isFrontUrlSecure(),
                    '_nosid' => true,
                    '_query' => ['token' => $token],
                ]);
                $this->accountRedirect->clearRedirectCookie();
                $this->customerSession->setBeforeAuthUrl($returnUrl);
                $this->customerSession->setAfterAuthUrl($returnUrl);
                $this->messageManager->addNoticeMessage(__('Sign in to restore your cart.'));
                return $redirect->setPath('customer/account/login');
            }

            if (($ownerId && $ownerId !== $customerId)
                || ($customerId && strcasecmp(
                    $recipient,
                    (string) $this->customerSession->getCustomerData()->getEmail()
                ) !== 0)
            ) {
                return $this->unavailable($redirect);
            }

            $this->checkoutSession->setQuoteId($quoteId);
            $this->logger->info('AbandonedCart: Cart restored.', ['quote_id' => $quoteId]);

            return $redirect->setPath('checkout/cart');
        } catch (NoSuchEntityException $e) {
            return $this->unavailable($redirect);
        } catch (\Exception $e) {
            $this->logger->error('AbandonedCart: Cart recovery failed.', [
                'quote_id' => $quoteId ?? null,
                'error_type' => $e::class,
            ]);
            return $this->unavailable($redirect);
        }
    }

    private function unavailable(Redirect $redirect): Redirect
    {
        $this->messageManager->addNoticeMessage(__('This cart link has expired or is no longer valid.'));
        return $redirect->setPath('/');
    }
}
