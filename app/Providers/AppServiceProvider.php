<?php
namespace App\Providers;
use App\Models\Setting;
use Illuminate\Support\Facades\{App,Schema,View};
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider { public function register(): void {} public function boot(): void { try{if(Schema::hasTable('settings')){config(['app.locale'=>Setting::getValue('language','id')==='en'?'en':'id','app.timezone'=>Setting::getValue('timezone',config('app.timezone'))]);date_default_timezone_set(config('app.timezone'));App::setLocale(config('app.locale'));}}catch(\Throwable){} View::composer('*',function($view){$settings=[];try{if(Schema::hasTable('settings'))$settings=Setting::pluck('value','key')->all();}catch(\Throwable){}$view->with('appSettings',$settings);});} }
