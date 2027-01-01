<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StockMovement extends Model { protected $fillable=['product_id','warehouse_id','stock_transaction_id','user_id','quantity_in','quantity_out','balance_before','balance_after','description']; public function product(){return $this->belongsTo(Product::class);} public function warehouse(){return $this->belongsTo(Warehouse::class);} public function transaction(){return $this->belongsTo(StockTransaction::class,'stock_transaction_id');} public function user(){return $this->belongsTo(User::class);} }
