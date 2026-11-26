<?php
/**
 * Unsubscribe POST Controller — processes the unsubscribe form submission
 */
declare(strict_types=1);

namespace Vanimal\AbandonedCart\Controller\Cart;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Message\ManagerInterface;
use Psr\Log\LoggerInterface;
use Vanimal\AbandonedCart\Model\ResourceModel\Log as LogResource;
use Vanimal\AbandonedCart\Model\ResourceModel\Unsubscribe as UnsubscribeResource;
use Vanimal\AbandonedCart\Model\Unsubscribe;
use Vanimal\AbandonedCart\Model\UnsubscribeFactory;

class UnsubscribePost implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager,
        private readonly FormKeyValidator $formKeyValidator,
        private readonly LogResource $logResource,
        private readonly UnsubscribeFactory $unsubscribeFactory,
        private readonly UnsubscribeResource $unsubscribeResource,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute()
    {
        $redirect = $this->redirectFactory->create()
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setHeader('Referrer-Policy', 'no-referrer', true)
            ->setPath('/');

        $token = $this->request->getParam('token');
        $reason = $this->request->getParam('reason');

        if (!is_string($this->request->getParam('form_key')) || !$this->formKeyValidator->validate($this->request)) {
            $this->messageManager->addErrorMessage(__('Invalid request.'));
            return $redirect;
        }

        $logData = $this->logResource->loadByUnsubscribeToken($token);

        if (empty($logData)) {
            $this->messageManager->addErrorMessage(__('Invalid or expired unsubscribe link.'));
            return $redirect;
        }

        $email = strtolower($logData['customer_email']);

        try {
            // Check if already unsubscribed
            if ($this->unsubscribeResource->isUnsubscribed($email)) {
                $this->messageManager->addNoticeMessage(
                    __('You are already unsubscribed from basket reminder emails.')
                );
                return $redirect;
            }

            // Save unsubscribe record
            /** @var Unsubscribe $unsubscribe */
            $unsubscribe = $this->unsubscribeFactory->create();
            $unsubscribe->setCustomerEmail($email);

            if (is_string($reason) && isset(Unsubscribe::REASONS[$reason])) {
                $unsubscribe->setReason($reason);
            }

            $this->unsubscribeResource->save($unsubscribe);

            $this->messageManager->addSuccessMessage(
                __('You won\'t receive any more basket reminders from us.')
            );

            $this->logger->info('AbandonedCart: Unsubscribe recorded.');
        } catch (AlreadyExistsException $e) {
            $this->messageManager->addNoticeMessage(__('You are already unsubscribed from basket reminder emails.'));
        } catch (\Exception $e) {
            $this->logger->error('AbandonedCart: Unsubscribe failed.', ['error_type' => $e::class]);
            $this->messageManager->addErrorMessage(
                __('An error occurred. Please try again or contact us.')
            );
        }

        return $redirect;
    }
}
