<?php

declare(strict_types=1);

namespace App\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Temporal\Workflow;

/**
 * Temporal's default is to retry an activity forever, which can be right, but must be a decision
 * that somebody made. So every activity stub has to set a time limit and a retry policy.
 *
 * The options have to be written inside the call, because the rule does not follow variables.
 *
 * @implements Rule<StaticCall>
 */
final class ActivityLimitsRule implements Rule
{
    private const array REQUIRED = ['withStartToCloseTimeout', 'withRetryOptions'];

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->class instanceof Name || Workflow::class !== $scope->resolveName($node->class)) {
            return [];
        }
        if (!$node->name instanceof Identifier || 'newactivitystub' !== $node->name->toLowerString()) {
            return [];
        }

        $missing = array_diff(self::REQUIRED, $this->methodsCalledOnOptions($node));
        if ([] === $missing) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('This activity stub does not call %s() on its options.', implode('() and ', $missing)))
                ->identifier('keyshop.activityWithoutLimits')
                ->build(),
        ];
    }

    /**
     * For ActivityOptions::new()->withA()->withB(), the tree starts at withB() and leads back.
     *
     * @return list<string>
     */
    private function methodsCalledOnOptions(StaticCall $node): array
    {
        $argument = $node->args[1] ?? null;
        $expression = $argument instanceof Arg ? $argument->value : null;
        $methods = [];

        while ($expression instanceof MethodCall) {
            if ($expression->name instanceof Identifier) {
                $methods[] = $expression->name->toString();
            }
            $expression = $expression->var;
        }

        return $methods;
    }
}
