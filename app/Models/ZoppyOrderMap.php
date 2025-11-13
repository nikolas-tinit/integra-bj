<?php

// app/Models/ZoppyOrderMap.php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class ZoppyOrderMap extends Model
{
    protected $table = 'zoppy_orders_map';
    protected $fillable = ['external_id','zoppy_id','last_payload','last_payload_hash','status','error_message'];
    protected $casts = ['last_payload' => 'array'];
}
