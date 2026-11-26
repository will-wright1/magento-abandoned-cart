<?php
/**
 * Mass delete action for unsubscribe grid
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Controller\Adminhtml\Unsubscribe;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;
use Vanimal\AbandonedCart\Model\ResourceModel\Unsubscribe\CollectionFactory;

class MassDelete extends Action
{
    public const ADMIN_RESOURCE = 'Vanimal_AbandonedCart::unsubscribe';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $collection = $this->filter->getCollection($this->collectionFactory->create());
        $count = $collection->getSize();

        $collection->walk('delete');

        $this->messageManager->addSuccessMessage(
            __('A total of %1 record(s) have been deleted.', $count)
        );

        /** @var \Magento\Backend\Model\View\Result\Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        return $redirect->setPath('*/*/');
    }
}
