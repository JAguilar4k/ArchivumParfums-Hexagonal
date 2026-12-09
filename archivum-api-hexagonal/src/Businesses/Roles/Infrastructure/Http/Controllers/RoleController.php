<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure\Http\Controllers;

use Dedoc\Scramble\Attributes\Response as ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Businesses\Roles\Application\UseCases\CreateRole;
use Src\Businesses\Roles\Application\UseCases\DeleteRole;
use Src\Businesses\Roles\Application\UseCases\EditRole;
use Src\Businesses\Roles\Application\UseCases\ListRoles;
use Src\Businesses\Roles\Application\UseCases\ShowRole;
use Src\Businesses\Roles\Infrastructure\Http\Requests\SaveRoleRequest;
use Src\Businesses\Roles\Infrastructure\Http\Requests\StoreRoleRequest;
use Src\Businesses\Roles\Infrastructure\Http\Resources\RoleResource;

final readonly class RoleController
{
    /** List the editable roles of the business of the session. */
    public function index(ListRoles $roles): AnonymousResourceCollection
    {
        return RoleResource::collection($roles->execute());
    }

    /** Show one role of the business. */
    public function show(string $rol, ShowRole $show): RoleResource
    {
        return new RoleResource($show->execute($rol));
    }

    /** Create a role for the staff of the business. */
    public function store(StoreRoleRequest $request, CreateRole $create): JsonResponse
    {
        $role = $create->execute($request->toFields());

        return new RoleResource($role)->response()
            ->setStatusCode(Response::HTTP_CREATED)
            ->header('Location', route('businesses.roles.show', ['rol' => $role->id]));
    }

    /** Edit a role. Changing permissions closes the sessions of its assigned accounts. */
    public function update(SaveRoleRequest $request, string $rol, EditRole $edit): RoleResource
    {
        return new RoleResource($edit->execute($rol, $request->toFields()));
    }

    /** Delete a role with no assigned staff. */
    public function destroy(string $rol, DeleteRole $delete): Response
    {
        $delete->execute($rol);

        return response()->noContent();
    }

    /** List the keys and descriptions of the assignable permissions. */
    #[ApiResponse(type: 'array{data: list<array{clave: string, descripcion: string}>}')]
    public function permissions(): JsonResponse
    {
        $permissions = array_map(fn (string $ability): array => [
            'clave' => $ability,
            'descripcion' => __("roles.abilities.{$ability}"),
        ], Ability::assignable());

        return response()->json(['data' => $permissions]);
    }
}
