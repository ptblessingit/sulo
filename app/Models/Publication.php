<?php

namespace App\Models;

use App\Enums\PublicationCycleType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Terbitan (mis. Majalah Jemaat, Renungan Harian). Struktur sama dengan SIGET. */
class Publication extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'cycle_type', 'editions_per_year', 'carry_forward_orders', 'default_shipping_month', 'is_active', 'metadata'];

    protected $attributes = ['editions_per_year' => 1, 'carry_forward_orders' => false, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'cycle_type' => PublicationCycleType::class,
            'editions_per_year' => 'integer',
            'carry_forward_orders' => 'boolean',
            'default_shipping_month' => 'integer',
            'is_active' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function editions(): HasMany
    {
        return $this->hasMany(PublicationEdition::class);
    }
}
