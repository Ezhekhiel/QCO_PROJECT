<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappSetting extends Model
{
    protected $fillable = ['mode', 'test_group_id'];

    public function testGroup(): BelongsTo
    {
        return $this->belongsTo(WhatsappGroup::class, 'test_group_id');
    }

    public static function current(): self
    {
        return self::firstOrCreate([], ['mode' => 'running', 'test_group_id' => null]);
    }
}
