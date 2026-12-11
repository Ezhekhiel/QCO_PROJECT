<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappLog extends Model
{
    protected $fillable = [
        'event_key',
        'target_group',
        'group_name',
        'message',
        'message_id',
        'status',
        'error_message',
        'mode',
        'factory_code',
    ];
}
