<?php
/**
 * EmailTester2 plugin for Magento
 *
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2017 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

declare(strict_types=1);

namespace Yireo\EmailTester2\Block\Adminhtml;

use Exception;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\View\Element\Text;
use Yireo\EmailTester2\Model\Mailer;

class Preview extends Text
{
    /**
     * @param Mailer $mailer
     * @param Context $context
     * @param array $data
     */
    public function __construct(
        private readonly Mailer $mailer,
        Context $context,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Additional constructor
     * @codingStandardsIgnoreStart
     */
    protected function _construct()
    {
        $this->setMailerOutput($this->getRequestData());
    }

    /**
     * @param array $data
     *
     * @throws Exception
     */
    private function setMailerOutput(array $data)
    {
        $this->mailer->setData($data);
        $preview = $this->mailer->getPreview();
        $text = $preview['body'];
        $text .= '<div class="meta-info">Subject: ' . $this->escapeHtml($preview['subject']) . '</div>';

        $this->setText($text);
    }

    /**
     * @return array
     */
    private function getRequestData(): array
    {
        $data = [];
        $data['store_id'] = (int)$this->_request->getParam('store_id');
        $data['customer_id'] = (int)$this->_request->getParam('customer_id');
        $data['product_id'] = (int)$this->_request->getParam('product_id');
        $data['order_id'] = (int)$this->_request->getParam('order_id');
        $data['shipment_id'] = (int)$this->_request->getParam('shipment_id');
        $data['invoice_id'] = (int)$this->_request->getParam('invoice_id');
        $data['creditmemo_id'] = (int)$this->_request->getParam('creditmemo_id');
        $data['template'] = (string)$this->_request->getParam('template');
        $data['mail_from'] = (string)$this->_request->getParam('mail_from');
        $data['mail_to'] = (string)$this->_request->getParam('mail_to');

        return $data;
    }
}
