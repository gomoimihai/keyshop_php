<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthEndpointTest extends WebTestCase
{
    public function testReportsRealPostgresAndRedisAsUp(): void
    {
        $client = self::createClient();
        $client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        self::assertStringMatchesFormat(
            '{"status":"up","checks":{"postgres":{"status":"up","durationMs":%d},"redis":{"status":"up","durationMs":%d}}}',
            (string) $client->getResponse()->getContent(),
        );
    }
}
