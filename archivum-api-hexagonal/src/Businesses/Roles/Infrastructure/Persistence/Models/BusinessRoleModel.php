<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $business_id
 * @property string $name
 * @property string $abilities
 */
#[Table('business_roles')]
#[Fillable(['id', 'business_id', 'name', 'abilities'])]
final class BusinessRoleModel extends Model
{
    use HasUuids;
}
