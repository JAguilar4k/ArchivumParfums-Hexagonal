<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireOperationsCredentials
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction()) {
            return $next($request);
        }

        abort_unless($request->secure(), Response::HTTP_FORBIDDEN);

        $user = config('archivum.operations.user');
        $password = config('archivum.operations.password');

        if (! is_string($user) || $user === '' || ! is_string($password) || $password === '') {
            $this->challenge();
        }

        $userMatches = hash_equals($user, $request->getUser() ?? '');
        $passwordMatches = hash_equals($password, $request->getPassword() ?? '');

        if (! $userMatches || ! $passwordMatches) {
            $this->challenge();
        }

        $request->attributes->set(self::class, true);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function challenge(): never
    {
        abort(Response::HTTP_UNAUTHORIZED, headers: [
            'WWW-Authenticate' => 'Basic realm="ArchivumParfums"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
