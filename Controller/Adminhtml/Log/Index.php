<?php
/**
 * Admin controller for Abandoned Cart Log grid
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Controller\Adminhtml\Log;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action
{
    public const ADMIN_RESOURCE = 'Vanimal_AbandonedCart::log';

    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu('Vanimal_AbandonedCart::log');
        $page->getConfig()->getTitle()->prepend(__('Abandoned Cart Log'));
        return $page;
    }
}
