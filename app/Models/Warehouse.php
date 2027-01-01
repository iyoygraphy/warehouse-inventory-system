<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Warehouse extends Model { protected $fillable=['name','code','address','pic','active']; protected $casts=['active'=>'boolean']; public function stocks(){return $this->hasMany(InventoryStock::class);} public function racks(){return $this->hasMany(Rack::class);} }
