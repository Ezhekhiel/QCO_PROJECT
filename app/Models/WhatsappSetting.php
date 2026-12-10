<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappSetting extends Model
{
    protected $fillable = ['mode', 'test_group_id', 'factory_code'];

    public function testGroup(): BelongsTo
    {
        return $this->belongsTo(WhatsappGroup::class, 'test_group_id');
    }

    public static function current(?string $factoryCode = null): self
    {
        $factory = \App\Support\FactoryContext::normalize($factoryCode)
            ?? \App\Support\FactoryContext::current();

        return self::firstOrCreate(
            ['factory_code' => $factory],
            ['mode' => 'running', 'test_group_id' => null]
        );
    }
}
