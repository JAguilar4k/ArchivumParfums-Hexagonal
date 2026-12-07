<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\OpenApi;

use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;

/**
 * Document the fields of a DELETE in its body.
 *
 * Scramble puts them in the address, where a password would end up in the logs of the server.
 */
final class DeleteBody
{
    public static function document(Operation $operation): void
    {
        if ($operation->method !== 'delete') {
            return;
        }

        $body = new ObjectType;
        $required = [];
        $others = [];

        foreach ($operation->parameters as $parameter) {
            if ($parameter instanceof Parameter && $parameter->in === 'query' && $parameter->schema instanceof Schema) {
                $body->addProperty($parameter->name, $parameter->schema->type);
                $required = $parameter->required ? [...$required, $parameter->name] : $required;
            } else {
                $others[] = $parameter;
            }
        }

        if ($body->properties === []) {
            return;
        }

        $operation->parameters = $others;
        $operation->addRequestBodyObject(RequestBodyObject::make()->required()->setContent('application/json', Schema::fromType($body->setRequired($required))));
    }
}
