<?php
namespace App\Http\Controllers;

use App\Models\{ActivityLog,Setting};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    public function edit(){return view('settings',['settings'=>Setting::pluck('value','key')]);}

    public function update(Request $r)
    {
        $v=$r->validate([
            'business_name'=>'required|max:160','address'=>'nullable|max:500','phone'=>'nullable|max:60','business_email'=>'nullable|email','tax_id'=>'nullable|max:80',
            'language'=>'required|in:id,en','currency'=>'required|in:IDR,USD,CUSTOM','currency_symbol'=>'required|max:8','timezone'=>'required|timezone','date_format'=>'required|in:d/m/Y,Y-m-d,m/d/Y','theme_color'=>'required|regex:/^#[0-9A-Fa-f]{6}$/','theme_mode'=>'required|in:light,dark',
            'prefix_sku'=>'required|max:16','prefix_in'=>'required|max:16','prefix_out'=>'required|max:16','prefix_transfer'=>'required|max:16','prefix_opname'=>'required|max:16',
            'mail_host'=>'nullable|max:180','mail_port'=>'nullable|integer','mail_scheme'=>'nullable|in:smtp,smtps','mail_username'=>'nullable|max:180','mail_password'=>'nullable|max:240','mail_from_address'=>'nullable|email','mail_from_name'=>'nullable|max:120',
        ]);
        $before=Setting::pluck('value','key')->all();
        foreach($v as $key=>$value) if($key!=='mail_password'||!empty($value)) Setting::put($key,$value);
        foreach(['logo_light'=>'mimes:png,jpg,jpeg,svg|max:2048','logo_dark'=>'mimes:png,jpg,jpeg,svg|max:2048','logo_mini'=>'mimes:png,jpg,jpeg,svg|max:2048','favicon'=>'file|mimes:png,ico|max:512'] as $key=>$rule){
            if($r->hasFile($key)){$r->validate([$key=>$rule]);Setting::put($key,$r->file($key)->store('uploads/branding','public'));}
        }
        $mailPassword=$v['mail_password']??config('mail.mailers.smtp.password','');
        $mailScheme=$v['mail_scheme']??'smtp';
        $fields=['MAIL_MAILER'=>'smtp','MAIL_HOST'=>$v['mail_host']??'','MAIL_PORT'=>$v['mail_port']??'587','MAIL_SCHEME'=>$mailScheme,'MAIL_USERNAME'=>$v['mail_username']??'','MAIL_PASSWORD'=>$mailPassword,'MAIL_FROM_ADDRESS'=>$v['mail_from_address']??'','MAIL_FROM_NAME'=>$v['mail_from_name']??$v['business_name']];
        $envPath=base_path('.env');$env=file_get_contents($envPath);
        foreach($fields as $key=>$value){$line=$key.'="'.str_replace('"','\\"',(string)$value).'"';$pattern='/^'.preg_quote($key,'/').'=.*/m';$env=preg_match($pattern,$env)?preg_replace($pattern,$line,$env):$env.PHP_EOL.$line;}
        file_put_contents($envPath,$env);
        config(['mail.default'=>'smtp','mail.mailers.smtp.scheme'=>$mailScheme,'mail.mailers.smtp.host'=>$v['mail_host']??null,'mail.mailers.smtp.port'=>$v['mail_port']??587,'mail.mailers.smtp.username'=>$v['mail_username']??null,'mail.mailers.smtp.password'=>$mailPassword,'mail.from.address'=>$v['mail_from_address']??null,'mail.from.name'=>$v['mail_from_name']??$v['business_name']]);
        $after=Setting::pluck('value','key')->all();
        ActivityLog::create(['user_id'=>$r->user()->id,'action'=>'settings.updated','subject_type'=>'Setting','before_data'=>$before,'after_data'=>array_diff_assoc($after,$before),'ip_address'=>$r->ip()]);
        return back()->with('status','Pengaturan aplikasi tersimpan.');
    }

    public function backup()
    {
        abort_unless(auth()->user()->isSuperAdmin(),403);
        $tables=DB::select('SHOW TABLES');$key='Tables_in_'.DB::getDatabaseName();$pdo=DB::connection()->getPdo();
        $sql='-- WarehouseOS database backup '.now()."\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach($tables as $row){
            $table=$row->$key;$create=DB::select("SHOW CREATE TABLE `{$table}`")[0];$ddl=$create->{'Create Table'};
            $sql.="DROP TABLE IF EXISTS `{$table}`;\n{$ddl};\n";
            foreach(DB::table($table)->get() as $record){$columns=array_keys((array)$record);$values=array_map(fn($value)=>$value===null?'NULL':$pdo->quote((string)$value),array_values((array)$record));$sql.='INSERT INTO `'.$table.'` (`'.implode('`,`',$columns).'`) VALUES ('.implode(',',$values).");\n";}
        }
        $sql.="SET FOREIGN_KEY_CHECKS=1;\n";
        return response($sql,200,['Content-Type'=>'application/sql','Content-Disposition'=>'attachment; filename=warehouse-backup-'.now()->format('Ymd-His').'.sql']);
    }
}
