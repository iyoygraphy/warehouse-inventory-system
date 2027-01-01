<?php
namespace App\Http\Controllers;
use App\Models\{Product,Warehouse};
use Illuminate\Http\Request;
class ScannerController extends Controller
{
 public function index(Request $r){$allowed=$r->user()->visibleWarehouseIds();$warehouses=\App\Models\Warehouse::where('active',true)->when($allowed!==null,fn($q)=>$q->whereIn('id',$allowed))->get();return view('scanner',compact('warehouses'));}
 public function lookup(Request $r){$v=$r->validate(['code'=>'required|string|max:180']);$p=Product::with(['category','unit','stocks.rack'])->where('barcode',$v['code'])->orWhere('sku',$v['code'])->first();if(!$p)return response()->json(['found'=>false,'message'=>'Produk tidak ditemukan.'],404);$allowed=$r->user()->visibleWarehouseIds();$warehouses=Warehouse::when($allowed!==null,fn($q)=>$q->whereIn('id',$allowed))->orderBy('name')->get();$stocks=$warehouses->map(function($w)use($p){$s=$p->stocks->firstWhere('warehouse_id',$w->id);return ['warehouse'=>$w->name,'code'=>$w->code,'rack'=>$s?->rack?->code,'quantity'=>(float)($s?->quantity??0)];});return response()->json(['found'=>true,'product'=>['id'=>$p->id,'sku'=>$p->sku,'barcode'=>$p->barcode,'name'=>$p->name,'category'=>$p->category?->name,'unit'=>$p->unit?->symbol,'minimum_stock'=>(float)$p->minimum_stock,'stocks'=>$stocks]]);}
}
