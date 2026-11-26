<?php
/**
 * AJAX endpoint to capture guest email on checkout and save it to the active quote.
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Controller\Cart;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Vanimal\AbandonedCart\Model\Config;

class CaptureEmail implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly CheckoutSession $checkoutSession,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly FormKeyValidator $formKeyValidator,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): ResultInterface
    {
        $result = $this->jsonFactory->create();

        if (!$this->config->isEnabled((int) $this->storeManager->getStore()->getId())
            || !is_string($this->request->getParam('form_key'))
            || !$this->formKeyValidator->validate($this->request)
        ) {
            return $result->setData(['success' => false]);
        }

        $input = $this->request->getParam('email');
        $email = is_string($input) ? trim($input) : '';
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $result->setData(['success' => false]);
        }

        try {
            $quote = $this->checkoutSession->getQuote();

            if (!$quote->getId() || !$quote->getIsActive() || $quote->getCustomerId() || $quote->getItemsCount() < 1) {
                return $result->setData(['success' => false]);
            }

            // Only update if the quote doesn't already have this email
            if (strtolower($quote->getCustomerEmail() ?? '') !== strtolower($email)) {
                $quote->setCustomerEmail($email);
                $this->cartRepository->save($quote);
            }

            return $result->setData(['success' => true]);
        } catch (\Exception $e) {
            $this->logger->error('AbandonedCart: CaptureEmail error: ' . $e->getMessage());
            return $result->setData(['success' => false]);
        }
    }
}
