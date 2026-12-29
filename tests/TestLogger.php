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

namespace Ecommit\MessengerSupervisorBundle\Tests;

use Psr\Log\AbstractLogger;

class TestLogger extends AbstractLogger
{
    /**
     * @var list<array{level: mixed, message: string, context: mixed[]}>
     */
    public array $records = [];

    /**
     * @param string|\Stringable $message
     * @param mixed[]            $context
     */
    public function log($level, $message, array $context = []): void
    {
        $this->records[] = [
            'level' => $level,
            'message' => (string) $message,
            'context' => $context,
        ];
    }

    /**
     * @return list<array{0: mixed, 1: string}>
     */
    public function getLevelsAndMessages(): array
    {
        return array_map(static fn (array $record): array => [$record['level'], $record['message']], $this->records);
    }
}
