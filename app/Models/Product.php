<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Product extends Model { protected $fillable=['sku','barcode','barcode_type','name','category_id','unit_id','photo','cost_price','selling_price','minimum_stock','active']; protected $casts=['cost_price'=>'decimal:2','selling_price'=>'decimal:2','minimum_stock'=>'decimal:3','active'=>'boolean']; public function category(){return $this->belongsTo(Category::class);} public function unit(){return $this->belongsTo(Unit::class);} public function stocks(){return $this->hasMany(InventoryStock::class);} }
