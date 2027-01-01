<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StockTransaction extends Model { protected $fillable=['number','type','status','warehouse_id','destination_warehouse_id','partner_id','reference','notes','created_by','approved_by','approved_at']; protected $casts=['approved_at'=>'datetime']; public function items(){return $this->hasMany(TransactionItem::class);} public function warehouse(){return $this->belongsTo(Warehouse::class);} public function destination(){return $this->belongsTo(Warehouse::class,'destination_warehouse_id');} public function partner(){return $this->belongsTo(Partner::class);} public function creator(){return $this->belongsTo(User::class,'created_by');} }
