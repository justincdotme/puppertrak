<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['dog_id', 'weight', 'unit', 'measured_on', 'is_estimated'])]
class DogWeight extends Model
{
    use SoftDeletes;

    /**
     * @return BelongsTo<Dog, $this>
     */
    public function dog(): BelongsTo
    {
        return $this->belongsTo(Dog::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight'       => 'decimal:2',
            'measured_on'  => 'date',
            'is_estimated' => 'boolean',
        ];
    }
}
