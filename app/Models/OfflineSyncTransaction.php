<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfflineSyncTransaction extends Model
{
    public const APPLIED = 'applied';

    public const CONFLICT = 'conflict';

    public const REJECTED = 'rejected';

    public const RESOLVED = 'resolved';

    protected $fillable = [
        'uuid', 'user_id', 'type', 'status', 'applied_fields', 'conflicts', 'errors',
        'held_file', 'client_created_at', 'resolution', 'resolved_at',
    ];

    protected $hidden = ['held_file'];

    protected function casts(): array
    {
        return [
            'applied_fields' => 'array',
            'conflicts' => 'array',
            'errors' => 'array',
            'client_created_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The response returned for this UUID, identical for every repeated submission. */
    public function result(bool $duplicate = false): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'type' => $this->type,
            'applied_fields' => $this->applied_fields ?? [],
            'conflicts' => $this->conflicts ?? [],
            'errors' => $this->errors ?? [],
            'resolution' => $this->resolution,
            'duplicate' => $duplicate,
            'confirmed_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
