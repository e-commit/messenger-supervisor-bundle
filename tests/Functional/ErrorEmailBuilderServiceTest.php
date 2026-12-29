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
use Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilderInterface;
use Ecommit\MessengerSupervisorBundle\Tests\AbstractTestCase;
use Ecommit\MessengerSupervisorBundle\Tests\Functional\App\Kernel;
use Ecommit\MessengerSupervisorBundle\Tests\Functional\App\Mailer\CustomErrorEmailBuilder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

class ErrorEmailBuilderServiceTest extends AbstractTestCase
{
    public function testDefaultEmailBuilder(): void
    {
        self::bootKernel();

        $this->assertSame(
            self::getContainer()->get('ecommit_messenger_supervisor.error_email_builder'),
            $this->getListenerEmailBuilder()
        );
    }

    public function testCustomEmailBuilder(): void
    {
        self::bootKernel(['environment' => Kernel::ENVIRONMENT_CUSTOM_EMAIL_BUILDER]);

        $emailBuilder = $this->getListenerEmailBuilder();
        $this->assertInstanceOf(CustomErrorEmailBuilder::class, $emailBuilder);

        // The methods of the application builder are used, the others are inherited from the bundle builder
        $event = new WorkerMessageFailedEvent(new Envelope(new \stdClass()), 'async', new \Exception('My error'));
        $transportInfos = [
            'program' => 'program_async',
            'failure' => [
                'stop_program' => 'always',
                'send_mail' => 'always',
                'include_message_in_mail' => true,
                'include_message_in_log' => false,
            ],
        ];
        $mailerParameters = [
            'from' => 'from@domain.com',
            'to' => ['to@domain.com'],
            'subject' => '[Supervisor][<program>] Error',
        ];
        $this->assertSame('Custom subject', $emailBuilder->getSubject($event, $transportInfos, $mailerParameters, true));
        $this->assertStringContainsString('My error', $emailBuilder->getBody($event, $transportInfos, $mailerParameters, true));
    }

    protected function getListenerEmailBuilder(): ErrorEmailBuilderInterface
    {
        /** @var WorkerMessageFailedEventListener $listener */
        $listener = self::getContainer()->get('ecommit_messenger_supervisor.event_listener.worker_message_failed');

        /** @var ErrorEmailBuilderInterface $emailBuilder */
        $emailBuilder = (new \ReflectionProperty(WorkerMessageFailedEventListener::class, 'errorEmailBuilder'))->getValue($listener);

        return $emailBuilder;
    }
}
