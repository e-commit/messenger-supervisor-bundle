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

use Ecommit\MessengerSupervisorBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * @phpstan-import-type ProcessedConfiguration from Configuration
 */
class ConfigurationTest extends TestCase
{
    public function testMiniConfig(): void
    {
        $configuration = $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
        ]);
        $expected = [
            'supervisor' => [
                'host' => '127.0.0.1',
                'port' => 9001,
                'username' => null,
                'password' => null,
                'timeout' => 3600,
            ],
            'transports' => [],
            'mailer' => [
                'from' => null,
                'to' => [],
                'subject' => '[Supervisor][<server>][<program>] Error',
            ],
            'failure_event_priority' => 10,
        ];

        $this->assertSame($expected, $configuration);
    }

    public function testMiniConfigWithTransports(): void
    {
        $configuration = $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                ],
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
            ],
        ]);
        $expected = [
            'supervisor' => [
                'host' => '127.0.0.1',
                'port' => 9001,
                'username' => null,
                'password' => null,
                'timeout' => 3600,
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                    'failure' => [
                        'stop_program' => 'always',
                        'send_mail' => 'always',
                        'include_message_in_mail' => true,
                        'include_message_in_log' => false,
                    ],
                ],
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
                'subject' => '[Supervisor][<server>][<program>] Error',
            ],
            'failure_event_priority' => 10,
        ];

        $this->assertSame($expected, $configuration);
    }

    public function testMiniConfigWithProgramString(): void
    {
        $configuration = $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
            ],
        ]);
        $expected = [
            'supervisor' => [
                'host' => '127.0.0.1',
                'port' => 9001,
                'username' => null,
                'password' => null,
                'timeout' => 3600,
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                    'failure' => [
                        'stop_program' => 'always',
                        'send_mail' => 'always',
                        'include_message_in_mail' => true,
                        'include_message_in_log' => false,
                    ],
                ],
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
                'subject' => '[Supervisor][<server>][<program>] Error',
            ],
            'failure_event_priority' => 10,
        ];

        $this->assertSame($expected, $configuration);
    }

    public function testConfigWithFailureOptions(): void
    {
        $configuration = $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                    'failure' => [
                        'stop_program' => 'will-not-retry',
                        'send_mail' => 'never',
                        'include_message_in_mail' => false,
                        'include_message_in_log' => true,
                    ],
                ],
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
            ],
        ]);

        $this->assertSame([
            'transport1' => [
                'program' => 'program1',
                'failure' => [
                    'stop_program' => 'will-not-retry',
                    'send_mail' => 'never',
                    'include_message_in_mail' => false,
                    'include_message_in_log' => true,
                ],
            ],
        ], $configuration['transports']);
    }

    #[DataProvider('getTestConfigWithInvalidIncludeMessageProvider')]
    public function testConfigWithInvalidIncludeMessage(string $option): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(\sprintf('Invalid type for path "ecommit_messenger_supervisor.transports.transport1.failure.%s". Expected "bool", but got "string".', $option));

        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                    'failure' => [
                        $option => 'bad',
                    ],
                ],
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
            ],
        ]);
    }

    /**
     * @return array<array{0: string}>
     */
    public static function getTestConfigWithInvalidIncludeMessageProvider(): array
    {
        return [
            ['include_message_in_mail'],
            ['include_message_in_log'],
        ];
    }

    public function testConfigWithInvalidFailureStopProgram(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid stop_program "bad"');

        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                    'failure' => [
                        'stop_program' => 'bad',
                        'send_mail' => 'always',
                    ],
                ],
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
            ],
        ]);
    }

    public function testConfigWithInvalidFailureSendMail(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid send_mail "bad"');

        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => [
                    'program' => 'program1',
                    'failure' => [
                        'stop_program' => 'always',
                        'send_mail' => 'bad',
                    ],
                ],
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to@domain.com'],
            ],
        ]);
    }

    public function testMailerToString(): void
    {
        $configuration = $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => 'to@domain.com',
            ],
        ]);

        $expected = [
            'from' => 'from@domain.com',
            'to' => ['to@domain.com'],
            'subject' => '[Supervisor][<server>][<program>] Error',
        ];
        $this->assertSame($expected, $configuration['mailer']);
    }

    public function testMailerToArray(): void
    {
        $configuration = $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['to1@domain.com', 'to2@domain.com'],
            ],
        ]);

        $expected = [
            'from' => 'from@domain.com',
            'to' => ['to1@domain.com', 'to2@domain.com'],
            'subject' => '[Supervisor][<server>][<program>] Error',
        ];
        $this->assertSame($expected, $configuration['mailer']);
    }

    public function testMailerToChidlrenNotScalar(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('string');
        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => [['to1@domain.com']],
            ],
        ]);
    }

    public function testMailerFromNotEmail(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid email "bad"');
        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'from' => 'bad',
                'to' => ['to1@domain.com'],
            ],
        ]);
    }

    public function testMailerToNotEmail(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid email "bad"');
        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'from' => 'from@domain.com',
                'to' => ['bad'],
            ],
        ]);
    }

    public function testMissingMailerFrom(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('mailer option must be configured');
        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'to' => ['to1@domain.com'],
            ],
        ]);
    }

    public function testMissingMailerTo(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('mailer option must be configured');
        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
            'mailer' => [
                'from' => 'from@domain.com',
            ],
        ]);
    }

    public function testMissingMailerFromAndTo(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('mailer option must be configured');
        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => [
                'transport1' => 'program1',
            ],
        ]);
    }

    /**
     * @param array<mixed> $mailer
     * @param array<mixed> $expectedMailer
     */
    #[DataProvider('getTestMailerNotRequiredWhenNoTransportCanSendMailProvider')]
    public function testMailerNotRequiredWhenNoTransportCanSendMail(array $mailer, array $expectedMailer): void
    {
        $config = [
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
                'transport2' => [
                    'program' => 'program2',
                    'failure' => [
                        'stop_program' => 'never',
                        'send_mail' => 'never',
                    ],
                ],
            ],
        ];
        if ($mailer) {
            $config['mailer'] = $mailer;
        }

        $configuration = $this->processConfiguration($config);

        $this->assertSame($expectedMailer, $configuration['mailer']);
    }

    /**
     * @return array<array{0: array<mixed>, 1: array<mixed>}>
     */
    public static function getTestMailerNotRequiredWhenNoTransportCanSendMailProvider(): array
    {
        return [
            [[], ['from' => null, 'to' => [], 'subject' => '[Supervisor][<server>][<program>] Error']],
            [['from' => 'from@domain.com'], ['from' => 'from@domain.com', 'to' => [], 'subject' => '[Supervisor][<server>][<program>] Error']],
        ];
    }

    /**
     * @param array<string, array<mixed>|string> $transports
     */
    #[DataProvider('getTestMailerRequiredWhenATransportCanSendMailProvider')]
    public function testMailerRequiredWhenATransportCanSendMail(array $transports): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid configuration for path "ecommit_messenger_supervisor": mailer option must be configured (from and to) when a transport can send an email (send_mail option other than "never")');

        $this->processConfiguration([
            'supervisor' => [
                'host' => '127.0.0.1',
            ],
            'transports' => $transports,
        ]);
    }

    /**
     * @return array<array{0: array<string, array<mixed>|string>}>
     */
    public static function getTestMailerRequiredWhenATransportCanSendMailProvider(): array
    {
        return [
            'default send_mail' => [['transport1' => 'program1']],
            'always' => [['transport1' => ['program' => 'program1', 'failure' => ['send_mail' => 'always']]]],
            'will-not-retry' => [['transport1' => ['program' => 'program1', 'failure' => ['send_mail' => 'will-not-retry']]]],
            'never and always' => [[
                'transport1' => ['program' => 'program1', 'failure' => ['send_mail' => 'never']],
                'transport2' => ['program' => 'program2', 'failure' => ['send_mail' => 'always']],
            ]],
        ];
    }

    /**
     * @param array<mixed> $configs
     *
     * @return ProcessedConfiguration
     */
    protected function processConfiguration(array $configs): array
    {
        $processor = new Processor();
        /** @var ProcessedConfiguration $configuration */
        $configuration = $processor->processConfiguration(new Configuration(), ['ecommit_messenger_supervisor' => $configs]);

        return $configuration;
    }
}
