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

namespace Ecommit\MessengerSupervisorBundle\Tests\Mailer;

use Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilder;
use Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilderInterface;
use Ecommit\MessengerSupervisorBundle\Tests\AbstractTestCase;
use Ecommit\MessengerSupervisorBundle\Tests\Functional\App\Messenger\Message\MessageSuccess;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

class ErrorEmailBuilderTest extends AbstractTestCase
{
    public function testPreviousExceptions(): void
    {
        $cause2 = new \LogicException('Cause #02');
        $cause1 = new \RuntimeException('Cause #01', 0, $cause2);

        $body = $this->getBody(new \Exception('Main error', 0, $cause1));

        $this->assertMessagesInOrder([
            'Exception: Main error at ',
            'Previous exception: RuntimeException: Cause #01 at ',
            'Previous exception: LogicException: Cause #02 at ',
        ], $body);
        // The trace of each exception is shown
        $this->assertSame(3, mb_substr_count($body, '#0 '));
    }

    public function testHandlerFailedExceptionIsNotShown(): void
    {
        $envelope = new Envelope(new MessageSuccess());
        $throwable = new HandlerFailedException($envelope, [
            'handler1' => new \Exception('Error 1', 0, new \RuntimeException('Cause of error 1')),
            'handler2' => new \Exception('Error 2'),
        ]);

        $body = $this->getBody($throwable, $envelope);

        $this->assertStringNotContainsString('Handling', $body);
        $this->assertMessagesInOrder([
            'Exception: Error 1 at ',
            'Previous exception: RuntimeException: Cause of error 1 at ',
            'Exception: Error 2 at ',
        ], $body);
        // Each exception is shown in its own entry of the "Error" block
        $this->assertSame(2, mb_substr_count((string) mb_strstr($body, '<h1>Error</h1>'), '<li>'));
    }

    public function testHandlerFailedExceptionInPreviousExceptionsIsNotShown(): void
    {
        $subEnvelope = new Envelope(new \stdClass());
        $subHandlerFailedException = new HandlerFailedException($subEnvelope, ['handler' => new \LogicException('Sub error')]);

        $body = $this->getBody(new \Exception('Main error', 0, $subHandlerFailedException));

        $this->assertStringNotContainsString('Handling', $body);
        $this->assertMessagesInOrder([
            'Exception: Main error at ',
            'Previous exception: LogicException: Sub error at ',
        ], $body);
    }

    public function testMaxPreviousExceptions(): void
    {
        $previous = null;
        for ($i = ErrorEmailBuilder::MAX_PREVIOUS_EXCEPTIONS + 2; $i >= 1; --$i) {
            $previous = new \RuntimeException(\sprintf('Cause #%02d', $i), 0, $previous);
        }

        $body = $this->getBody(new \Exception('Main error', 0, $previous));

        $this->assertStringContainsString(\sprintf('Cause #%02d at ', ErrorEmailBuilder::MAX_PREVIOUS_EXCEPTIONS), $body);
        $this->assertStringNotContainsString(\sprintf('Cause #%02d at ', ErrorEmailBuilder::MAX_PREVIOUS_EXCEPTIONS + 1), $body);
        $this->assertStringContainsString(\sprintf('Previous exception: more than %d previous exceptions, the next ones are not shown', ErrorEmailBuilder::MAX_PREVIOUS_EXCEPTIONS), $body);
    }

    protected function getBody(\Throwable $throwable, ?Envelope $envelope = null): string
    {
        self::bootKernel();

        /** @var ErrorEmailBuilderInterface $builder */
        $builder = self::getContainer()->get('ecommit_messenger_supervisor.error_email_builder');
        $event = new WorkerMessageFailedEvent($envelope ?? new Envelope(new MessageSuccess()), 'transport1', $throwable);

        return html_entity_decode($builder->getBody($event, [
            'program' => 'program1',
            'failure' => [
                'stop_program' => 'always',
                'send_mail' => 'always',
                'include_message_in_mail' => true,
                'include_message_in_log' => false,
            ],
        ], [
            'from' => 'from@domain.com',
            'to' => ['to@domain.com'],
            'subject' => '[Supervisor][<program>] Error',
        ], true));
    }

    /**
     * Checks that each message is shown only once, in this order.
     *
     * @param string[] $messages
     */
    protected function assertMessagesInOrder(array $messages, string $body): void
    {
        $lastPosition = -1;
        foreach ($messages as $message) {
            $this->assertSame(1, mb_substr_count($body, $message), \sprintf('"%s" must be shown once', $message));
            $position = (int) mb_strpos($body, $message);
            $this->assertGreaterThan($lastPosition, $position, \sprintf('"%s" is not in the right order', $message));
            $lastPosition = $position;
        }
    }
}
