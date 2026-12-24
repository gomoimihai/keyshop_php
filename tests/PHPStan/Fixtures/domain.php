<?php

declare(strict_types=1);

namespace App\Domain\Event {
    use App\Domain\Order;
    use Doctrine\ORM\EntityManager;
    use Symfony\Component\Uid\Uuid;
    use SymfonyLookalike\Thing;
}

namespace App\Domain {
    use Temporal\Workflow;
}

namespace App\DomainTools {
    use Doctrine\ORM\EntityManager;
}
