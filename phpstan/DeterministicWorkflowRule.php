<?php

declare(strict_types=1);

namespace App\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Temporal\Workflow\WorkflowInterface;

/**
 * Temporal runs workflow code again after a crash and expects the same path. A clock, a random
 * value or I/O would break that, and only in production, long after the code was merged.
 *
 * It looks at the workflow class itself and not at the classes it calls.
 *
 * @implements Rule<CallLike>
 */
final class DeterministicWorkflowRule implements Rule
{
    private const array FORBIDDEN_FUNCTIONS = [
        'time', 'microtime', 'hrtime', 'date', 'gmdate', 'getdate', 'localtime', 'strtotime', 'date_create', 'date_create_immutable',
        'rand', 'mt_rand', 'random_int', 'random_bytes', 'lcg_value', 'uniqid', 'shuffle', 'array_rand', 'str_shuffle',
        'sleep', 'usleep', 'time_nanosleep', 'time_sleep_until',
        'file_get_contents', 'file_put_contents', 'fopen', 'fsockopen', 'stream_socket_client', 'curl_init', 'curl_exec',
        'getenv', 'exec', 'shell_exec', 'proc_open', 'error_log',
    ];

    /** Creating one of these reads the clock or opens a connection. */
    private const array FORBIDDEN_CLASSES = [\DateTimeInterface::class, \Random\Randomizer::class, \PDO::class, \Redis::class];

    /** Static methods that read the clock or make a random value. */
    private const array FORBIDDEN_METHODS = ['now', 'today', 'tomorrow', 'yesterday', 'v1', 'v4', 'v6', 'v7'];

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $class = $scope->getClassReflection();
        if (null === $class || [] === $class->getNativeReflection()->getAttributes(WorkflowInterface::class)) {
            return [];
        }

        $call = $this->forbiddenCall($node, $scope);
        if (null === $call) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('Workflow code must be deterministic, but it calls %s.', $call))
                ->identifier('keyshop.workflowNotDeterministic')
                ->tip('Move it into an activity, or use Workflow::now(), Workflow::uuid(), Workflow::timer() or Workflow::sideEffect().')
                ->build(),
        ];
    }

    private function forbiddenCall(CallLike $node, Scope $scope): ?string
    {
        if ($node instanceof FuncCall && $node->name instanceof Name) {
            $function = $node->name->toLowerString();

            return \in_array($function, self::FORBIDDEN_FUNCTIONS, true) ? $function.'()' : null;
        }

        if ($node instanceof New_ && $node->class instanceof Name) {
            foreach ($scope->getType($node)->getObjectClassReflections() as $class) {
                foreach (self::FORBIDDEN_CLASSES as $forbidden) {
                    if ($class->is($forbidden)) {
                        return 'new '.$class->getName().'()';
                    }
                }
            }
        }

        if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
            $class = $scope->resolveName($node->class);

            // Temporal's own versions, such as Workflow::now(), are recorded in the history.
            return \in_array($node->name->toLowerString(), self::FORBIDDEN_METHODS, true) && 'Temporal\Workflow' !== $class
                ? $class.'::'.$node->name->toString().'()'
                : null;
        }

        return null;
    }
}
