<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientRequestAttachment extends Model
{
    protected $fillable = [
        'client_request_id',
        'original_name',
        'path',
        'mime_type',
        'size',
    ];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function clientRequest(): BelongsTo
    {
        return $this->belongsTo(ClientRequest::class);
    }
}
