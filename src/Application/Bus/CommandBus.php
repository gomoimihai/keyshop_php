<?php

declare(strict_types=1);

namespace App\Application\Bus;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

final class CommandBus
{
    use HandleTrait;

    public function __construct(#[Autowire(service: 'command.bus')] MessageBusInterface $messageBus)
    {
        $this->messageBus = $messageBus;
    }

    /**
     * @template TResult
     *
     * @param Command<TResult> $command
     *
     * @return TResult
     */
    public function execute(Command $command): mixed
    {
        /* @var TResult */
        return $this->handle($command);
    }
}
