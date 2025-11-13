<?php

// app/Models/ZoppyProductMap.php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class ZoppyProductMap extends Model
{
    protected $table = 'zoppy_products_map';
    protected $fillable = ['external_id','zoppy_id','last_payload','last_payload_hash','status','error_message'];
    protected $casts = ['last_payload' => 'array'];
}
