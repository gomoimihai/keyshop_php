<?php

declare(strict_types=1);

namespace App\Http\GraphQl;

use App\Application\Bus\QueryBus;
use App\Application\Query\GetOrder;
use App\Application\Query\ListGames;
use App\Domain\Exception\OrderNotFound;
use GraphQL\Error\Error;
use GraphQL\Executor\ExecutionResult;
use GraphQL\GraphQL;
use GraphQL\Utils\BuildSchema;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * A second way to read, on the same query bus as the REST routes. So the rule that only a
 * completed order shows its key exists once, behind the bus. Buying stays in REST.
 *
 * @phpstan-import-type SerializableError from ExecutionResult
 */
#[AsController]
final readonly class GraphQlController
{
    /** Roughly the number of fields. One request could otherwise ask for thousands of orders. */
    private const int MAX_COMPLEXITY = 200;

    public function __construct(
        private QueryBus $queryBus,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/graphql', methods: ['POST'], format: 'json')]
    public function __invoke(#[MapRequestPayload] GraphQlRequest $request): JsonResponse
    {
        $result = GraphQL::executeQuery(
            BuildSchema::build((string) file_get_contents(__DIR__.'/schema.graphql')),
            $request->query,
            $this->resolvers(),
            variableValues: $request->variables,
            operationName: $request->operationName,
            executionOptions: ['maxQueryComplexity' => self::MAX_COMPLEXITY],
        );
        $result->setErrorsHandler($this->logInternalErrors(...));

        // 200 even with errors, as usual in GraphQL: a part of the answer can still be good.
        return new JsonResponse($result->toArray(), headers: ['Cache-Control' => 'no-store']);
    }

    /**
     * Fields without a resolver are read from the property of the same name.
     *
     * @return array<string, \Closure>
     */
    private function resolvers(): array
    {
        $games = new GameLoader($this->queryBus);

        return [
            'games' => fn (): array => $this->queryBus->ask(new ListGames()),
            'order' => function (mixed $root, array $args) use ($games): ?array {
                \assert(\is_string($args['id'])); // the schema guarantees it

                return $this->order($args['id'], $games);
            },
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function order(string $id, GameLoader $games): ?array
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        try {
            $order = $this->queryBus->ask(new GetOrder($id));
        } catch (OrderNotFound) {
            return null;
        }

        return [
            'id' => $order->id,
            'status' => strtoupper($order->status->value),
            'priceCents' => $order->priceCents,
            // A closure, so it only runs if the client asked for the game.
            'game' => static fn () => null === $order->gameId ? null : $games->load($order->gameId),
            'key' => $order->key,
        ];
    }

    /**
     * The client sees "Internal server error" for anything that is not its own mistake. The
     * reason goes to the log.
     *
     * @param list<Error>                             $errors
     * @param callable(\Throwable): SerializableError $formatter
     *
     * @return list<SerializableError>
     */
    private function logInternalErrors(array $errors, callable $formatter): array
    {
        foreach ($errors as $error) {
            if (!$error->isClientSafe()) {
                $this->logger->error('A GraphQL field failed.', ['exception' => $error->getPrevious() ?? $error]);
            }
        }

        return array_map($formatter, $errors);
    }
}
