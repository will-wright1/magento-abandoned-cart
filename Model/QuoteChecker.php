<?php
/**
 * Service to check quote eligibility for abandoned cart emails
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Vanimal\AbandonedCart\Model\ResourceModel\Log as LogResource;
use Vanimal\AbandonedCart\Model\ResourceModel\Unsubscribe as UnsubscribeResource;

class QuoteChecker
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly LogResource $logResource,
        private readonly UnsubscribeResource $unsubscribeResource,
        private readonly Config $config,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Get abandoned quotes eligible for email sending.
     *
     * Returns quotes that are:
     * - Active (is_active = 1)
     * - Have items (items_count > 0)
     * - Have a customer email
     * - Were updated within the lookback window (7 days)
     * - Have a grand total > 0
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAbandonedQuotes(): array
    {
        $connection = $this->resourceConnection->getConnection();
        $quoteTable = $this->resourceConnection->getTableName('quote');

        $lookbackDate = date('Y-m-d H:i:s', strtotime('-7 days'));

        $quoteAddressTable = $this->resourceConnection->getTableName('quote_address');

        $select = $connection->select()
            ->from(
                ['q' => $quoteTable],
                [
                    'entity_id',
                    'customer_email',
                    'customer_firstname',
                    'customer_lastname',
                    'grand_total',
                    'base_grand_total',
                    'quote_currency_code',
                    'subtotal',
                    'coupon_code',
                    'updated_at',
                    'store_id',
                    'items_count',
                    'is_virtual',
                ]
            )
            ->joinLeft(
                ['qa' => $quoteAddressTable],
                "qa.quote_id = q.entity_id AND qa.address_type = CASE WHEN q.is_virtual = 1 THEN 'billing' ELSE 'shipping' END",
                [
                    'shipping_amount' => 'qa.shipping_amount',
                    'shipping_method' => 'qa.shipping_method',
                    'discount_amount' => 'qa.discount_amount',
                    'tax_amount'      => 'qa.tax_amount',
                ]
            )
            ->where('q.is_active = ?', 1)
            ->where('q.items_count > ?', 0)
            ->where('q.customer_email IS NOT NULL')
            ->where('q.customer_email != ?', '')
            ->where('q.grand_total > ?', 0)
            ->where('q.updated_at >= ?', $lookbackDate)
            ->where('q.updated_at <= ?', $this->dateTime->gmtDate());

        return $connection->fetchAll($select);
    }

    /**
     * Determine which email stages are due for a given quote.
     *
     * Stage 1: due when quote updated_at is older than the stage 1 delay.
     * Stage 2: due when stage 1 was sent AND stage 1 sent_at is older than the stage 2 delay.
     * Stage 3: due when stage 2 was sent AND stage 2 sent_at is older than the stage 3 delay.
     *
     * Only one stage can be due at a time — the earliest unsent stage that meets its criteria.
     *
     * @return int[] Array of stage numbers that are due (at most one)
     */
    public function getDueStages(array $quoteData, ?int $storeId = null): array
    {
        $quoteId = (int) $quoteData['entity_id'];
        $now = strtotime($this->dateTime->gmtDate());

        // Stage 1: gated on quote abandonment time
        $stage1SentAt = $this->logResource->getStageSentAt($quoteId, 1);

        if ($stage1SentAt === null) {
            // Stage 1 not yet sent — check if quote is old enough
            $updatedAt = strtotime($quoteData['updated_at']);
            $requiredDelay = $this->config->getDelayForStage(1, $storeId);
            $elapsedHours = ($now - $updatedAt) / 3600;

            if ($elapsedHours >= $requiredDelay) {
                return [1];
            }

            return [];
        }

        // Stage 2: gated on stage 1 sent_at
        $stage2SentAt = $this->logResource->getStageSentAt($quoteId, 2);

        if ($stage2SentAt === null) {
            $requiredDelay = $this->config->getDelayForStage(2, $storeId);
            $elapsedSinceStage1 = ($now - strtotime($stage1SentAt)) / 3600;

            if ($elapsedSinceStage1 >= $requiredDelay) {
                return [2];
            }

            return [];
        }

        // Stage 3: gated on stage 2 sent_at
        $stage3SentAt = $this->logResource->getStageSentAt($quoteId, 3);

        if ($stage3SentAt === null) {
            $requiredDelay = $this->config->getDelayForStage(3, $storeId);
            $elapsedSinceStage2 = ($now - strtotime($stage2SentAt)) / 3600;

            if ($elapsedSinceStage2 >= $requiredDelay) {
                return [3];
            }

            return [];
        }

        // All 3 stages already sent
        return [];
    }

    /**
     * Check if a quote is eligible for sending (all suppression checks).
     */
    public function isEligible(array $quoteData, int $stage): bool
    {
        $email = $quoteData['customer_email'];
        $quoteId = (int) $quoteData['entity_id'];
        $storeId = (int) $quoteData['store_id'];

        // 1. Check minimum cart value
        $minCartValue = $this->config->getMinCartValue($storeId);
        if ($minCartValue > 0 && (float) $quoteData['base_grand_total'] < $minCartValue) {
            return false;
        }

        // 2. Check if unsubscribed
        if ($this->unsubscribeResource->isUnsubscribed($email)) {
            return false;
        }

        // 3. Suppress a stage with any recorded delivery attempt.
        if ($this->logResource->hasStageRecord($quoteId, $stage)) {
            return false;
        }

        if (!$this->isCurrentQuote($quoteData)) {
            return false;
        }

        // 4. Check if an order exists for this email placed after quote updated_at
        if ($this->hasOrderSinceQuoteUpdate($email, $quoteData['updated_at'])) {
            return false;
        }

        return true;
    }

    private function isCurrentQuote(array $quoteData): bool
    {
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName('quote'), ['entity_id'])
            ->where('entity_id = ?', (int) $quoteData['entity_id'])
            ->where('store_id = ?', (int) $quoteData['store_id'])
            ->where('is_active = ?', 1)
            ->where('items_count > ?', 0)
            ->where('updated_at = ?', $quoteData['updated_at'])
            ->where('customer_email = ?', $quoteData['customer_email']);

        return (bool) $connection->fetchOne($select);
    }

    /**
     * Check if an order was placed by this email after the given date.
     */
    public function hasOrderSinceQuoteUpdate(string $email, string $updatedAt): bool
    {
        $connection = $this->resourceConnection->getConnection();
        $orderTable = $this->resourceConnection->getTableName('sales_order');

        $select = $connection->select()
            ->from($orderTable, ['entity_id'])
            ->where('customer_email = ?', $email)
            ->where('created_at > ?', $updatedAt)
            ->limit(1);

        return (bool) $connection->fetchOne($select);
    }

    /**
     * Find log entries where the customer has since placed an order,
     * and mark them as converted.
     */
    public function markConversions(): int
    {
        $connection = $this->resourceConnection->getConnection();
        $logTable = $this->resourceConnection->getTableName('vanimal_abandonedcart_log');
        $orderTable = $this->resourceConnection->getTableName('sales_order');

        // Find unconverted log entries where a matching order now exists
        $select = $connection->select()
            ->from(['log' => $logTable], ['log_id', 'customer_email'])
            ->joinInner(
                ['order' => $orderTable],
                'log.customer_email = order.customer_email AND order.created_at > log.sent_at',
                []
            )
            ->where('log.converted = ?', 0)
            ->where('log.delivery_status = ?', Log::DELIVERY_SENT);

        $rows = $connection->fetchAll($select);

        if (empty($rows)) {
            return 0;
        }

        $logIds = array_column($rows, 'log_id');
        $now = $this->dateTime->gmtDate();

        return $connection->update(
            $logTable,
            [
                'converted' => 1,
                'converted_at' => $now,
            ],
            ['log_id IN (?)' => $logIds]
        );
    }
}
