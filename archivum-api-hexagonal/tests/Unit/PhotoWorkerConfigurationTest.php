<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Container\Container;

it('uses the same photo widths in Wrangler and the API', function (): void {
    $root = dirname(__DIR__, 2);
    $wrangler = json_decode((string) file_get_contents($root.'/deploy/cloudflare/wrangler.jsonc'), true, flags: JSON_THROW_ON_ERROR);

    $previousContainer = Container::getInstance();
    $container = new Container;
    $container->instance('config', new Repository(['files' => require $root.'/config/files.php']));
    Container::setInstance($container);

    try {
        expect($wrangler['vars']['IMAGE_WIDTHS'])->toBe(implode(',', config('files.r2_image_widths')));
    } finally {
        Container::setInstance($previousContainer);
    }
});
