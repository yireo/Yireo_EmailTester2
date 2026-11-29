<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Stub;

use Magento\Framework\Mail\EmailMessageInterface;
use Yireo\EmailTester2\Model\TransportBuilder;

class RecordingTransportBuilder extends TransportBuilder
{
    public ?EmailMessageInterface $sentMessage = null;

    public function getTransport()
    {
        $transport = parent::getTransport();
        $this->sentMessage = $transport->getMessage();

        return $transport;
    }
}
