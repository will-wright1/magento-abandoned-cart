<?php
/**
 * Service for sending abandoned cart recovery emails
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\App\Area;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Vanimal\AbandonedCart\Model\Log as LogModel;
use Vanimal\AbandonedCart\Model\ResourceModel\Log as LogResource;

class EmailSender
{
    public function __construct(
        private readonly TransportBuilder $transportBuilder,
        private readonly StateInterface $inlineTranslation,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly QuoteChecker $quoteChecker,
        private readonly LogFactory $logFactory,
        private readonly LogResource $logResource,
        private readonly ResourceConnection $resourceConnection,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ImageHelper $imageHelper,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger,
        private readonly CartItemsRegistry $cartItemsRegistry,
        private readonly EmailContent $emailContent
    ) {
    }

    /**
     * Send an abandoned cart email for a specific stage.
     *
     * @param array<string, mixed> $quoteData Quote row data
     * @param int $stage Email stage (1, 2, or 3)
     * @return bool Whether the email was sent successfully
     */
    public function send(array $quoteData, int $stage): bool
    {
        $quoteId = (int) $quoteData['entity_id'];
        $storeId = (int) $quoteData['store_id'];
        $email = $quoteData['customer_email'];
        $cartValue = (float) $quoteData['grand_total'];

        if (!$this->config->isMailTransportEnabled($storeId)) {
            return false;
        }

        $previousStoreId = (int) $this->storeManager->getStore()->getId();
        $attemptId = null;
        $this->inlineTranslation->suspend();
        try {
            $store = $this->storeManager->getStore($storeId);
            $this->storeManager->setCurrentStore($storeId);
            $items = $this->getCartItems($quoteId, $storeId);
            $token = bin2hex(random_bytes(32));
            $unsubscribeToken = bin2hex(random_bytes(32));
            $templateVars = $this->emailContent->getTemplateVars(
                $store,
                $quoteData,
                $items,
                $stage,
                $token,
                $unsubscribeToken
            );

            $transport = $this->transportBuilder
                ->setTemplateIdentifier($this->config->getTemplateId($stage, $storeId))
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
                ->addTo($email, $templateVars['customer_name'])
                ->getTransport();

            // The quote or its recipient's opt-out may have changed during rendering.
            if (!$this->quoteChecker->isEligible($quoteData, $stage)) {
                return false;
            }

            $record = $this->newDeliveryRecord($quoteId, $email, $stage, $cartValue, $token, $unsubscribeToken);
            if (!$this->logResource->reserveDelivery($record)) {
                return false;
            }
            $attemptId = $record->getLogId();
            if ($attemptId === null) {
                throw new \RuntimeException('Abandoned cart delivery reservation has no ID.');
            }

            $transport->sendMessage();
            $this->logResource->markDeliverySent($attemptId, $this->dateTime->gmtDate());

            $this->logger->info('AbandonedCart: Reminder sent.', ['quote_id' => $quoteId, 'stage' => $stage]);
            return true;
        } catch (\Throwable $e) {
            // A transport or database failure may occur after the provider accepts the email.
            if ($attemptId !== null) {
                try {
                    $this->logResource->markDeliveryUnconfirmed($attemptId);
                } catch (\Throwable $statusError) {
                    $this->logger->critical('AbandonedCart: Could not update pending delivery status.', [
                        'log_id' => $attemptId,
                        'error_type' => $statusError::class,
                    ]);
                }
            }

            $this->logger->error(
                $attemptId === null
                    ? 'AbandonedCart: Could not prepare reminder for delivery.'
                    : 'AbandonedCart: Reminder delivery could not be confirmed.',
                ['quote_id' => $quoteId, 'stage' => $stage, 'log_id' => $attemptId, 'error_type' => $e::class]
            );
            return false;
        } finally {
            $this->cartItemsRegistry->clear();
            $this->inlineTranslation->resume();
            $this->storeManager->setCurrentStore($previousStoreId);
        }
    }

    /**
     * Get cart items with product details for email template.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getCartItems(int $quoteId, int $storeId): array
    {
        $connection = $this->resourceConnection->getConnection();
        $quoteItemTable = $this->resourceConnection->getTableName('quote_item');

        $select = $connection->select()
            ->from($quoteItemTable, [
                'product_id',
                'name',
                'qty',
                'row_total',
            ])
            ->where('quote_id = ?', $quoteId)
            ->where('parent_item_id IS NULL'); // Skip child items of configurables

        $items = $connection->fetchAll($select);

        foreach ($items as &$item) {
            try {
                $product = $this->productRepository->getById((int) $item['product_id'], false, $storeId);
                $item['image_url'] = $this->imageHelper->init($product, 'product_thumbnail_image')
                    ->setImageFile($product->getThumbnail())
                    ->resize(120, 120)
                    ->getUrl();
            } catch (NoSuchEntityException $e) {
                // Deleted products can still be displayed using the quote item name.
            }
        }
        unset($item);

        return $items;
    }

    private function newDeliveryRecord(
        int $quoteId,
        string $email,
        int $stage,
        float $cartValue,
        string $token,
        string $unsubscribeToken
    ): LogModel {
        $entry = $this->logFactory->create();
        $entry->setQuoteId($quoteId);
        $entry->setCustomerEmail(strtolower($email));
        $entry->setEmailStage($stage);
        $entry->setSentAt($this->dateTime->gmtDate());
        $entry->setCartValue($cartValue);
        $entry->setToken($token);
        $entry->setData('unsubscribe_token', $unsubscribeToken);
        return $entry;
    }
}
