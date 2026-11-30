<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Stub;

use Error;
use Magento\Payment\Helper\Data;
use Magento\Payment\Model\InfoInterface;

class FailingPaymentHelper extends Data
{
    public const ERROR_MESSAGE = 'internal-payment-error-details';

    public function getInfoBlockHtml(InfoInterface $info, $storeId)
    {
        throw new Error(self::ERROR_MESSAGE);
    }
}
