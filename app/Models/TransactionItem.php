<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TransactionItem extends Model { protected $fillable=['stock_transaction_id','product_id','rack_id','quantity','system_quantity','physical_quantity','unit_cost','reason']; public function product(){return $this->belongsTo(Product::class);} public function rack(){return $this->belongsTo(Rack::class);} }
