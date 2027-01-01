<?php
use App\Http\Controllers\{AuthController,DashboardController,LogController,MasterController,ReportController,ScannerController,SettingsController,SetupController,TransactionController,UserController,RoleController};
use Illuminate\Support\Facades\Route;

Route::get('/install',[SetupController::class,'show'])->name('install');
Route::post('/install',[SetupController::class,'store'])->name('install.store');
Route::middleware('installed')->group(function(){
 Route::get('/login',[AuthController::class,'login'])->name('login')->middleware('guest');
 Route::post('/login',[AuthController::class,'authenticate'])->middleware('guest');
 Route::get('/forgot-password',[AuthController::class,'forgot'])->name('password.request')->middleware('guest');
 Route::post('/forgot-password',[AuthController::class,'sendReset'])->name('password.email')->middleware('guest');
 Route::get('/reset-password/{token}',[AuthController::class,'resetForm'])->name('password.reset')->middleware('guest');
 Route::post('/reset-password',[AuthController::class,'reset'])->name('password.update')->middleware('guest');
 Route::middleware('auth')->group(function(){
  Route::post('/logout',[AuthController::class,'logout'])->name('logout');
  Route::get('/',DashboardController::class)->name('dashboard');
  Route::get('/profile',[AuthController::class,'profile'])->name('profile');Route::put('/profile',[AuthController::class,'updateProfile']);Route::put('/profile/password',[AuthController::class,'password']);
  Route::get('/settings',[SettingsController::class,'edit'])->middleware('permission:settings.manage')->name('settings');Route::put('/settings',[SettingsController::class,'update'])->middleware('permission:settings.manage');Route::get('/backup',[SettingsController::class,'backup'])->middleware('permission:settings.manage')->name('backup');
  Route::get('/users',[UserController::class,'index'])->middleware('permission:settings.manage')->name('users');Route::post('/users',[UserController::class,'store'])->middleware('permission:settings.manage');Route::put('/users/{user}',[UserController::class,'update'])->middleware('permission:settings.manage');
  Route::post('/roles',[RoleController::class,'store'])->middleware('permission:settings.manage')->name('roles.store');Route::put('/roles/{role}',[RoleController::class,'update'])->middleware('permission:settings.manage')->name('roles.update');
  Route::get('/master/{type}',[MasterController::class,'index'])->middleware('permission:products.view')->name('master.index');Route::post('/master/{type}',[MasterController::class,'store'])->middleware('permission:products.manage')->name('master.store');Route::put('/master/{type}/{id}',[MasterController::class,'update'])->middleware('permission:products.manage')->name('master.update');Route::delete('/master/{type}/{id}',[MasterController::class,'destroy'])->middleware('permission:products.manage')->name('master.destroy');
  Route::get('/products/template',[MasterController::class,'template'])->middleware('permission:products.view')->name('products.template');Route::post('/products/import',[MasterController::class,'import'])->middleware('permission:products.manage')->name('products.import');
  Route::get('/scanner',[ScannerController::class,'index'])->middleware('permission:scanner.use')->name('scanner');Route::get('/scanner/lookup',[ScannerController::class,'lookup'])->middleware('permission:scanner.use')->name('scanner.lookup');
  Route::get('/transactions',[TransactionController::class,'index'])->middleware('permission:transactions.create')->name('transactions.index');Route::get('/transactions/new/{type}',[TransactionController::class,'create'])->middleware('permission:transactions.create')->name('transactions.create');Route::post('/transactions/{type}',[TransactionController::class,'store'])->middleware('permission:transactions.create')->name('transactions.store');Route::get('/transactions/{transaction}',[TransactionController::class,'show'])->middleware('permission:transactions.create')->name('transactions.show');Route::post('/transactions/{transaction}/dispatch',[TransactionController::class,'dispatch'])->middleware('permission:transactions.create')->name('transactions.dispatch');Route::post('/transactions/{transaction}/receive',[TransactionController::class,'receive'])->middleware('permission:transactions.create')->name('transactions.receive');Route::post('/transactions/{transaction}/approve',[TransactionController::class,'approve'])->middleware('permission:transactions.approve')->name('transactions.approve');Route::get('/transactions/{transaction}/print',[TransactionController::class,'print'])->middleware('permission:transactions.create')->name('transactions.print');
  Route::get('/reports/stock',[ReportController::class,'stock'])->middleware('permission:reports.view')->name('reports.stock');Route::get('/reports/movements',[ReportController::class,'movements'])->middleware('permission:reports.view')->name('reports.movements');Route::get('/reports/reorder',[ReportController::class,'reorder'])->middleware('permission:reports.view')->name('reports.reorder');Route::get('/reports/card',[ReportController::class,'card'])->middleware('permission:reports.view')->name('reports.card');Route::get('/activity',[LogController::class,'index'])->middleware('permission:logs.view')->name('activity');
 });
});
