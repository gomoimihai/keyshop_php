<?php

declare(strict_types=1);

namespace App\Tests\PHPStan;

use App\PHPStan\ActivityLimitsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ActivityLimitsRule>
 */
final class ActivityLimitsRuleTest extends RuleTestCase
{
    public function testEveryActivityStubNeedsATimeLimitAndARetryPolicy(): void
    {
        $this->analyse([__DIR__.'/Fixtures/workflows.php'], [
            ['This activity stub does not call withStartToCloseTimeout() and withRetryOptions() on its options.', 30],
            ['This activity stub does not call withRetryOptions() on its options.', 31],
        ]);
    }

    protected function getRule(): Rule
    {
        return new ActivityLimitsRule();
    }
}
