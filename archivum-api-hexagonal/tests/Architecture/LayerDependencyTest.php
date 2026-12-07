<?php

declare(strict_types=1);

use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;

/**
 * Namespaces of every layer of a given name under src/, such as Src\Shared\Domain.
 *
 * @return list<string>
 */
function layerNamespaces(string $layer): array
{
    $paths = [
        ...glob(dirname(__DIR__, 2)."/src/*/{$layer}", GLOB_ONLYDIR) ?: [],
        ...glob(dirname(__DIR__, 2)."/src/*/*/{$layer}", GLOB_ONLYDIR) ?: [],
    ];

    return array_map(
        fn (string $path): string => 'Src\\'.str_replace('/', '\\', substr($path, strlen(dirname(__DIR__, 2)) + 5)),
        $paths,
    );
}

function assertNoFrameworkDependencies(string $layer): void
{
    $directory = dirname(__DIR__, 2).'/'.str_replace('\\', '/', lcfirst($layer));
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
    $parser = (new ParserFactory)->createForNewestSupportedVersion();
    $resolver = new NodeTraverser(new NameResolver);
    $finder = new NodeFinder;
    $dependencies = [];

    // Read references from the layer's source so optional vendor integrations need not be autoloaded.
    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $nodes = $resolver->traverse($parser->parse((string) file_get_contents($file->getPathname())) ?? []);

        foreach ($finder->findInstanceOf($nodes, Name::class) as $name) {
            if (preg_match('/^(Illuminate|Laravel)(\\\\|$)/i', $name->toString()) === 1) {
                $dependencies[] = $file->getPathname().':'.$name->getStartLine().' uses '.$name->toString();
            }
        }
    }

    expect($dependencies)->toBe([]);
}

/**
 * Root namespaces of the modules a domain must not know, given the domain namespace.
 *
 * @return list<string>
 */
function foreignModules(string $domain): array
{
    $parts = explode('\\', $domain);
    $own = $parts[1] === 'Shared' ? 'Src\\Shared' : "Src\\{$parts[1]}\\{$parts[2]}";

    return array_values(array_filter(
        array_map(fn (string $namespace): string => substr($namespace, 0, -strlen('\\Domain')), layerNamespaces('Domain')),
        fn (string $module): bool => $module !== $own && ! str_ends_with($module, '\\Shared') && $module !== 'Src\\Shared',
    ));
}

foreach (layerNamespaces('Domain') as $domain) {
    arch("the domain {$domain} does not depend on the framework", function () use ($domain) {
        assertNoFrameworkDependencies($domain);
    });

    $outer = [...layerNamespaces('Application'), ...layerNamespaces('Infrastructure')];

    if ($outer !== []) {
        arch("the domain {$domain} does not depend on application or infrastructure code", function () use ($domain, $outer) {
            expect($domain)->not->toUse($outer);
        });
    }

    $foreign = foreignModules($domain);

    if ($foreign !== []) {
        arch("the domain {$domain} only knows its module, the shared kernels and allowed identities", function () use ($domain, $foreign) {
            $identities = match ($domain) {
                'Src\\Purchasing\\SupplierPrices\\Domain', 'Src\\Purchasing\\PurchaseOrders\\Domain' => [PerfumeVariantId::class, SupplierId::class],
                default => [],
            };

            expect($domain)->not->toUse($foreign)->ignoring($identities);
        });
    }
}

foreach (layerNamespaces('Application') as $application) {
    arch("the application layer {$application} does not depend on the framework", function () use ($application) {
        assertNoFrameworkDependencies($application);
    });

    $infrastructure = layerNamespaces('Infrastructure');

    if ($infrastructure !== []) {
        arch("the application layer {$application} does not depend on infrastructure code", function () use ($application, $infrastructure) {
            expect($application)->not->toUse($infrastructure);
        });
    }
}
