<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QueueControl extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'queue_name',
        'is_paused',
        'max_concurrency',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_paused' => 'boolean',
            'max_concurrency' => 'integer',
        ];
    }
}
