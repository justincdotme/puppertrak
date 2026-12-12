<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A stretch during which nothing was expected for a dog.
 */
#[Fillable(['dog_id', 'kind', 'started_at', 'ended_at'])]
class DogTrackingPause extends Model
{
    use SoftDeletes;

    public const string KIND_ARCHIVED = 'archived';

    public const string KIND_HIDDEN = 'hidden';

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
            'started_at' => 'datetime',
            'ended_at'   => 'datetime',
        ];
    }
}
