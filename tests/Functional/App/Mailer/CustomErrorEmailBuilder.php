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

namespace Ecommit\MessengerSupervisorBundle\Tests\Functional\App\Mailer;

use Ecommit\MessengerSupervisorBundle\Mailer\ErrorEmailBuilder;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

/**
 * Email builder of the application (see config/custom_email_builder.yaml).
 */
class CustomErrorEmailBuilder extends ErrorEmailBuilder
{
    public function getSubject(WorkerMessageFailedEvent $event, array $transportInfos, array $mailerParameters, bool $stop): string
    {
        return 'Custom subject';
    }
}
