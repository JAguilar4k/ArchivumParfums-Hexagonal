<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Persistence\Models;

use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $business_id
 * @property string $name
 * @property ?string $contact_name
 * @property ?string $phone
 * @property ?string $email
 * @property int $lead_time_days
 * @property ?string $notes
 * @property bool $is_active
 */
#[Table('suppliers')]
#[Fillable(['id', 'business_id', 'name', 'contact_name', 'phone', 'email', 'lead_time_days', 'notes', 'is_active'])]
#[UseFactory(SupplierFactory::class)]
final class SupplierModel extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory, HasUuids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lead_time_days' => 'integer', 'is_active' => 'boolean'];
    }
}
