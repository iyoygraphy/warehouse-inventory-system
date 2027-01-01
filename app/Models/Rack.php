<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Rack extends Model { protected $fillable=['warehouse_id','code','description']; public function warehouse(){return $this->belongsTo(Warehouse::class);} }
