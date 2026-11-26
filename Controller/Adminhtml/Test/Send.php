<?php
/**
 * Admin controller to send test abandoned cart emails with dummy data.
 * Sends all 3 stages to the currently logged-in admin user's email.
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Controller\Adminhtml\Test;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Area;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Vanimal\AbandonedCart\Model\CartItemsRegistry;
use Vanimal\AbandonedCart\Model\Config;
use Vanimal\AbandonedCart\Model\EmailContent;

class Send extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vanimal_AbandonedCart::config';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly AdminSession $adminSession,
        private readonly TransportBuilder $transportBuilder,
        private readonly StateInterface $inlineTranslation,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
        private readonly CartItemsRegistry $cartItemsRegistry,
        private readonly EmailContent $emailContent
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create();
        $previousStoreId = (int) $this->storeManager->getStore()->getId();

        $this->inlineTranslation->suspend();
        try {
            $admin = $this->adminSession->getUser();
            if (!$admin) {
                return $result->setData([
                    'success' => false,
                    'message' => 'Could not determine admin user.',
                ]);
            }

            $recipientEmail = $admin->getEmail();
            $recipientName = trim($admin->getFirstName() . ' ' . $admin->getLastName());
            $store = $this->storeManager->getDefaultStoreView();
            $storeId = (int) $store->getId();
            if (!$this->config->isMailTransportEnabled($storeId)) {
                return $result->setData([
                    'success' => false,
                    'message' => (string) __('Magento email delivery is disabled for the default store view.'),
                ]);
            }
            $this->storeManager->setCurrentStore($storeId);

            $items = [
                ['name' => 'Sample product', 'qty' => 1, 'row_total' => 29.99],
                ['name' => 'Sample accessory', 'qty' => 2, 'row_total' => 19.00],
            ];
            $cart = [
                'customer_firstname' => $admin->getFirstName(),
                'customer_lastname' => $admin->getLastName(),
                'customer_email' => $recipientEmail,
                'quote_currency_code' => $store->getDefaultCurrencyCode(),
                'subtotal' => 48.99,
                'grand_total' => 48.99,
            ];
            $token = 'test_' . bin2hex(random_bytes(8));
            $sentCount = 0;

            foreach ([1, 2, 3] as $stage) {
                $templateId = $this->config->getTemplateId($stage, $storeId);
                $templateVars = $this->emailContent->getTemplateVars($store, $cart, $items, $stage, $token);

                $transport = $this->transportBuilder
                    ->setTemplateIdentifier($templateId)
                    ->setTemplateOptions([
                        'area' => Area::AREA_FRONTEND,
                        'store' => $storeId,
                    ])
                    ->setTemplateVars($templateVars)
                    ->setFromByScope(
                        [
                            'name' => $this->config->getSenderName($storeId),
                            'email' => $this->config->getSenderEmail($storeId),
                        ],
                        $storeId
                    )
                    ->addTo($recipientEmail, $recipientName)
                    ->getTransport();

                $transport->sendMessage();
                $this->cartItemsRegistry->clear();

                $sentCount++;
            }

            $this->logger->info(sprintf(
                'AbandonedCart: Test emails (%d stages) sent to %s',
                $sentCount,
                $recipientEmail
            ));

            return $result->setData([
                'success' => true,
                'message' => sprintf(
                    'All %d test emails sent to %s. Check your inbox.',
                    $sentCount,
                    $recipientEmail
                ),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('AbandonedCart: Test send error: ' . $e->getMessage());

            return $result->setData([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ]);
        } finally {
            $this->cartItemsRegistry->clear();
            $this->inlineTranslation->resume();
            $this->storeManager->setCurrentStore($previousStoreId);
        }
    }
}
