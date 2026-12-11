<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['dog_id', 'vet_id', 'role', 'used_for', 'notes', 'valid_through'])]
class DogVet extends Model
{
    use SoftDeletes;

    public const ROLE_PRIMARY = 'primary';

    public const ROLE_EMERGENCY = 'emergency';

    public const ROLE_OTHER = 'other';

    /**
     * Laravel would guess "dog_vets" for this link table.
     *
     * @var string
     */
    protected $table = 'dog_vet';

    /**
     * @return BelongsTo<Dog, $this>
     */
    public function dog(): BelongsTo
    {
        return $this->belongsTo(Dog::class);
    }

    /**
     * @return BelongsTo<Vet, $this>
     */
    public function vet(): BelongsTo
    {
        return $this->belongsTo(Vet::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valid_through' => 'date',
        ];
    }
}
