<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Exception\KeyNotAssignable;
use App\Domain\Game;
use App\Domain\KeyCode;
use App\Domain\LicenseKey;
use App\Domain\Order;
use PHPUnit\Framework\TestCase;

final class LicenseKeyTest extends TestCase
{
    public function testBelongsToTheOrderItWasReservedForAndRepeatingIsHarmless(): void
    {
        $game = new Game('game-1', 'Neon Drift', 1999);
        $order = new Order('order-1', $game, 'buyer@example.com');
        $key = new LicenseKey('key-1', $game, new KeyCode('SECRET'));

        $key->reserveFor($order);
        $key->reserveFor($order);

        self::assertSame($order, $key->order);
    }

    public function testCannotMoveToAnotherOrder(): void
    {
        $game = new Game('game-1', 'Neon Drift', 1999);
        $key = new LicenseKey('key-1', $game, new KeyCode('SECRET'));
        $key->reserveFor(new Order('order-1', $game, 'first@example.com'));

        $this->expectException(KeyNotAssignable::class);
        $key->reserveFor(new Order('order-2', $game, 'second@example.com'));
    }

    public function testCannotBeUsedForAnotherGame(): void
    {
        $key = new LicenseKey('key-1', new Game('game-1', 'Neon Drift', 1999), new KeyCode('SECRET'));

        $this->expectException(KeyNotAssignable::class);
        $key->reserveFor(new Order('order-1', new Game('game-2', 'Hollow Station', 2999), 'buyer@example.com'));
    }

    public function testDumpingOrEncodingAKeyDoesNotShowItsCode(): void
    {
        $key = new LicenseKey('key-1', new Game('game-1', 'Neon Drift', 1999), new KeyCode('SECRET'));

        self::assertStringNotContainsString('SECRET', print_r($key, true));
        self::assertStringNotContainsString('SECRET', (string) json_encode($key));
        self::assertSame('SECRET', $key->code->reveal());
    }

    public function testReleasingPutsTheKeyBackInStockAndRepeatingIsHarmless(): void
    {
        $game = new Game('game-1', 'Neon Drift', 1999);
        $key = new LicenseKey('key-1', $game, new KeyCode('SECRET'));
        $key->reserveFor(new Order('order-1', $game, 'buyer@example.com'));

        $key->release();
        $key->release();

        self::assertNull($key->order);
    }

    public function testCannotReleaseAKeyThatHasAlreadyBeenSold(): void
    {
        $game = new Game('game-1', 'Neon Drift', 1999);
        $order = new Order('order-1', $game, 'buyer@example.com');
        $key = new LicenseKey('key-1', $game, new KeyCode('SECRET'));
        $key->reserveFor($order);
        $order->markReserved();
        $order->complete();

        $this->expectException(KeyNotAssignable::class);
        $key->release();
    }
}
