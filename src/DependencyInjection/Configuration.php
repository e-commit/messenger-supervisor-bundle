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

namespace Ecommit\MessengerSupervisorBundle\DependencyInjection;

use Ecommit\MessengerSupervisorBundle\EventListener\WorkerMessageFailedEventListener;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\NoRFCWarningsValidation;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * @phpstan-type ProcessedConfiguration array{
 *     transports: Transports,
 *     supervisor: SupervisorConfig,
 *     mailer: MailerConfig,
 *     failure_event_priority: int
 * }
 * @phpstan-type Transports array<string, Transport>
 * @phpstan-type Transport array{
 *      program: string,
 *      failure: array{
 *          stop_program: WorkerMessageFailedEventListener::FAILURE_ACTION_*,
 *          send_mail: WorkerMessageFailedEventListener::FAILURE_ACTION_*,
 *          include_message_in_mail: bool,
 *          include_message_in_log: bool,
 *      },
 *  }
 * @phpstan-type SupervisorConfig array{
 *     host: string,
 *     port: int,
 *     username: ?string,
 *     password: ?string,
 *     timeout: int,
 * }
 * @phpstan-type MailerConfig array{
 *     from: ?string,
 *     to: string[],
 *     subject: string,
 * }
 */
class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('ecommit_messenger_supervisor');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->arrayNode('transports')
                    ->useAttributeAsKey('name')
                    ->normalizeKeys(false)
                    ->arrayPrototype()
                        ->beforeNormalization()
                            ->ifString()
                            ->then(static fn (string $v) => ['program' => $v])
                        ->end()
                        ->children()
                            ->stringNode('program')->isRequired()->cannotBeEmpty()->end()
                            ->arrayNode('failure')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->stringNode('stop_program')
                                        ->defaultValue(WorkerMessageFailedEventListener::FAILURE_ACTION_ALWAYS)
                                        ->validate()
                                            ->ifNotInArray([WorkerMessageFailedEventListener::FAILURE_ACTION_ALWAYS, WorkerMessageFailedEventListener::FAILURE_ACTION_WILL_NOT_RETRY, WorkerMessageFailedEventListener::FAILURE_ACTION_NEVER])
                                            ->thenInvalid('Invalid stop_program %s')
                                        ->end()
                                    ->end()
                                    ->stringNode('send_mail')
                                        ->defaultValue(WorkerMessageFailedEventListener::FAILURE_ACTION_ALWAYS)
                                        ->validate()
                                            ->ifNotInArray([WorkerMessageFailedEventListener::FAILURE_ACTION_ALWAYS, WorkerMessageFailedEventListener::FAILURE_ACTION_WILL_NOT_RETRY, WorkerMessageFailedEventListener::FAILURE_ACTION_NEVER])
                                            ->thenInvalid('Invalid send_mail %s')
                                        ->end()
                                    ->end()
                                    ->booleanNode('include_message_in_mail')->defaultTrue()->end()
                                    ->booleanNode('include_message_in_log')->defaultFalse()->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('supervisor')
                    ->isRequired()
                    ->children()
                        ->stringNode('host')->isRequired()->cannotBeEmpty()->end()
                        ->integerNode('port')->defaultValue(9001)->end()
                        ->scalarNode('username')->defaultNull()->validate()->always(static fn (mixed $v): ?string => \is_scalar($v) ? (string) $v : null)->end()->end()
                        ->scalarNode('password')->defaultNull()->validate()->always(static fn (mixed $v): ?string => \is_scalar($v) ? (string) $v : null)->end()->end()
                        ->integerNode('timeout')->defaultValue(3600)->end()
                    ->end()
                ->end()
                ->arrayNode('mailer')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('from')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(fn (mixed $v) => !$this->validateEmail($v))
                                ->thenInvalid('Invalid email %s')
                            ->end()
                        ->end()
                        ->arrayNode('to')
                            ->defaultValue([])
                            ->stringPrototype()
                                ->validate()
                                    ->ifTrue(fn (mixed $v) => !$this->validateEmail($v))
                                    ->thenInvalid('Invalid email %s')
                                ->end()
                            ->end()
                            ->beforeNormalization()
                                ->ifString()
                                ->then(static fn (string $v) => [$v])
                            ->end()
                        ->end()
                        ->stringNode('subject')->defaultValue('[Supervisor][<server>][<program>] Error')->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->integerNode('failure_event_priority')->defaultValue(10)->end()
            ->end()
            ->validate()
                ->ifTrue(static function (mixed $v): bool {
                    /** @var ProcessedConfiguration $v */
                    if (!empty($v['mailer']['from']) && !empty($v['mailer']['to'])) {
                        return false;
                    }

                    // The mailer is required only if a transport can send an email
                    foreach ($v['transports'] as $transport) {
                        if (WorkerMessageFailedEventListener::FAILURE_ACTION_NEVER !== $transport['failure']['send_mail']) {
                            return true;
                        }
                    }

                    return false;
                })
                ->thenInvalid('mailer option must be configured (from and to) when a transport can send an email (send_mail option other than "never")')
            ->end()
        ;

        return $treeBuilder;
    }

    protected function validateEmail(mixed $email): bool
    {
        $validator = new EmailValidator();

        return \is_string($email) && $validator->isValid($email, new NoRFCWarningsValidation());
    }
}
