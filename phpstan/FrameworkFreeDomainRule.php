<?php

declare(strict_types=1);

namespace App\PHPStan;

use PhpParser\Node;
use PhpParser\Node\UseItem;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The domain holds the business rules and must not depend on a framework.
 *
 * @implements Rule<UseItem>
 */
final class FrameworkFreeDomainRule implements Rule
{
    private const array FORBIDDEN = ['Symfony', 'Doctrine', 'Temporal'];

    public function getNodeType(): string
    {
        // One imported name, such as the "Doctrine\ORM\EntityManager" in a "use" line.
        return UseItem::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        // The added backslash makes App\Domain itself match, but not App\DomainTools.
        if (!str_starts_with($scope->getNamespace().'\\', 'App\Domain\\')) {
            return [];
        }

        $import = $node->name->toString();
        foreach (self::FORBIDDEN as $framework) {
            if (str_starts_with($import, $framework.'\\')) {
                return [
                    RuleErrorBuilder::message(\sprintf('The domain must not import %s.', $import))
                        ->identifier('keyshop.domainImportsFramework')
                        ->build(),
                ];
            }
        }

        return [];
    }
}
