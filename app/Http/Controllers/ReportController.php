<?php
namespace App\Http\Controllers;

use App\Models\{Category,Product,Setting,StockMovement,Warehouse};
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function stock(Request $r)
    {
        $v=$r->validate(['warehouse'=>'nullable|exists:warehouses,id','category'=>'nullable|exists:categories,id','status'=>'nullable|in:low,out,ok']);
        $warehouseId=(int)($v['warehouse']??0)?:null;
        abort_unless($r->user()->canAccessWarehouse($warehouseId),403);
        $allowed=$r->user()->visibleWarehouseIds();
        $items=$this->inventoryRows($allowed,$warehouseId)->filter(function($s)use($v){
            if(!empty($v['category'])&&(int)$s->product->category_id!==(int)$v['category'])return false;
            return match($v['status']??''){'out'=>$s->quantity<=0,'low'=>$s->quantity>0&&$s->quantity<=(float)$s->product->minimum_stock,'ok'=>$s->quantity>(float)$s->product->minimum_stock,default=>true};
        })->values();
        if($r->boolean('export'))return $this->csv('laporan-stok.csv',['Gudang','Rak','SKU','Produk','Kategori','Stok','Minimum','HPP','Nilai'],$items->map(fn($s)=>[$s->warehouse->name,$s->rack?->code,$s->product->sku,$s->product->name,$s->product->category?->name,$s->quantity,$s->product->minimum_stock,$s->product->cost_price,$s->quantity*$s->product->cost_price]));
        return view('reports.stock',['items'=>$items,'warehouses'=>Warehouse::when($allowed!==null,fn($q)=>$q->whereIn('id',$allowed))->get(),'categories'=>Category::all(),'filters'=>$v]);
    }

    public function movements(Request $r)
    {
        $v=$r->validate(['from'=>'nullable|date','to'=>'nullable|date','warehouse'=>'nullable|exists:warehouses,id']);$allowed=$r->user()->visibleWarehouseIds();
        $q=StockMovement::with(['product','warehouse','transaction'])->when($v['from']??null,fn($x,$date)=>$x->whereDate('created_at','>=',$date))->when($v['to']??null,fn($x,$date)=>$x->whereDate('created_at','<=',$date))->when($v['warehouse']??null,fn($x,$id)=>$x->where('warehouse_id',$id))->when($allowed!==null,fn($x)=>$x->whereIn('warehouse_id',$allowed));
        $items=$q->latest()->get();
        if($r->boolean('export'))return $this->csv('rekap-mutasi.csv',['Tanggal','Gudang','SKU','Produk','Transaksi','Masuk','Keluar','Saldo'],$items->map(fn($m)=>[$m->created_at,$m->warehouse->name,$m->product->sku,$m->product->name,$m->transaction->number,$m->quantity_in,$m->quantity_out,$m->balance_after]));
        return view('reports.movements',['items'=>$items,'warehouses'=>Warehouse::when($allowed!==null,fn($x)=>$x->whereIn('id',$allowed))->get(),'filters'=>$v]);
    }

    public function reorder(Request $r)
    {
        $items=$this->inventoryRows($r->user()->visibleWarehouseIds())->filter(fn($s)=>(float)$s->product->minimum_stock>0&&$s->quantity<=(float)$s->product->minimum_stock)->values();
        if($r->boolean('export'))return $this->csv('stok-menipis.csv',['Gudang','Rak','SKU','Produk','Stok','Minimum','HPP'],$items->map(fn($s)=>[$s->warehouse->name,$s->rack?->code,$s->product->sku,$s->product->name,$s->quantity,$s->product->minimum_stock,$s->product->cost_price]));
        return view('reports.reorder',compact('items'));
    }

    public function card(Request $r)
    {
        $v=$r->validate(['product_id'=>'nullable|exists:products,id','warehouse_id'=>'nullable|exists:warehouses,id','from'=>'nullable|date','to'=>'nullable|date']);$allowed=$r->user()->visibleWarehouseIds();
        $warehouses=Warehouse::when($allowed!==null,fn($q)=>$q->whereIn('id',$allowed))->orderBy('name')->get();$products=Product::orderBy('name')->get();$items=collect();$opening=0;$product=null;$warehouse=null;
        if(!empty($v['product_id'])&&!empty($v['warehouse_id'])){
            abort_unless($r->user()->canAccessWarehouse((int)$v['warehouse_id']),403);$product=Product::findOrFail($v['product_id']);$warehouse=Warehouse::findOrFail($v['warehouse_id']);
            $all=StockMovement::where('product_id',$product->id)->where('warehouse_id',$warehouse->id)->orderBy('created_at')->orderBy('id');
            if(!empty($v['from'])){$prior=(clone $all)->where('created_at','<',$v['from'].' 00:00:00')->reorder()->orderByDesc('id')->value('balance_after');$opening=(float)($prior??0);$all->whereDate('created_at','>=',$v['from']);}
            else $opening=(float)((clone $all)->value('balance_before')??0);
            if(!empty($v['to']))$all->whereDate('created_at','<=',$v['to']);$items=$all->with(['transaction','user'])->get();
        }
        return view('reports.card',compact('items','opening','product','warehouse','warehouses','products','v'));
    }

    private function inventoryRows(?array $allowed,?int $warehouseId=null)
    {
        $warehouses=Warehouse::when($warehouseId,fn($q)=>$q->whereKey($warehouseId))->when($allowed!==null,fn($q)=>$q->whereIn('id',$allowed))->get();
        $products=Product::with(['category','unit','stocks.rack','stocks'=>fn($q)=>$q->when($warehouseId,fn($x)=>$x->where('warehouse_id',$warehouseId))->when($allowed!==null,fn($x)=>$x->whereIn('warehouse_id',$allowed))])->get();
        $rows=collect();
        foreach($products as $product)foreach($warehouses as $warehouse){$stock=$product->stocks->firstWhere('warehouse_id',$warehouse->id);$rows->push((object)['product_id'=>$product->id,'warehouse_id'=>$warehouse->id,'product'=>$product,'warehouse'=>$warehouse,'rack'=>$stock?->rack,'quantity'=>(float)($stock?->quantity??0)]);}
        return $rows;
    }

    private function csv(string $name,array $headers,$rows)
    {
        return response()->streamDownload(function()use($headers,$rows){$out=fopen('php://output','w');fputcsv($out,[Setting::getValue('business_name','WarehouseOS')]);fputcsv($out,[Setting::getValue('address',''),Setting::getValue('business_email',''),Setting::getValue('tax_id','')]);fputcsv($out,[]);fputcsv($out,$headers);foreach($rows as $row)fputcsv($out,$row->toArray());fclose($out);},$name,['Content-Type'=>'text/csv']);
    }
}
