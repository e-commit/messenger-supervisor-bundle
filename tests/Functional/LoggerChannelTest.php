<?php

declare(strict_types=1);

/*
 * This file is part of the EcommitMessengerSupervisorBundle package.
 *
 * (c) E-commit <contact@e-commit.fr>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Ecommit\MessengerSupervisorBundle\Tests\Functional;

use Ecommit\MessengerSupervisorBundle\EventListener\WorkerMessageFailedEventListener;
use Ecommit\MessengerSupervisorBundle\Tests\AbstractTestCase;
use Ecommit\MessengerSupervisorBundle\Tests\Functional\App\Kernel;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Log\Logger as FrameworkLogger;

class LoggerChannelTest extends AbstractTestCase
{
    public function testLoggerChannelWithMonolog(): void
    {
        self::bootKernel(['environment' => Kernel::ENVIRONMENT_MONOLOG]);

        $logger = $this->getListenerLogger();
        $this->assertInstanceOf(Logger::class, $logger);
        $this->assertSame('ecommit_messenger_supervisor', $logger->getName());

        // The handler restricted to the channel (see config/monolog.yaml) is wired to the logger
        $handlers = $logger->getHandlers();
        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(TestHandler::class, $handlers[0]);

        $logger->error('My error');
        $this->assertTrue($handlers[0]->hasErrorThatContains('My error'));
        $this->assertSame('ecommit_messenger_supervisor', $handlers[0]->getRecords()[0]->channel);
    }

    public function testLoggerWithoutMonolog(): void
    {
        self::bootKernel();

        $this->assertInstanceOf(FrameworkLogger::class, $this->getListenerLogger());
    }

    protected function getListenerLogger(): ?LoggerInterface
    {
        /** @var WorkerMessageFailedEventListener $listener */
        $listener = self::getContainer()->get('ecommit_messenger_supervisor.event_listener.worker_message_failed');

        /** @var ?LoggerInterface $logger */
        $logger = (new \ReflectionProperty(WorkerMessageFailedEventListener::class, 'logger'))->getValue($listener);

        return $logger;
    }
}
