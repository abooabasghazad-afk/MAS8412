<?php

$base = '/home/mastim';
$output = $base . '/mas-route-check-result.txt';

try {
    if (!is_file($base . '/vendor/autoload.php')) {
        throw new RuntimeException('vendor/autoload.php missing');
    }

    if (!is_file($base . '/bootstrap/app.php')) {
        throw new RuntimeException('bootstrap/app.php missing');
    }

    chdir($base);

    require $base . '/vendor/autoload.php';
    $app = require $base . '/bootstrap/app.php';

    $kernel = $app->make(
        \Illuminate\Contracts\Console\Kernel::class
    );
    $kernel->bootstrap();

    $routes = $app->make('router')->getRoutes();
    $found = [];

    foreach ($routes as $route) {
        if (in_array($route->uri(), ['health', 'ready'], true)) {
            $found[] = implode('|', $route->methods())
                . ' ' . $route->uri()
                . ' ' . $route->getActionName();
        }
    }

    $result = "BOOTSTRAP OK\n";
    $result .= "BASE PATH: " . $app->basePath() . "\n";
    $result .= "ROUTES:\n";
    $result .= $found
        ? implode("\n", $found)
        : "HEALTH AND READY NOT FOUND";

    file_put_contents($output, $result);

} catch (\Throwable $e) {
    file_put_contents(
        $output,
        "ERROR: " . get_class($e) . "\n" . $e->getMessage()
    );
}