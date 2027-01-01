<?php
namespace App\Services;

use App\Models\{InventoryStock,Product,Setting,StockMovement,StockTransaction,TransactionItem,User};
use Illuminate\Support\Facades\{DB,Mail,Log};
use Illuminate\Validation\ValidationException;

class StockService
{
    public function create(array $data, array $items, int $userId): StockTransaction
    {
        return DB::transaction(function () use ($data,$items,$userId) {
            $type=$data['type'];
            $status=in_array($type,['opname','adjustment'],true)?'pending_approval':($type==='transfer'?($data['status']??'in_transit'):'completed');
            $prefix=Setting::getValue('prefix_'.($type==='in'?'in':($type==='out'?'out':($type==='transfer'?'transfer':'opname'))),['in'=>'IN-','out'=>'OUT-','transfer'=>'TRF-','opname'=>'OPN-'][$type] ?? 'ADJ-');
            $number=$prefix.date('ymd').'-'.str_pad((string)(StockTransaction::whereDate('created_at',today())->count()+1),4,'0',STR_PAD_LEFT);
            $tx=StockTransaction::create([...$data,'number'=>$number,'status'=>$status,'created_by'=>$userId]);
            foreach ($items as $line) {
                $product=Product::findOrFail($line['product_id']);
                $stock=InventoryStock::where(['product_id'=>$product->id,'warehouse_id'=>$data['warehouse_id']])->lockForUpdate()->first();
                $system=(float)($stock?->quantity??0);
                $physical=(float)($line['physical_quantity'] ?? 0);
                $qty=(float)($line['quantity'] ?? 0);
                if ($type==='opname' || $type==='adjustment') { $qty=$physical-$system; }
                if ($type==='out' || ($type==='transfer'&&$status==='in_transit')) {
                    if ($system + 0.000001 < $qty) throw ValidationException::withMessages(['items'=>'Stok '.$product->name.' tidak mencukupi di gudang asal.']);
                }
                if($stock?->rack_id&& !empty($line['rack_id']) && (int)$stock->rack_id!==(int)$line['rack_id']) throw ValidationException::withMessages(['items'=>'SKU ini sudah memiliki lokasi rak berbeda di gudang tersebut.']);
                $item=TransactionItem::create(['stock_transaction_id'=>$tx->id,'product_id'=>$product->id,'rack_id'=>$line['rack_id']??null,'quantity'=>$qty,'system_quantity'=>$system,'physical_quantity'=>in_array($type,['opname','adjustment'],true)?$physical:null,'unit_cost'=>$line['unit_cost'] ?? $product->cost_price,'reason'=>$line['reason'] ?? null]);
                if ($status==='completed') {
                    $this->move($tx,$item,(int)$data['warehouse_id'],$type==='in'?$qty:0,$type==='out'?$qty:0,$userId,$type==='in'?'Penerimaan barang':'Pengeluaran barang');
                } elseif ($type==='transfer' && $status==='in_transit') {
                    $this->move($tx,$item,(int)$data['warehouse_id'],0,$qty,$userId,'Transfer keluar');
                }
            }
            return $tx->load('items.product','warehouse','destination','partner');
        });
    }

    public function dispatchTransfer(StockTransaction $tx,int $userId): void
    {
        DB::transaction(function()use($tx,$userId){$tx=StockTransaction::whereKey($tx->id)->lockForUpdate()->firstOrFail();if($tx->type!=='transfer'||$tx->status!=='draft')throw ValidationException::withMessages(['status'=>'Transfer ini tidak berstatus draft.']);foreach($tx->items as $item){$stock=InventoryStock::where('product_id',$item->product_id)->where('warehouse_id',$tx->warehouse_id)->lockForUpdate()->first();if(!$stock||(float)$stock->quantity<(float)$item->quantity)throw ValidationException::withMessages(['items'=>'Stok sumber belum cukup untuk mengirim semua barang.']);$this->move($tx,$item,(int)$tx->warehouse_id,0,(float)$item->quantity,$userId,'Transfer keluar');}$tx->update(['status'=>'in_transit']);});
    }

    public function receiveTransfer(StockTransaction $tx, int $userId): void
    {
        DB::transaction(function () use ($tx,$userId) {
            $tx=StockTransaction::whereKey($tx->id)->lockForUpdate()->firstOrFail();
            if ($tx->type!=='transfer' || $tx->status!=='in_transit') throw ValidationException::withMessages(['status'=>'Transfer tidak sedang dalam perjalanan.']);
            foreach ($tx->items as $item) $this->move($tx,$item,(int)$tx->destination_warehouse_id,(float)$item->quantity,0,$userId,'Transfer diterima');
            $tx->update(['status'=>'received']);
        });
    }

    public function approve(StockTransaction $tx, int $userId, bool $approve=true): void
    {
        DB::transaction(function () use ($tx,$userId,$approve) {
            $tx=StockTransaction::whereKey($tx->id)->lockForUpdate()->firstOrFail();
            if (!in_array($tx->type,['opname','adjustment'],true) || $tx->status!=='pending_approval') throw ValidationException::withMessages(['status'=>'Transaksi ini tidak menunggu persetujuan.']);
            if ($approve) foreach ($tx->items as $item) {
                $delta=(float)$item->physical_quantity-(float)$item->system_quantity;
                $this->move($tx,$item,(int)$tx->warehouse_id,max($delta,0),max(-$delta,0),$userId,$item->reason ?: 'Penyesuaian stok');
            }
            $tx->update(['status'=>$approve?'completed':'rejected','approved_by'=>$userId,'approved_at'=>now()]);
        });
    }

    private function move(StockTransaction $tx, TransactionItem $item, int $warehouseId, float $in, float $out, int $userId, string $description): void
    {
        $rackId=($tx->type==='transfer' && (int)$warehouseId===(int)$tx->destination_warehouse_id)?null:$item->rack_id;
        $stock=InventoryStock::firstOrCreate(['product_id'=>$item->product_id,'warehouse_id'=>$warehouseId],['quantity'=>0,'rack_id'=>$rackId]);
        $stock=InventoryStock::whereKey($stock->id)->lockForUpdate()->first();
        if($stock->rack_id && $rackId && (int)$stock->rack_id!==(int)$rackId) throw ValidationException::withMessages(['items'=>'SKU ini sudah memiliki lokasi rak berbeda di gudang tersebut.']);
        if(!$stock->rack_id && $rackId) $stock->update(['rack_id'=>$rackId]);
        $before=(float)$stock->quantity;
        if ($before + $in + 0.000001 < $out) throw ValidationException::withMessages(['items'=>'Stok berubah dan tidak lagi mencukupi.']);
        $after=$before+$in-$out;
        $stock->update(['quantity'=>$after]);
        StockMovement::create(['product_id'=>$item->product_id,'warehouse_id'=>$warehouseId,'stock_transaction_id'=>$tx->id,'user_id'=>$userId,'quantity_in'=>$in,'quantity_out'=>$out,'balance_before'=>$before,'balance_after'=>$after,'description'=>$description]);
        $product=Product::find($item->product_id);
        if($product && $before>(float)$product->minimum_stock && $after<=(float)$product->minimum_stock){
            $warehouse=\App\Models\Warehouse::find($warehouseId);$name=$product->name;$sku=$product->sku;$qty=$after;$min=(float)$product->minimum_stock;$wh=$warehouse?->name;
            DB::afterCommit(function()use($name,$sku,$qty,$min,$wh){try{$emails=User::where('is_active',true)->whereHas('role',fn($q)=>$q->whereIn('slug',['super-admin','warehouse-manager']))->pluck('email')->filter()->unique()->all();$business=Setting::getValue('business_email');if($business) $emails[]=$business;foreach(array_unique($emails) as $email)Mail::raw("Stok menipis: {$name} ({$sku})\nGudang: {$wh}\nSaldo: {$qty}\nBatas minimum: {$min}",fn($m)=>$m->to($email)->subject('Peringatan stok menipis - '.$sku));}catch(\Throwable $e){Log::warning('Low-stock email could not be sent: '.$e->getMessage());}});
        }
    }
}
