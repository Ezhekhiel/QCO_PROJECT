<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class WhatsappGroup extends Model
{
    protected $fillable = ['code_group', 'name', 'is_default', 'factory_code'];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(WhatsappRoute::class, 'whatsapp_route_group')
            ->withTimestamps();
    }
}
