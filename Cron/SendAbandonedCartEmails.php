<?php
/**
 * Cron job to process and send abandoned cart emails
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Cron;

use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Vanimal\AbandonedCart\Model\Config;
use Vanimal\AbandonedCart\Model\EmailSender;
use Vanimal\AbandonedCart\Model\QuoteChecker;

class SendAbandonedCartEmails
{
    private const LOCK_NAME = 'vanimal_abandonedcart_cron';
    private const LOCK_TIMEOUT = 900; // 15 minutes
    private const BATCH_SIZE = 100;

    public function __construct(
        private readonly QuoteChecker $quoteChecker,
        private readonly EmailSender $emailSender,
        private readonly Config $config,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Execute the cron job.
     */
    public function execute(): void
    {
        // Prevent overlapping cron runs
        if (!$this->lockManager->lock(self::LOCK_NAME, self::LOCK_TIMEOUT)) {
            $this->logger->info('AbandonedCart: Cron already running, skipping');
            return;
        }

        try {
            // Always check for conversions regardless of send window
            $this->updateConversions();

            $this->processEmails();
        } catch (\Throwable $e) {
            $this->logger->error('AbandonedCart: Cron error: ' . $e->getMessage());
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }
    }

    /**
     * Process abandoned quotes and send due emails.
     */
    private function processEmails(): void
    {
        $quotes = $this->quoteChecker->getAbandonedQuotes();

        if (empty($quotes)) {
            return;
        }

        $this->logger->info(sprintf(
            'AbandonedCart: Found %d abandoned quotes to evaluate',
            count($quotes)
        ));

        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $processed = 0;
        $canSendByStore = [];

        foreach ($quotes as $quoteData) {
            if ($processed >= self::BATCH_SIZE) {
                $this->logger->info('AbandonedCart: Batch limit reached, stopping');
                break;
            }

            $storeId = (int) $quoteData['store_id'];

            $canSendByStore[$storeId] ??= $this->config->isEnabled($storeId)
                && $this->config->isMailTransportEnabled($storeId)
                && $this->config->isWithinSendWindow($storeId);
            if (!$canSendByStore[$storeId]) {
                continue;
            }

            // Determine which stages are due based on time elapsed
            $dueStages = $this->quoteChecker->getDueStages($quoteData, $storeId);

            foreach ($dueStages as $stage) {
                // Apply all suppression checks
                if (!$this->quoteChecker->isEligible($quoteData, $stage)) {
                    $skipped++;
                    continue;
                }

                $success = $this->emailSender->send($quoteData, $stage);

                if ($success) {
                    $sent++;
                } else {
                    $failed++;
                }

                $processed++;
            }
        }

        if ($sent > 0 || $failed > 0) {
            $this->logger->info(sprintf(
                'AbandonedCart: Completed — Sent: %d, Skipped: %d, Failed: %d',
                $sent,
                $skipped,
                $failed
            ));
        }
    }

    /**
     * Check for conversions and update log entries.
     */
    private function updateConversions(): void
    {
        $converted = $this->quoteChecker->markConversions();

        if ($converted > 0) {
            $this->logger->info(sprintf(
                'AbandonedCart: Marked %d log entries as converted',
                $converted
            ));
        }
    }
}
