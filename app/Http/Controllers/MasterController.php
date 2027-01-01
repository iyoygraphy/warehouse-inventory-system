<?php
namespace App\Http\Controllers;

use App\Models\{ActivityLog,Category,Partner,Product,Rack,Unit,Warehouse};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MasterController extends Controller
{
    private array $types=['warehouses'=>Warehouse::class,'racks'=>Rack::class,'categories'=>Category::class,'units'=>Unit::class,'partners'=>Partner::class,'products'=>Product::class];
    private array $titles=['warehouses'=>'Gudang','racks'=>'Lokasi Rak','categories'=>'Kategori','units'=>'Satuan','partners'=>'Supplier & Tujuan','products'=>'Produk / SKU'];

    public function index(Request $r,string $type)
    {
        $model=$this->model($type);$query=$model::query();$allowed=$r->user()->visibleWarehouseIds();
        if($type==='products')$query->with(['category','unit']);
        if($type==='warehouses'&&$allowed!==null)$query->whereIn('id',$allowed);
        if($type==='racks'){$query->with('warehouse');if($allowed!==null)$query->whereIn('warehouse_id',$allowed);}
        if($type==='partners'&&$r->filled('partner_type'))$query->where('type',$r->partner_type);
        return view('master.index',['title'=>$this->titles[$type],'type'=>$type,'items'=>$query->latest()->get(),'canManage'=>$r->user()->hasPermission('products.manage'),'warehouses'=>Warehouse::when($allowed!==null,fn($q)=>$q->whereIn('id',$allowed))->orderBy('name')->get(),'categories'=>Category::orderBy('name')->get(),'units'=>Unit::orderBy('name')->get()]);
    }

    public function store(Request $r,string $type)
    {
        $model=$this->model($type);
        $rules=match($type){
            'warehouses'=>['name'=>'required|max:160','code'=>'required|max:40|unique:warehouses,code','address'=>'nullable','pic'=>'nullable|max:120','active'=>'nullable|boolean'],
            'racks'=>['warehouse_id'=>'required|exists:warehouses,id','code'=>['required','max:60',Rule::unique('racks','code')->where('warehouse_id',$r->input('warehouse_id'))],'description'=>'nullable'],
            'categories'=>['name'=>'required|max:120|unique:categories,name','description'=>'nullable'],
            'units'=>['name'=>'required|max:80','symbol'=>'required|max:30|unique:units,symbol'],
            'partners'=>['type'=>'required|in:supplier,customer','name'=>'required|max:160','code'=>'nullable|max:40|unique:partners,code','phone'=>'nullable|max:50','email'=>'nullable|email','address'=>'nullable'],
            default=>['sku'=>'nullable|max:80|unique:products,sku','barcode'=>$r->input('barcode_type')==='EAN13'?'required|digits_between:12,13|unique:products,barcode':'nullable|max:120|unique:products,barcode','barcode_type'=>'required|in:CODE128,EAN13,QR','name'=>'required|max:180','category_id'=>'nullable|exists:categories,id','unit_id'=>'nullable|exists:units,id','cost_price'=>'nullable|numeric|min:0','selling_price'=>'nullable|numeric|min:0','minimum_stock'=>'nullable|numeric|min:0','active'=>'nullable|boolean'],
        };
        $v=$r->validate($rules);
        if($type==='products'){$v['sku']=$v['sku']?:$this->nextSku();$v['active']=$r->boolean('active',true);if($r->hasFile('photo'))$v['photo']=$r->file('photo')->store('uploads/products','public');}
        $item=$model::create($v);
        ActivityLog::create(['user_id'=>$r->user()->id,'action'=>$type.'.created','subject_type'=>$model,'subject_id'=>$item->id,'after_data'=>$item->toArray(),'ip_address'=>$r->ip()]);
        return back()->with('status','Data berhasil ditambahkan.');
    }

    public function update(Request $r,string $type,int $id)
    {
        $model=$this->model($type);$item=$model::findOrFail($id);$before=$item->toArray();
        $rules=match($type){
            'warehouses'=>['name'=>'required|max:160','code'=>'required|max:40|unique:warehouses,code,'.$id,'address'=>'nullable','pic'=>'nullable|max:120','active'=>'nullable|boolean'],
            'racks'=>['warehouse_id'=>'required|exists:warehouses,id','code'=>['required','max:60',Rule::unique('racks','code')->where('warehouse_id',$r->input('warehouse_id'))->ignore($id)],'description'=>'nullable'],
            'categories'=>['name'=>'required|max:120|unique:categories,name,'.$id,'description'=>'nullable'],
            'units'=>['name'=>'required|max:80','symbol'=>'required|max:30|unique:units,symbol,'.$id],
            'partners'=>['type'=>'required|in:supplier,customer','name'=>'required|max:160','code'=>'nullable|max:40|unique:partners,code,'.$id,'phone'=>'nullable|max:50','email'=>'nullable|email','address'=>'nullable'],
            default=>['sku'=>'required|max:80|unique:products,sku,'.$id,'barcode'=>$r->input('barcode_type')==='EAN13'?'required|digits_between:12,13|unique:products,barcode,'.$id:'nullable|max:120|unique:products,barcode,'.$id,'barcode_type'=>'required|in:CODE128,EAN13,QR','name'=>'required|max:180','category_id'=>'nullable|exists:categories,id','unit_id'=>'nullable|exists:units,id','cost_price'=>'nullable|numeric|min:0','selling_price'=>'nullable|numeric|min:0','minimum_stock'=>'nullable|numeric|min:0'],
        };
        $v=$r->validate($rules);
        if($type==='products'&&$r->hasFile('photo'))$v['photo']=$r->file('photo')->store('uploads/products','public');
        if(in_array($type,['warehouses','products'],true))$v['active']=$r->boolean('active');
        $item->update($v);
        ActivityLog::create(['user_id'=>$r->user()->id,'action'=>$type.'.updated','subject_type'=>get_class($item),'subject_id'=>$item->id,'before_data'=>$before,'after_data'=>$item->fresh()->toArray(),'ip_address'=>$r->ip()]);
        return back()->with('status','Data diperbarui.');
    }

    public function destroy(Request $r,string $type,int $id)
    {
        $model=$this->model($type);$item=$model::findOrFail($id);$before=$item->toArray();$item->delete();
        ActivityLog::create(['user_id'=>$r->user()->id,'action'=>$type.'.deleted','subject_type'=>get_class($item),'subject_id'=>$id,'before_data'=>$before,'ip_address'=>$r->ip()]);
        return back()->with('status','Data dihapus.');
    }

    public function import(Request $r)
    {
        $r->validate(['file'=>'required|file|mimes:csv,txt|max:10000']);$handle=fopen($r->file('file')->getRealPath(),'r');$head=fgetcsv($handle);
        if(!$head||!in_array('name',array_map(fn($x)=>strtolower(trim($x)),$head),true)){fclose($handle);return back()->withErrors(['file'=>'CSV harus memiliki header name.']);}
        $head=array_map(fn($x)=>strtolower(trim($x)),$head);$count=0;
        while(($row=fgetcsv($handle))!==false){if(count($row)!==count($head))continue;$d=array_combine($head,$row);if(empty(trim($d['name']??'')))continue;
            $type=strtoupper(trim($d['barcode_type']??'CODE128'));if(!in_array($type,['CODE128','EAN13','QR'],true))$type='CODE128';$barcode=trim($d['barcode']??'')?:null;
            if($type==='EAN13'&&$barcode&&!preg_match('/^\d{12,13}$/',$barcode))$type='CODE128';
            $sku=trim($d['sku']??'')?:$this->nextSku();$categoryId=null;$unitId=null;
            if(!empty($d['category']))$categoryId=Category::firstOrCreate(['name'=>trim($d['category'])])->id;
            if(!empty($d['unit'])){$symbol=trim($d['unit']);$unitId=Unit::firstOrCreate(['symbol'=>$symbol],['name'=>$symbol])->id;}
            Product::updateOrCreate(['sku'=>$sku],['name'=>trim($d['name']),'barcode'=>$barcode,'barcode_type'=>$type,'category_id'=>$categoryId,'unit_id'=>$unitId,'cost_price'=>(float)($d['cost_price']??0),'selling_price'=>(float)($d['selling_price']??0),'minimum_stock'=>(float)($d['minimum_stock']??0),'active'=>true]);$count++;
        }
        fclose($handle);return back()->with('status',"{$count} produk berhasil diimpor.");
    }

    public function template(){return response("sku,barcode,barcode_type,name,category,unit,cost_price,selling_price,minimum_stock\nSKU-0001,8990000000001,EAN13,Contoh Produk,Umum,pcs,10000,15000,5\n",200,['Content-Type'=>'text/csv','Content-Disposition'=>'attachment; filename=template-produk.csv']);}
    private function model(string $type){abort_unless(isset($this->types[$type]),404);return $this->types[$type];}
    private function nextSku(){return (\App\Models\Setting::getValue('prefix_sku','SKU-')).str_pad((string)(Product::count()+1),6,'0',STR_PAD_LEFT);}
}
