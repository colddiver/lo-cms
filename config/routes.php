<?php
declare(strict_types=1);

/**
 * Routes. URLs are the same in every language; the locale is not part of the
 * route (a document can be linked in a language with ?lang=fr_CA).
 * Sign-in routes (/login, /logout, /verify, ...) come from CakeDC/Users.
 */
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    $routes->scope('/', function (RouteBuilder $builder): void {
        $builder->connect('/', ['controller' => 'Home', 'action' => 'index']);
        $builder->connect('/language', ['controller' => 'Language', 'action' => 'switch'])->setMethods(['POST']);
        $builder->connect('/account', ['controller' => 'Account', 'action' => 'edit']);
        // The manual. Outside /admin: instructors and readers need it. The slug is pinned to the
        // shape of a topic directory so a stray path cannot reach the file lookup.
        $builder->connect('/help', ['controller' => 'Help', 'action' => 'index']);
        $builder->connect('/help/{slug}/figures/{file}', ['controller' => 'Help', 'action' => 'figure'])
            ->setPass(['slug', 'file'])
            ->setPatterns(['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*', 'file' => '[a-z0-9]+(?:-[a-z0-9]+)*\.[a-z]{2,3}\.png']);
        $builder->connect('/help/{slug}', ['controller' => 'Help', 'action' => 'view'])
            ->setPass(['slug'])
            ->setPatterns(['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*']);
        $builder->connect('/units/{key}', ['controller' => 'Units', 'action' => 'view'])
            ->setPass(['key'])
            ->setPatterns(['key' => '[A-Za-z0-9_-]+']);
        $builder->connect('/search', ['controller' => 'Search', 'action' => 'index']);
        $builder->connect('/locks/{action}', ['controller' => 'Locks'])->setPatterns(['action' => 'renew|release']);
        $builder->fallbacks();
    });

    $routes->prefix('Admin', function (RouteBuilder $builder): void {
        $builder->connect('/', ['controller' => 'Dashboard', 'action' => 'index']);
        $builder->connect('/ai', ['controller' => 'Ai', 'action' => 'settings']);
        $builder->fallbacks();
    });
};
