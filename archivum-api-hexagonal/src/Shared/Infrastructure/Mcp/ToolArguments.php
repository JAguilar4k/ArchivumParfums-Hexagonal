<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Mcp;

use Illuminate\Contracts\Container\Container;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Redirector;

/** Validates the arguments of an MCP tool with the Form Request of its endpoint, so both accept the same. */
final readonly class ToolArguments
{
    public function __construct(private Container $container) {}

    /**
     * Build the request from the arguments and validate it. A ValidationException becomes an error of the tool.
     *
     * @template TRequest of FormRequest
     *
     * @param  class-string<TRequest>  $request
     * @param  array<string, mixed>  $arguments
     * @return TRequest
     */
    public function validate(string $request, array $arguments): FormRequest
    {
        $validated = $request::create('/', 'GET', $arguments);
        $validated->setContainer($this->container)->setRedirector($this->container->make(Redirector::class));
        $validated->validateResolved();

        return $validated;
    }
}
