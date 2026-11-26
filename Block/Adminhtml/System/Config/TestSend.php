<?php
/**
 * Custom admin config field that renders a "Send Test Emails" button.
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\Element\AbstractElement;

class TestSend extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Vanimal_AbandonedCart::system/config/test_send.phtml';

    /**
     * Remove scope label and use element to render button.
     */
    public function render(AbstractElement $element): string
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();
        return parent::render($element);
    }

    /**
     * Return element html — the button.
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        return $this->_toHtml();
    }

    /**
     * Get the AJAX URL for the test send controller.
     */
    public function getAjaxUrl(): string
    {
        return $this->getUrl('vanimal_abandonedcart/test/send');
    }

    /**
     * Generate the button HTML.
     */
    public function getButtonHtml(): string
    {
        /** @var \Magento\Backend\Block\Widget\Button $button */
        $button = $this->getLayout()->createBlock(\Magento\Backend\Block\Widget\Button::class);
        $button->setData([
            'id' => 'vanimal_abandonedcart_test_send',
            'label' => __('Send All 3 Test Emails'),
        ]);

        return $button->toHtml();
    }
}
