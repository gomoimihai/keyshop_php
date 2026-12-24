<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class DevControlsTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $_ENV['DEMO_CONTROLS_ENABLED'] = '0';
        parent::tearDown();
    }

    #[TestWith(['GET', '/dev/scenario'])]
    #[TestWith(['PUT', '/dev/scenario/declined'])]
    #[TestWith(['POST', '/dev/last-key'])]
    #[TestWith(['POST', '/dev/restock'])]
    public function testTheControlsDoNotExistWithoutTheFlag(string $method, string $path): void
    {
        self::createClient()->request($method, $path);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAScenarioIsPassedOnToTheProvider(): void
    {
        $_ENV['DEMO_CONTROLS_ENABLED'] = '1';
        $client = self::createClient();
        $response = new JsonMockResponse([]);
        self::getContainer()->set('payment.client', new MockHttpClient($response, 'http://payment'));

        $client->request('PUT', '/dev/scenario/declined');

        self::assertResponseIsSuccessful();
        self::assertSame('{"rates":{"declined":100}}', $response->getRequestOptions()['body']);
    }
}
