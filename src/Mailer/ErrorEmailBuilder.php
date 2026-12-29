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

namespace Ecommit\MessengerSupervisorBundle\Mailer;

use Ecommit\MessengerSupervisorBundle\DependencyInjection\Configuration;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Twig\Environment;

/**
 * @phpstan-import-type Transport from Configuration
 * @phpstan-import-type MailerConfig from Configuration
 */
class ErrorEmailBuilder implements ErrorEmailBuilderInterface
{
    /**
     * Maximum number of previous exceptions shown for each exception.
     */
    public const MAX_PREVIOUS_EXCEPTIONS = 10;

    public function __construct(protected Environment $twig)
    {
    }

    public function getBody(WorkerMessageFailedEvent $event, array $transportInfos, array $mailerParameters, bool $stop): string
    {
        return $this->twig->render(
            $this->getTemplate($event, $transportInfos, $mailerParameters, $stop),
            $this->getContext($event, $transportInfos, $mailerParameters, $stop)
        );
    }

    /**
     * @param Transport    $transportInfos
     * @param MailerConfig $mailerParameters
     */
    protected function getTemplate(WorkerMessageFailedEvent $event, array $transportInfos, array $mailerParameters, bool $stop): string
    {
        return '@EcommitMessengerSupervisor/Email/failure.html.twig';
    }

    /**
     * @param Transport    $transportInfos
     * @param MailerConfig $mailerParameters
     *
     * @return array<string, mixed>
     */
    protected function getContext(WorkerMessageFailedEvent $event, array $transportInfos, array $mailerParameters, bool $stop): array
    {
        return [
            'event' => $event,
            'program' => $transportInfos['program'],
            'transport_infos' => $transportInfos,
            'stop_program' => $stop,
            'will_retry' => $event->willRetry(),
            'message_id' => $this->getMessageId($event),
            'include_message' => $transportInfos['failure']['include_message_in_mail'],
            'throwable_messages' => $this->createThrowableTrace($event->getThrowable()),
            'server' => php_uname('n'),
            'additional_data' => [],
        ];
    }

    /**
     * Returns the id of the message in the transport (if the transport provides it).
     */
    protected function getMessageId(WorkerMessageFailedEvent $event): ?string
    {
        $messageId = $event->getEnvelope()->last(TransportMessageIdStamp::class)?->getId();

        return \is_scalar($messageId) || $messageId instanceof \Stringable ? (string) $messageId : null;
    }

    /**
     * Returns the entries of the "Error" block of the email: one entry per throwable (the throwables wrapped by a
     * HandlerFailedException are shown instead of the HandlerFailedException).
     *
     * @return string[]
     */
    protected function createThrowableTrace(\Throwable $throwable): array
    {
        $trace = [];
        if ($throwable instanceof HandlerFailedException) {
            foreach ($throwable->getWrappedExceptions() as $subThrowable) {
                $trace = array_merge($trace, $this->createThrowableTrace($subThrowable));
            }
        } else {
            $trace[] = $this->formatThrowable($throwable);
        }

        return $trace;
    }

    /**
     * Formats one entry of the "Error" block of the email: the message and the trace of the throwable, followed by its
     * previous throwables (HandlerFailedException excepted, at most MAX_PREVIOUS_EXCEPTIONS).
     */
    protected function formatThrowable(\Throwable $throwable): string
    {
        $trace = \sprintf("%s\n%s", $this->getThrowableMessage($throwable), $throwable->getTraceAsString());

        $previous = $throwable->getPrevious();
        $count = 0;
        while (null !== $previous) {
            if (++$count > self::MAX_PREVIOUS_EXCEPTIONS) {
                $trace .= \sprintf("\n\nPrevious exception: more than %d previous exceptions, the next ones are not shown", self::MAX_PREVIOUS_EXCEPTIONS);

                break;
            }

            // Like at the first level, the wrapper of the handler exceptions is not shown: its message repeats the message
            // of its first wrapped exception, which is its previous exception
            if (!$previous instanceof HandlerFailedException) {
                $trace .= \sprintf("\n\nPrevious exception: %s\n%s", $this->getThrowableMessage($previous), $previous->getTraceAsString());
            }
            $previous = $previous->getPrevious();
        }

        return $trace;
    }

    protected function getThrowableMessage(\Throwable $throwable): string
    {
        return \sprintf('%s: %s at %s line %s', $throwable::class, $throwable->getMessage(), $throwable->getFile(), $throwable->getLine());
    }

    public function getSubject(WorkerMessageFailedEvent $event, array $transportInfos, array $mailerParameters, bool $stop): string
    {
        /** @var string $subject */
        $subject = $mailerParameters['subject'];
        $subject = str_replace('<program>', $transportInfos['program'], $subject);
        $subject = str_replace('<server>', php_uname('n'), $subject);

        return $subject;
    }
}
