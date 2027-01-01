<?php
namespace App\Http\Controllers;
use App\Models\{ActivityLog,Role};
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class RoleController extends Controller
{
 public const PERMISSIONS=['dashboard.view'=>'Lihat dashboard','products.view'=>'Lihat master data','products.manage'=>'Kelola master data','transactions.create'=>'Buat transaksi','transactions.approve'=>'Setujui opname / adjustment','scanner.use'=>'Gunakan barcode scanner','reports.view'=>'Lihat laporan','logs.view'=>'Lihat audit trail','settings.manage'=>'Kelola pengaturan & user'];
 public function store(Request $r){$v=$r->validate(['name'=>'required|string|max:100|unique:roles,name','permissions'=>'nullable|array','permissions.*'=>'required|in:'.implode(',',array_keys(self::PERMISSIONS))]);$slug=Str::slug($v['name']);abort_if($slug==='super-admin'||Role::where('slug',$slug)->exists(),422,'Nama role sudah digunakan.');$role=Role::create(['name'=>$v['name'],'slug'=>$slug,'permissions'=>$v['permissions']??[]]);ActivityLog::create(['user_id'=>$r->user()->id,'action'=>'role.created','subject_type'=>'Role','subject_id'=>$role->id,'after_data'=>$role->toArray(),'ip_address'=>$r->ip()]);return back()->with('status','Role baru berhasil dibuat.');}
 public function update(Request $r,Role $role){abort_if($role->slug==='super-admin',403);$v=$r->validate(['name'=>'required|string|max:100|unique:roles,name,'.$role->id,'permissions'=>'nullable|array','permissions.*'=>'required|in:'.implode(',',array_keys(self::PERMISSIONS))]);$before=$role->toArray();$role->update(['name'=>$v['name'],'slug'=>Str::slug($v['name']),'permissions'=>$v['permissions']??[]]);ActivityLog::create(['user_id'=>$r->user()->id,'action'=>'role.updated','subject_type'=>'Role','subject_id'=>$role->id,'before_data'=>$before,'after_data'=>$role->fresh()->toArray(),'ip_address'=>$r->ip()]);return back()->with('status','Hak akses role berhasil diperbarui.');}
}
