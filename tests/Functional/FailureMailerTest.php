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

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\DBAL\Connection;
use Ecommit\MessengerSupervisorBundle\EventListener\WorkerMessageFailedEventListener;
use Ecommit\MessengerSupervisorBundle\Tests\AbstractTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\SentStamp;
use Symfony\Component\Mime\Email;

class FailureMailerTest extends AbstractTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function tearDown(): void
    {
        // Remove the email queued by testApplicationRoutesTheEmailsToMessenger
        $connection = $this->getConnection();
        if ($connection->createSchemaManager()->tablesExist(['messenger_messages'])) {
            $connection->executeStatement('DELETE FROM messenger_messages WHERE queue_name = :queue', ['queue' => 'email']);
        }

        parent::tearDown();
    }

    public function testListenerUsesTheFailureMailer(): void
    {
        /** @var WorkerMessageFailedEventListener $listener */
        $listener = self::getContainer()->get('ecommit_messenger_supervisor.event_listener.worker_message_failed');

        $this->assertSame(
            self::getContainer()->get('ecommit_messenger_supervisor.mailer'),
            (new \ReflectionProperty(WorkerMessageFailedEventListener::class, 'mailer'))->getValue($listener)
        );
    }

    public function testFailureMailerDoesNotUseMessenger(): void
    {
        $queuedEvents = 0;
        $sentEvents = 0;
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $dispatcher->addListener(MessageEvent::class, static function (MessageEvent $event) use (&$queuedEvents): void {
            if ($event->isQueued()) {
                ++$queuedEvents;
            }
        });
        $dispatcher->addListener(SentMessageEvent::class, static function () use (&$sentEvents): void {
            ++$sentEvents;
        });

        /** @var MailerInterface $mailer */
        $mailer = self::getContainer()->get('ecommit_messenger_supervisor.mailer');
        $mailer->send($this->createEmail());

        // Sent directly by the transport of the application, without being queued
        $this->assertSame(0, $queuedEvents);
        $this->assertSame(1, $sentEvents);
        $this->assertSame(0, $this->countQueuedEmails());
    }

    /**
     * Checks that the test application routes the emails to an asynchronous transport: otherwise,
     * testFailureMailerDoesNotUseMessenger would not test anything.
     */
    public function testApplicationRoutesTheEmailsToMessenger(): void
    {
        /** @var MessageBusInterface $bus */
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $envelope = $bus->dispatch(new SendEmailMessage($this->createEmail()));

        $this->assertNotNull($envelope->last(SentStamp::class));
        $this->assertNull($envelope->last(HandledStamp::class));
        $this->assertSame(1, $this->countQueuedEmails());
    }

    protected function createEmail(): Email
    {
        return (new Email())
            ->from('from@domain.com')
            ->to('to@domain.com')
            ->subject('Failure')
            ->text('Failure');
    }

    protected function countQueuedEmails(): int
    {
        $connection = $this->getConnection();
        if (!$connection->createSchemaManager()->tablesExist(['messenger_messages'])) {
            return 0;
        }

        /** @var scalar $count */
        $count = $connection->fetchOne('SELECT count(*) FROM messenger_messages WHERE queue_name = :queue', ['queue' => 'email']);

        return (int) $count;
    }

    protected function getConnection(): Connection
    {
        /** @var Registry $doctrine */
        $doctrine = self::getContainer()->get('doctrine');
        /** @var Connection $connection */
        $connection = $doctrine->getConnection();

        return $connection;
    }
}
