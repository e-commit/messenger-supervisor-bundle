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

namespace Ecommit\MessengerSupervisorBundle\Tests\DependencyInjection;

use Ecommit\MessengerSupervisorBundle\DependencyInjection\EcommitMessengerSupervisorExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class EcommitMessengerSupervisorExtensionTest extends TestCase
{
    public function testLoadWithoutMailerWhenNoTransportCanSendMail(): void
    {
        $container = new ContainerBuilder();
        (new EcommitMessengerSupervisorExtension())->load([[
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                    'failure' => [
                        'send_mail' => 'never',
                    ],
                ],
            ],
        ]], $container);

        $this->assertSame([
            'from' => null,
            'to' => [],
            'subject' => '[Supervisor][<server>][<program>] Error',
        ], $container->getParameter('ecommit_messenger_supervisor.mailer'));
    }
}
