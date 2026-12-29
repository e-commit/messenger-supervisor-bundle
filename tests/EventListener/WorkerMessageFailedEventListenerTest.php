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

namespace Ecommit\MessengerSupervisorBundle\Tests\EventListener;

use Ecommit\MessengerSupervisorBundle\DependencyInjection\Configuration;
use Ecommit\MessengerSupervisorBundle\EventListener\WorkerMessageFailedEventListener;
use Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilderInterface;
use Ecommit\MessengerSupervisorBundle\Supervisor\Supervisor;
use Ecommit\MessengerSupervisorBundle\Tests\AbstractTestCase;
use Ecommit\MessengerSupervisorBundle\Tests\Functional\App\Messenger\Message\MessageSuccess;
use Ecommit\MessengerSupervisorBundle\Tests\SupervisorApi;
use Ecommit\MessengerSupervisorBundle\Tests\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

/**
 * @phpstan-import-type Transport from Configuration
 *
 * @phpstan-type Failure array{
 *    stop_program: WorkerMessageFailedEventListener::FAILURE_ACTION_*,
 *    send_mail: WorkerMessageFailedEventListener::FAILURE_ACTION_*,
 *    include_message_in_mail?: bool,
 *    include_message_in_log?: bool,
 * }
 */
class WorkerMessageFailedEventListenerTest extends AbstractTestCase
{
    /**
     * @param Failure $failure
     */
    #[DataProvider('getTestOnFailureProvider')]
    public function testOnFailure(array $failure, bool $willRetry, bool $expectedStopProgram, bool $expectedMail): void
    {
        self::bootKernel();

        $message = new MessageSuccess();
        $event = $this->createEvent($message, $willRetry);
        $supervisor = $this->createSupervisor($failure, $expectedStopProgram);
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        if ($expectedMail) {
            $mailer->expects($this->once())
                ->method('send')
                ->with($this->callback(function (TemplatedEmail $email) use ($expectedStopProgram, $willRetry, $message) {
                    $this->assertCount(1, $email->getFrom());
                    $this->assertSame('from@domain.com', $email->getFrom()[0]->getAddress());

                    $this->assertCount(1, $email->getTo());
                    $this->assertSame('to@domain.com', $email->getTo()[0]->getAddress());

                    $this->assertSame('[Supervisor][program1] Error', $email->getSubject());

                    $body = (string) $email->getHtmlBody();

                    $this->assertStringContainsString('Error during execution of "program1" Supervisor program.', $body);
                    $this->assertStringContainsString('<li><b>Transport: </b>transport1</li>', $body);
                    $this->assertStringContainsString('<li><b>Message ID: </b>42</li>', $body);
                    if ($expectedStopProgram) {
                        $this->assertStringContainsString('<li><b>Stop program: </b>Yes</li>', $body);
                    } else {
                        $this->assertStringContainsString('<li><b>Stop program: </b>No</li>', $body);
                    }
                    $this->assertStringContainsString('<li><b>Will be retried: </b>'.$this->getWillBeRetriedLabel($expectedStopProgram, $willRetry).'</li>', $body);
                    $this->assertStringContainsString('<h1>Message</h1>', $body);
                    $this->assertStringContainsString((string) json_encode($message), html_entity_decode($body));
                    $this->assertMatchesRegularExpression('/Exception: My error at .+WorkerMessageFailedEventListenerTest\.php line \d+/', html_entity_decode($body));

                    return true;
                }), $this->anything());
        } else {
            $mailer->expects($this->never())
                ->method('send');
        }

        $listener = $this->createListener($supervisor, $logger, $mailer);
        $listener->onFailure($event);

        $expectedLogs = [];
        if ($expectedStopProgram) {
            $expectedLogs[] = [LogLevel::INFO, 'Stopping program1 program'];
        }
        if ($expectedStopProgram || $expectedMail) {
            $expectedLogs[] = [LogLevel::ERROR, $this->getFailureLogMessage($expectedStopProgram, $willRetry)];
        }
        if ($expectedMail) {
            $expectedLogs[] = [LogLevel::INFO, 'Sending email'];
        }
        $this->assertSame($expectedLogs, $logger->getLevelsAndMessages());

        if ($expectedStopProgram || $expectedMail) {
            $this->assertFailureLogContext($logger->records[$expectedStopProgram ? 1 : 0]['context'], $event, $expectedStopProgram, $willRetry);
        }
    }

    /**
     * @return array<array{
     *     0: Failure,
     *     1: bool,
     *     2: bool,
     *     3: bool,
     * }>
     */
    public static function getTestOnFailureProvider(): array
    {
        return [
            [['stop_program' => 'always', 'send_mail' => 'always'], true, true, true],
            [['stop_program' => 'will-not-retry', 'send_mail' => 'always'], true, false, true],
            [['stop_program' => 'always', 'send_mail' => 'will-not-retry'], true, true, false],
            [['stop_program' => 'never', 'send_mail' => 'always'], true, false, true],
            [['stop_program' => 'always', 'send_mail' => 'never'], true, true, false],
            [['stop_program' => 'never', 'send_mail' => 'never'], true, false, false],
            [['stop_program' => 'will-not-retry', 'send_mail' => 'will-not-retry'], true, false, false],

            [['stop_program' => 'always', 'send_mail' => 'always'], false, true, true],
            [['stop_program' => 'will-not-retry', 'send_mail' => 'always'], false, true, true],
            [['stop_program' => 'always', 'send_mail' => 'will-not-retry'], false, true, true],
            [['stop_program' => 'never', 'send_mail' => 'always'], false, false, true],
            [['stop_program' => 'always', 'send_mail' => 'never'], false, true, false],
            [['stop_program' => 'never', 'send_mail' => 'never'], false, false, false],
            [['stop_program' => 'will-not-retry', 'send_mail' => 'will-not-retry'], false, true, true],
        ];
    }

    /**
     * @param Failure $failure
     */
    #[DataProvider('getTestOnFailureWithoutMailerProvider')]
    public function testOnFailureWithoutMailer(array $failure, bool $willRetry, bool $expectedStopProgram): void
    {
        self::bootKernel();

        $event = $this->createEvent(new MessageSuccess(), $willRetry);
        $supervisor = $this->createSupervisor($failure, $expectedStopProgram);
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->never())
            ->method('send');

        $listener = $this->createListener($supervisor, $logger, $mailer, [
            'from' => null,
            'to' => [],
            'subject' => '[Supervisor][<program>] Error',
        ]);
        $listener->onFailure($event);

        $expectedLogs = [];
        if ($expectedStopProgram) {
            $expectedLogs[] = [LogLevel::INFO, 'Stopping program1 program'];
            $expectedLogs[] = [LogLevel::ERROR, $this->getFailureLogMessage(true, $willRetry)];
        }
        $this->assertSame($expectedLogs, $logger->getLevelsAndMessages());
    }

    /**
     * @return array<array{
     *     0: Failure,
     *     1: bool,
     *     2: bool,
     * }>
     */
    public static function getTestOnFailureWithoutMailerProvider(): array
    {
        return [
            [['stop_program' => 'always', 'send_mail' => 'always'], true, true],
            [['stop_program' => 'will-not-retry', 'send_mail' => 'always'], true, false],
            [['stop_program' => 'never', 'send_mail' => 'always'], true, false],

            [['stop_program' => 'always', 'send_mail' => 'always'], false, true],
            [['stop_program' => 'will-not-retry', 'send_mail' => 'always'], false, true],
            [['stop_program' => 'never', 'send_mail' => 'always'], false, false],
        ];
    }

    public function testOnFailureWithMessageInLog(): void
    {
        self::bootKernel();

        $message = new MessageSuccess();
        $event = $this->createEvent($message, true);
        $supervisor = $this->createSupervisor(['stop_program' => 'always', 'send_mail' => 'never', 'include_message_in_log' => true], true);
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->never())
            ->method('send');

        $listener = $this->createListener($supervisor, $logger, $mailer);
        $listener->onFailure($event);

        $this->assertSame([
            [LogLevel::INFO, 'Stopping program1 program'],
            [LogLevel::ERROR, $this->getFailureLogMessage(true, true)],
        ], $logger->getLevelsAndMessages());
        $this->assertSame([
            'class' => MessageSuccess::class,
            'message_id' => '42',
            'message' => $message,
            'transport' => 'transport1',
            'program' => 'program1',
            'program_stopped' => true,
            'will_retry' => true,
            'error' => 'My error',
            'exception' => $event->getThrowable(),
        ], $logger->records[1]['context']);
    }

    public function testOnFailureWithoutMessageInMail(): void
    {
        self::bootKernel();

        $message = new MessageSuccess();
        $event = $this->createEvent($message, true);
        $supervisor = $this->createSupervisor(['stop_program' => 'never', 'send_mail' => 'always', 'include_message_in_mail' => false], false);
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->once())
            ->method('send')
            ->with($this->callback(function (TemplatedEmail $email) use ($message) {
                $body = html_entity_decode((string) $email->getHtmlBody());

                $this->assertStringContainsString('Error during execution of "program1" Supervisor program.', $body);
                $this->assertStringNotContainsString('<h1>Message</h1>', $body);
                $this->assertStringNotContainsString((string) json_encode($message), $body);
                $this->assertStringNotContainsString($message->name, $body);
                $this->assertMatchesRegularExpression('/Exception: My error at .+WorkerMessageFailedEventListenerTest\.php line \d+/', $body);

                return true;
            }), $this->anything());

        $listener = $this->createListener($supervisor, $logger, $mailer);
        $listener->onFailure($event);
    }

    public function testOnFailureWhenStoppingProgramFails(): void
    {
        self::bootKernel();

        $event = $this->createEvent(new MessageSuccess(), true);
        $supervisorApi = $this->getMockBuilder(SupervisorApi::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['stopProcessGroup'])
            ->getMock();
        $supervisorApi->expects($this->once())
            ->method('stopProcessGroup')
            ->with('program1', false)
            ->willThrowException(new \RuntimeException('Supervisor is down'));
        $supervisor = new Supervisor($supervisorApi, $this->getTransportsConfig(['stop_program' => 'always', 'send_mail' => 'always']));
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->once())
            ->method('send')
            ->with($this->callback(function (TemplatedEmail $email) {
                $this->assertStringContainsString('<li><b>Stop program: </b>No</li>', (string) $email->getHtmlBody());
                $this->assertStringContainsString('<li><b>Will be retried: </b>Yes</li>', (string) $email->getHtmlBody());

                return true;
            }), $this->anything());

        $listener = $this->createListener($supervisor, $logger, $mailer);
        $listener->onFailure($event);

        $this->assertSame([
            [LogLevel::INFO, 'Stopping program1 program'],
            [LogLevel::ERROR, 'Error during stopping program: Supervisor is down'],
            [LogLevel::ERROR, $this->getFailureLogMessage(false, true)],
            [LogLevel::INFO, 'Sending email'],
        ], $logger->getLevelsAndMessages());
        $this->assertFailureLogContext($logger->records[2]['context'], $event, false, true);
    }

    public function testOnFailureWhenSendingEmailFails(): void
    {
        self::bootKernel();

        $event = $this->createEvent(new MessageSuccess(), true);
        $supervisor = $this->createSupervisor(['stop_program' => 'always', 'send_mail' => 'always'], true);
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->once())
            ->method('send')
            ->willThrowException(new \RuntimeException('SMTP is down'));

        $listener = $this->createListener($supervisor, $logger, $mailer);
        $listener->onFailure($event);

        $this->assertSame([
            [LogLevel::INFO, 'Stopping program1 program'],
            [LogLevel::ERROR, $this->getFailureLogMessage(true, true)],
            [LogLevel::INFO, 'Sending email'],
            [LogLevel::ERROR, 'Error during sending email: SMTP is down'],
        ], $logger->getLevelsAndMessages());
    }

    public function testOnFailureWithoutTransportMessageId(): void
    {
        self::bootKernel();

        $event = $this->createEvent(new MessageSuccess(), true, null);
        $supervisor = $this->createSupervisor(['stop_program' => 'always', 'send_mail' => 'never'], true);
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->never())
            ->method('send');

        $listener = $this->createListener($supervisor, $logger, $mailer);
        $listener->onFailure($event);

        $this->assertSame([
            [LogLevel::INFO, 'Stopping program1 program'],
            [LogLevel::ERROR, $this->getFailureLogMessage(true, true)],
        ], $logger->getLevelsAndMessages());
        $this->assertFailureLogContext($logger->records[1]['context'], $event, true, true, null);
    }

    #[DataProvider('getTestMessageIdInMailProvider')]
    public function testMessageIdInMail(mixed $messageId, ?string $expectedMessageId): void
    {
        self::bootKernel();

        $event = $this->createEvent(new MessageSuccess(), true, $messageId);
        $supervisor = $this->createSupervisor(['stop_program' => 'never', 'send_mail' => 'always'], false);

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->once())
            ->method('send')
            ->with($this->callback(function (TemplatedEmail $email) use ($expectedMessageId) {
                $body = (string) $email->getHtmlBody();
                if (null === $expectedMessageId) {
                    $this->assertStringNotContainsString('Message ID', $body);
                } else {
                    $this->assertStringContainsString('<li><b>Message ID: </b>'.$expectedMessageId.'</li>', $body);
                }

                return true;
            }), $this->anything());

        $listener = $this->createListener($supervisor, new TestLogger(), $mailer);
        $listener->onFailure($event);
    }

    /**
     * @return array<array{0: mixed, 1: ?string}>
     */
    public static function getTestMessageIdInMailProvider(): array
    {
        return [
            ['42', '42'],
            [42, '42'],
            [null, null],
            [['not', 'scalar'], null],
        ];
    }

    public function testOnFailureWithoutLogger(): void
    {
        self::bootKernel();

        $event = $this->createEvent(new MessageSuccess(), true);
        $supervisor = $this->createSupervisor(['stop_program' => 'always', 'send_mail' => 'always'], true);

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->once())
            ->method('send');

        $listener = $this->createListener($supervisor, null, $mailer);
        $listener->onFailure($event);
    }

    public function testOnFailureWithUnknownTransport(): void
    {
        self::bootKernel();

        $event = new WorkerMessageFailedEvent(new Envelope(new MessageSuccess()), 'unknown_transport', new \Exception('My error'));
        $supervisor = $this->createSupervisor(['stop_program' => 'always', 'send_mail' => 'always'], false);
        $logger = new TestLogger();

        $mailer = $this->getMockBuilder(MailerInterface::class)->getMock();
        $mailer->expects($this->never())
            ->method('send');

        $listener = $this->createListener($supervisor, $logger, $mailer);
        $listener->onFailure($event);

        $this->assertSame([], $logger->records);
    }

    protected function createEvent(object $message, bool $willRetry, mixed $messageId = '42'): WorkerMessageFailedEvent
    {
        $event = new WorkerMessageFailedEvent(
            new Envelope($message, null === $messageId ? [] : [new TransportMessageIdStamp($messageId)]),
            'transport1',
            new \Exception('My error')
        );
        if ($willRetry) {
            $event->setForRetry();
        }

        return $event;
    }

    /**
     * @param Failure $failure
     */
    protected function createSupervisor(array $failure, bool $expectedStopProgram): Supervisor
    {
        $supervisorApi = $this->getMockBuilder(SupervisorApi::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['stopProcessGroup'])
            ->getMock();
        if ($expectedStopProgram) {
            $supervisorApi->expects($this->once())
                ->method('stopProcessGroup')
                ->with('program1', false)
                ->willReturn([]);
        } else {
            $supervisorApi->expects($this->never())
                ->method('stopProcessGroup');
        }

        return new Supervisor($supervisorApi, $this->getTransportsConfig($failure));
    }

    /**
     * @param Failure $failure
     *
     * @return array{transport1: Transport}
     */
    protected function getTransportsConfig(array $failure): array
    {
        return [
            'transport1' => [
                'program' => 'program1',
                'failure' => $failure + [
                    'include_message_in_mail' => true,
                    'include_message_in_log' => false,
                ],
            ],
        ];
    }

    /**
     * @param array{from: ?string, to: string[], subject: string} $mailerParameters
     */
    protected function createListener(Supervisor $supervisor, ?LoggerInterface $logger, MailerInterface $mailer, array $mailerParameters = ['from' => 'from@domain.com', 'to' => ['to@domain.com'], 'subject' => '[Supervisor][<program>] Error']): WorkerMessageFailedEventListener
    {
        /** @var ErrorEmailBuilderInterface $errorEmailBuilder */
        $errorEmailBuilder = self::getContainer()->get('ecommit_messenger_supervisor.error_email_builder');

        return new WorkerMessageFailedEventListener($supervisor, $errorEmailBuilder, $logger, $mailer, $mailerParameters);
    }

    protected function getWillBeRetriedLabel(bool $stop, bool $willRetry): string
    {
        if (!$willRetry) {
            return 'No';
        }

        return $stop ? 'Yes (when the program is restarted)' : 'Yes';
    }

    protected function getFailureLogMessage(bool $stop, bool $willRetry): string
    {
        return \sprintf(
            'Error thrown while handling message %s on transport transport1 (program program1: %s, message: %s). Error: "My error"',
            MessageSuccess::class,
            $stop ? 'stopped' : 'not stopped',
            $willRetry ? 'will be retried' : 'will not be retried'
        );
    }

    /**
     * @param mixed[] $context
     */
    protected function assertFailureLogContext(array $context, WorkerMessageFailedEvent $event, bool $stop, bool $willRetry, mixed $expectedMessageId = '42'): void
    {
        $this->assertSame([
            'class' => MessageSuccess::class,
            'message_id' => $expectedMessageId,
            'transport' => 'transport1',
            'program' => 'program1',
            'program_stopped' => $stop,
            'will_retry' => $willRetry,
            'error' => 'My error',
            'exception' => $event->getThrowable(),
        ], $context);
    }
}
