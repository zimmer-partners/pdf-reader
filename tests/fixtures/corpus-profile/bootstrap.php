<?php

declare(strict_types=1);

// Registers the autoloader of the made-up project of the fixture, as the bootstrap file of a real project would.
spl_autoload_register(static function (string $class): void {
    $prefix = 'FixtureProject\\';

    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
});
