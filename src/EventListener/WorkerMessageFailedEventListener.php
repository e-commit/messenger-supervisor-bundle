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

namespace Ecommit\MessengerSupervisorBundle\EventListener;

use Ecommit\MessengerSupervisorBundle\DependencyInjection\Configuration;
use Ecommit\MessengerSupervisorBundle\Exception\TransportNotFoundException;
use Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilderInterface;
use Ecommit\MessengerSupervisorBundle\Supervisor\Supervisor;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

/**
 * @phpstan-import-type Transport from Configuration
 * @phpstan-import-type MailerConfig from Configuration
 */
class WorkerMessageFailedEventListener
{
    public const FAILURE_ACTION_ALWAYS = 'always';
    public const FAILURE_ACTION_WILL_NOT_RETRY = 'will-not-retry';
    public const FAILURE_ACTION_NEVER = 'never';

    /**
     * @param MailerConfig $mailerParameters
     */
    public function __construct(protected Supervisor $supervisor, protected ErrorEmailBuilderInterface $errorEmailBuilder, protected ?LoggerInterface $logger, protected MailerInterface $mailer, protected array $mailerParameters)
    {
    }

    public function onFailure(WorkerMessageFailedEvent $event): void
    {
        try {
            $transportInfos = $this->supervisor->getTransport($event->getReceiverName());
        } catch (TransportNotFoundException $e) {
            return;
        }

        $stop = $this->stopProcess($event, $transportInfos);
        $this->logFailure($event, $transportInfos, $stop);
        $this->sendMail($event, $transportInfos, $stop);
    }

    /**
     * @param Transport $transportInfos
     */
    protected function mustStopProgram(WorkerMessageFailedEvent $event, array $transportInfos): bool
    {
        return $this->isFailureActionEnabled($transportInfos['failure']['stop_program'], $event);
    }

    /**
     * @param Transport $transportInfos
     */
    protected function mustSendMail(WorkerMessageFailedEvent $event, array $transportInfos): bool
    {
        return null !== $this->mailerParameters['from'] && $this->isFailureActionEnabled($transportInfos['failure']['send_mail'], $event);
    }

    /**
     * @param WorkerMessageFailedEventListener::FAILURE_ACTION_* $action
     */
    private function isFailureActionEnabled(string $action, WorkerMessageFailedEvent $event): bool
    {
        return !(self::FAILURE_ACTION_NEVER === $action || (self::FAILURE_ACTION_WILL_NOT_RETRY === $action && $event->willRetry()));
    }

    /**
     * @param Transport $transportInfos
     */
    protected function stopProcess(WorkerMessageFailedEvent $event, array $transportInfos): bool
    {
        if (!$this->mustStopProgram($event, $transportInfos)) {
            return false;
        }

        try {
            if ($this->logger) {
                $this->logger->info(\sprintf('Stopping %s program', $transportInfos['program']));
            }
            $this->supervisor->stopProgram($transportInfos['program'], false);
        } catch (\Throwable $throwable) {
            if ($this->logger) {
                $this->logger->error('Error during stopping program: '.$throwable->getMessage(), ['error' => $throwable->getMessage(), 'exception' => $throwable]);
            }

            return false;
        }

        return true;
    }

    /**
     * Logs the failure as an error when the bundle acts on it (program stopped or email sent).
     *
     * Symfony Messenger logs a failure that will be retried as a warning only, which
     * is not enough when the program is stopped (the message will not be retried until
     * the program is restarted) or when an email is sent.
     *
     * The message itself is logged only with the include_message_in_log option (it may
     * contain sensitive data).
     *
     * @param Transport $transportInfos
     */
    protected function logFailure(WorkerMessageFailedEvent $event, array $transportInfos, bool $stop): void
    {
        if (null === $this->logger || (!$this->mustStopProgram($event, $transportInfos) && !$this->mustSendMail($event, $transportInfos))) {
            return;
        }

        $throwable = $event->getThrowable();
        $message = $event->getEnvelope()->getMessage();
        $messageClass = $message::class;

        $context = [
            'class' => $messageClass,
            'message_id' => $event->getEnvelope()->last(TransportMessageIdStamp::class)?->getId(),
        ];
        if ($transportInfos['failure']['include_message_in_log']) {
            $context['message'] = $message;
        }
        $context += [
            'transport' => $event->getReceiverName(),
            'program' => $transportInfos['program'],
            'program_stopped' => $stop,
            'will_retry' => $event->willRetry(),
            'error' => $throwable->getMessage(),
            'exception' => $throwable,
        ];

        $this->logger->error(
            \sprintf(
                'Error thrown while handling message %s on transport %s (program %s: %s, message: %s). Error: "%s"',
                $messageClass,
                $event->getReceiverName(),
                $transportInfos['program'],
                $stop ? 'stopped' : 'not stopped',
                $event->willRetry() ? 'will be retried' : 'will not be retried',
                $throwable->getMessage()
            ),
            $context
        );
    }

    /**
     * @param Transport $transportInfos
     */
    protected function sendMail(WorkerMessageFailedEvent $event, array $transportInfos, bool $stop): bool
    {
        $from = $this->mailerParameters['from'];
        if (null === $from || !$this->mustSendMail($event, $transportInfos)) {
            return false;
        }

        try {
            if ($this->logger) {
                $this->logger->info('Sending email');
            }
            $body = $this->errorEmailBuilder->getBody($event, $transportInfos, $this->mailerParameters, $stop);
            $email = (new TemplatedEmail())
                ->from($from)
                ->to(...$this->mailerParameters['to'])
                ->subject($this->errorEmailBuilder->getSubject($event, $transportInfos, $this->mailerParameters, $stop))
                ->html($body)
            ;

            $this->mailer->send($email);
        } catch (\Throwable $throwable) {
            if ($this->logger) {
                $this->logger->error('Error during sending email: '.$throwable->getMessage(), ['error' => $throwable->getMessage(), 'exception' => $throwable]);
            }

            return false;
        }

        return true;
    }
}
