<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $full_name
 * @property string $gender
 * @property Carbon $date_of_birth
 * @property string $country
 * @property string $city
 * @property string|null $education
 * @property string|null $occupation
 * @property string $marital_status
 * @property string|null $bio
 */
#[Fillable([
    'full_name',
    'gender',
    'date_of_birth',
    'country',
    'city',
    'education',
    'occupation',
    'marital_status',
    'bio',
])]
class Profile extends Model
{
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function completionPercentage(): int
    {
        $fields = [
            $this->full_name,
            $this->gender,
            $this->date_of_birth,
            $this->country,
            $this->city,
            $this->education,
            $this->occupation,
            $this->marital_status,
            $this->bio,
        ];

        $completed = count(array_filter(
            $fields,
            fn (mixed $value): bool => filled($value),
        ));

        return (int) round(($completed / count($fields)) * 100);
    }
}
