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

namespace Ecommit\MessengerSupervisorBundle\Tests\Functional\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Ecommit\MessengerSupervisorBundle\EcommitMessengerSupervisorBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    /**
     * Environment with MonologBundle (the other environments use the FrameworkBundle logger).
     */
    public const ENVIRONMENT_MONOLOG = 'test_monolog';

    /**
     * Environment with an email builder of the application (ecommit_messenger_supervisor.error_email_builder_service
     * parameter).
     */
    public const ENVIRONMENT_CUSTOM_EMAIL_BUILDER = 'test_custom_email_builder';

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(__DIR__.'/config/framework.yaml');
        $loader->load(__DIR__.'/config/doctrine.yaml');
        $loader->load(__DIR__.'/config/messenger.yaml');
        $loader->load(__DIR__.'/config/services.yaml');
        if (self::ENVIRONMENT_MONOLOG === $this->getEnvironment()) {
            $loader->load(__DIR__.'/config/monolog.yaml');
        }
        if (self::ENVIRONMENT_CUSTOM_EMAIL_BUILDER === $this->getEnvironment()) {
            $loader->load(__DIR__.'/config/custom_email_builder.yaml');
        }
    }

    /**
     * @return BundleInterface[]
     */
    public function registerBundles(): array
    {
        $bundles = [
            new FrameworkBundle(),
            new DoctrineBundle(),
            new TwigBundle(),
            new EcommitMessengerSupervisorBundle(),
        ];
        if (self::ENVIRONMENT_MONOLOG === $this->getEnvironment()) {
            $bundles[] = new MonologBundle();
        }

        return $bundles;
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }
}
