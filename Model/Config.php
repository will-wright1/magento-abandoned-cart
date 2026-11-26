<?php
/**
 * Abandoned Cart Configuration Model
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const XML_PATH_PREFIX = 'vanimal_abandonedcart/';

    // General settings
    private const XML_PATH_ENABLED = self::XML_PATH_PREFIX . 'general/enabled';
    private const XML_PATH_EMAIL1_DELAY = self::XML_PATH_PREFIX . 'general/email1_delay';
    private const XML_PATH_EMAIL2_DELAY = self::XML_PATH_PREFIX . 'general/email2_delay';
    private const XML_PATH_EMAIL3_DELAY = self::XML_PATH_PREFIX . 'general/email3_delay';
    private const XML_PATH_MIN_CART_VALUE = self::XML_PATH_PREFIX . 'general/min_cart_value';
    private const XML_PATH_SEND_WINDOW_START = self::XML_PATH_PREFIX . 'general/send_window_start';
    private const XML_PATH_SEND_WINDOW_END = self::XML_PATH_PREFIX . 'general/send_window_end';

    // Sender settings
    private const XML_PATH_SENDER_NAME = self::XML_PATH_PREFIX . 'general/sender_name';
    private const XML_PATH_SENDER_EMAIL = self::XML_PATH_PREFIX . 'general/sender_email';

    // Email template config paths
    private const XML_PATH_EMAIL1_TEMPLATE = self::XML_PATH_PREFIX . 'templates/email1_template';
    private const XML_PATH_EMAIL2_TEMPLATE = self::XML_PATH_PREFIX . 'templates/email2_template';
    private const XML_PATH_EMAIL3_TEMPLATE = self::XML_PATH_PREFIX . 'templates/email3_template';

    // Email 3 options
    private const XML_PATH_FREE_DELIVERY_ENABLED = self::XML_PATH_PREFIX . 'email3/free_delivery_enabled';

    // Default email template IDs (used as fallbacks)
    private const TEMPLATE_EMAIL_1 = 'vanimal_abandonedcart_email_1';
    private const TEMPLATE_EMAIL_2 = 'vanimal_abandonedcart_email_2';
    private const TEMPLATE_EMAIL_3 = 'vanimal_abandonedcart_email_3_standard';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isMailTransportEnabled(int $storeId): bool
    {
        return !$this->scopeConfig->isSetFlag('system/smtp/disable', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getEmail1DelayHours(?int $storeId = null): int
    {
        return (int) ($this->scopeConfig->getValue(
            self::XML_PATH_EMAIL1_DELAY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: 1);
    }

    public function getEmail2DelayHours(?int $storeId = null): int
    {
        return (int) ($this->scopeConfig->getValue(
            self::XML_PATH_EMAIL2_DELAY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: 24);
    }

    public function getEmail3DelayHours(?int $storeId = null): int
    {
        return (int) ($this->scopeConfig->getValue(
            self::XML_PATH_EMAIL3_DELAY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: 72);
    }

    public function getMinCartValue(?int $storeId = null): float
    {
        return (float) ($this->scopeConfig->getValue(
            self::XML_PATH_MIN_CART_VALUE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?? 0);
    }

    public function getSendWindowStart(?int $storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_SEND_WINDOW_START,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $value !== null ? (int) $value : 7;
    }

    public function getSendWindowEnd(?int $storeId = null): int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_SEND_WINDOW_END,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return $value !== null ? (int) $value : 20;
    }

    public function getSenderName(?int $storeId = null): string
    {
        return (string) ($this->scopeConfig->getValue(
            self::XML_PATH_SENDER_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: $this->scopeConfig->getValue(
            'trans_email/ident_general/name',
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function getSenderEmail(?int $storeId = null): string
    {
        $email = $this->scopeConfig->getValue(
            self::XML_PATH_SENDER_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if ($email) {
            return (string) $email;
        }

        // Fall back to general store email
        return (string) $this->scopeConfig->getValue(
            'trans_email/ident_general/email',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function isFreeDeliveryEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_FREE_DELIVERY_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get email template ID for a given stage.
     * Reads from admin config; falls back to hardcoded default.
     */
    public function getTemplateId(int $stage, ?int $storeId = null): string
    {
        $configPath = match ($stage) {
            1 => self::XML_PATH_EMAIL1_TEMPLATE,
            2 => self::XML_PATH_EMAIL2_TEMPLATE,
            3 => self::XML_PATH_EMAIL3_TEMPLATE,
            default => self::XML_PATH_EMAIL1_TEMPLATE,
        };

        $default = match ($stage) {
            1 => self::TEMPLATE_EMAIL_1,
            2 => self::TEMPLATE_EMAIL_2,
            3 => self::TEMPLATE_EMAIL_3,
            default => self::TEMPLATE_EMAIL_1,
        };

        return (string) ($this->scopeConfig->getValue(
            $configPath,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ) ?: $default);
    }

    /**
     * Get delay in hours for a given stage
     */
    public function getDelayForStage(int $stage, ?int $storeId = null): int
    {
        return match ($stage) {
            1 => $this->getEmail1DelayHours($storeId),
            2 => $this->getEmail2DelayHours($storeId),
            3 => $this->getEmail3DelayHours($storeId),
            default => $this->getEmail1DelayHours($storeId),
        };
    }

    /**
     * Check if the current store-local time is within the allowed sending window.
     */
    public function isWithinSendWindow(?int $storeId = null): bool
    {
        $start = $this->getSendWindowStart($storeId);
        $end = $this->getSendWindowEnd($storeId);

        // Get store timezone
        $timezone = (string) $this->scopeConfig->getValue(
            'general/locale/timezone',
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        try {
            $tz = new \DateTimeZone($timezone ?: 'UTC');
        } catch (\Exception) {
            $tz = new \DateTimeZone('UTC');
        }

        $now = new \DateTime('now', $tz);
        $currentHour = (int) $now->format('G');

        // If start < end: normal range (e.g. 7–20)
        // If start >= end: overnight range (e.g. 22–6)
        if ($start < $end) {
            return $currentHour >= $start && $currentHour < $end;
        }

        return $currentHour >= $start || $currentHour < $end;
    }
}
