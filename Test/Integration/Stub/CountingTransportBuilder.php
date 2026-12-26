<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Stub;

use Yireo\EmailTester2\Model\TransportBuilder;

class CountingTransportBuilder extends TransportBuilder
{
    public int $renderCount = 0;

    protected function prepareMessage()
    {
        ++$this->renderCount;

        return parent::prepareMessage();
    }
}
