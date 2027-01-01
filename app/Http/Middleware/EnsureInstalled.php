<?php
namespace App\Http\Middleware;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
class EnsureInstalled { public function handle(Request $request,Closure $next){try{$installed=Schema::hasTable('settings')&&Setting::getValue('installed')==='1';}catch(\Throwable){$installed=false;}if(!$installed)return redirect('/install');return $next($request);} }
