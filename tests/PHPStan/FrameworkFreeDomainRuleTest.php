<?php

declare(strict_types=1);

namespace App\Tests\PHPStan;

use App\PHPStan\FrameworkFreeDomainRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<FrameworkFreeDomainRule>
 */
final class FrameworkFreeDomainRuleTest extends RuleTestCase
{
    public function testOnlyTheDomainIsCheckedAndOnlyForFrameworks(): void
    {
        $this->analyse([__DIR__.'/Fixtures/domain.php'], [
            ['The domain must not import Doctrine\ORM\EntityManager.', 7],
            ['The domain must not import Symfony\Component\Uid\Uuid.', 8],
            ['The domain must not import Temporal\Workflow.', 13],
        ]);
    }

    protected function getRule(): Rule
    {
        return new FrameworkFreeDomainRule();
    }
}
