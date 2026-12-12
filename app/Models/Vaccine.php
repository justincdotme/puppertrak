<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name'])]
class Vaccine extends Model
{
    use SoftDeletes;

    public const RABIES = 'Rabies';

    public const DA2PP = 'DA2PP';
}
