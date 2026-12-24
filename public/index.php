<?php

declare(strict_types=1);

use App\Kernel;

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

// The Symfony Runtime calls this closure once per request. There is no app.listen():
// PHP-FPM owns the process and the socket.
return static function (array $context): Kernel {
    assert(is_string($context['APP_ENV']));

    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
