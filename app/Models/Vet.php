<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'phone', 'address'])]
class Vet extends Model
{
    use SoftDeletes;

    /**
     * @return HasMany<DogVet, $this>
     */
    public function dogLinks(): HasMany
    {
        return $this->hasMany(DogVet::class);
    }
}
