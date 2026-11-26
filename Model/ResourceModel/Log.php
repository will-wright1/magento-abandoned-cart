<?php
/**
 * Abandoned Cart Log Resource Model
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model\ResourceModel;

use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Vanimal\AbandonedCart\Model\Log as LogModel;

class Log extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('vanimal_abandonedcart_log', 'log_id');
    }

    /**
     * Check if a stage has a previous delivery record, including pending and unconfirmed sends.
     */
    public function hasStageRecord(int $quoteId, int $stage): bool
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['log_id'])
            ->where('quote_id = ?', $quoteId)
            ->where('email_stage = ?', $stage)
            ->limit(1);

        return (bool) $connection->fetchOne($select);
    }

    /**
     * Save the tokens before contacting the mail transport. The unique key only
     * applies to new rows, so historic duplicates and their links remain valid.
     */
    public function reserveDelivery(LogModel $entry): bool
    {
        $quoteId = (int) $entry->getQuoteId();
        $stage = $entry->getEmailStage();
        if ($this->hasStageRecord($quoteId, $stage)) {
            return false;
        }

        $entry->setData('delivery_key', $quoteId . ':' . $stage);
        $entry->setData('delivery_status', LogModel::DELIVERY_PENDING);
        try {
            $this->save($entry);
        } catch (AlreadyExistsException $e) {
            return false;
        }

        return true;
    }

    public function markDeliverySent(int $logId, string $sentAt): void
    {
        $updated = $this->getConnection()->update(
            $this->getMainTable(),
            ['delivery_status' => LogModel::DELIVERY_SENT, 'sent_at' => $sentAt],
            ['log_id = ?' => $logId, 'delivery_status = ?' => LogModel::DELIVERY_PENDING]
        );
        if ($updated !== 1) {
            throw new \RuntimeException('Pending abandoned cart delivery record was not updated.');
        }
    }

    public function markDeliveryUnconfirmed(int $logId): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['delivery_status' => LogModel::DELIVERY_UNCONFIRMED],
            ['log_id = ?' => $logId, 'delivery_status = ?' => LogModel::DELIVERY_PENDING]
        );
    }

    /**
     * Get the sent_at timestamp for a specific stage of a quote.
     * Returns null if the stage has not been sent.
     */
    public function getStageSentAt(int $quoteId, int $stage): ?string
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['sent_at'])
            ->where('quote_id = ?', $quoteId)
            ->where('email_stage = ?', $stage)
            ->where('delivery_status = ?', LogModel::DELIVERY_SENT)
            ->order('sent_at ASC')
            ->limit(1);

        $result = $connection->fetchOne($select);

        return $result !== false ? (string) $result : null;
    }

    public function loadByToken(mixed $token): array
    {
        return $this->findByToken('token', $token);
    }

    public function loadByUnsubscribeToken(mixed $token): array
    {
        $entry = $this->findByToken('unsubscribe_token', $token);
        if ($entry) {
            return $entry;
        }

        $legacyEntry = $this->loadByToken($token);
        return isset($legacyEntry['unsubscribe_token']) ? [] : $legacyEntry;
    }

    private function findByToken(string $column, mixed $token): array
    {
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/', $token)) {
            return [];
        }

        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where($column . ' = ?', $token)
            ->limit(1);

        return $connection->fetchRow($select) ?: [];
    }

    /**
     * Mark log entries as converted for a given email address
     * where quote was updated after a certain date
     */
    public function markConvertedByEmail(string $email, string $convertedAt): int
    {
        $connection = $this->getConnection();

        return $connection->update(
            $this->getMainTable(),
            [
                'converted' => 1,
                'converted_at' => $convertedAt,
            ],
            [
                'customer_email = ?' => $email,
                'converted = ?' => 0,
                'delivery_status = ?' => LogModel::DELIVERY_SENT,
            ]
        );
    }
}
