<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class WhatsappRoute extends Model
{
    protected $fillable = ['event_key', 'label', 'description', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(WhatsappGroup::class, 'whatsapp_route_group')
            ->withTimestamps();
    }
}
