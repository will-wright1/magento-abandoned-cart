<?php
/**
 * Source model for abandoned cart email template selectors.
 *
 * Replaces Magento\Config\Model\Config\Source\Email\Template because that
 * class derives the template ID by calling str_replace('/', '_', $configPath),
 * which only works when the config path structure matches the template ID
 * (e.g. sales_email/order/template → sales_email_order_template).
 *
 * Our config paths (vanimal_abandonedcart/templates/email1_template) don't
 * follow that convention, so we list the registered templates directly.
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Model\Config\Source;

use Magento\Email\Model\ResourceModel\Template\CollectionFactory as TemplateCollectionFactory;
use Magento\Email\Model\Template\Config as EmailConfig;
use Magento\Framework\Data\OptionSourceInterface;

class EmailTemplate implements OptionSourceInterface
{
    /**
     * Our registered template IDs from email_templates.xml.
     */
    private const DEFAULT_TEMPLATES = [
        'vanimal_abandonedcart_email_1',
        'vanimal_abandonedcart_email_2',
        'vanimal_abandonedcart_email_3_standard',
    ];

    public function __construct(
        private readonly TemplateCollectionFactory $templatesFactory,
        private readonly EmailConfig $emailConfig
    ) {
    }

    /**
     * @return array<int, array{value: string|int, label: string, group?: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];

        // First option: empty value = use the hardcoded default in Config::getTemplateId()
        $options[] = [
            'value' => '',
            'label' => __('-- Use Default --'),
        ];

        // Add our registered templates from email_templates.xml
        foreach (self::DEFAULT_TEMPLATES as $templateId) {
            try {
                $label = $this->emailConfig->getTemplateLabel($templateId);
                $options[] = [
                    'value' => $templateId,
                    'label' => __('%1 (Module Default)', $label),
                ];
            } catch (\UnexpectedValueException $e) {
                // Template not registered — skip silently
            }
        }

        // Add any custom templates the admin has created via Marketing → Email Templates
        $collection = $this->templatesFactory->create();
        $collection->addFieldToFilter('orig_template_code', ['notnull' => true]);
        $collection->addOrder('template_code', 'ASC');

        foreach ($collection as $template) {
            $options[] = [
                'value' => (string) $template->getId(),
                'label' => $template->getTemplateCode(),
                'group' => __('Custom Templates'),
            ];
        }

        return $options;
    }
}
