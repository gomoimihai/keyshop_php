<?php

declare(strict_types=1);

namespace App\Tests\PHPStan;

use App\PHPStan\DeterministicWorkflowRule;
use Carbon\CarbonImmutable;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * @extends RuleTestCase<DeterministicWorkflowRule>
 */
final class DeterministicWorkflowRuleTest extends RuleTestCase
{
    private const string TIP = 'Move it into an activity, or use Workflow::now(), Workflow::uuid(), Workflow::timer() or Workflow::sideEffect().';

    public function testFindsWhatChangesBetweenTwoRunsAndOnlyInWorkflows(): void
    {
        $this->analyse([__DIR__.'/Fixtures/workflows.php'], [
            [$this->message('time()'), 20, self::TIP],
            [$this->message('random_int()'), 21, self::TIP],
            [$this->message('new DateTimeImmutable()'), 22, self::TIP],
            [$this->message('new '.CarbonImmutable::class.'()'), 23, self::TIP],
            [$this->message(CarbonImmutable::class.'::now()'), 24, self::TIP],
            [$this->message(Uuid::class.'::v4()'), 25, self::TIP],
        ]);
    }

    protected function getRule(): Rule
    {
        return new DeterministicWorkflowRule();
    }

    private function message(string $call): string
    {
        return \sprintf('Workflow code must be deterministic, but it calls %s.', $call);
    }
}
