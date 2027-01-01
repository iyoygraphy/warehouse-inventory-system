<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Password,Hash};
use App\Models\{ActivityLog,Setting};
class AuthController extends Controller
{
    public function login(){return view('auth.login');}
    public function authenticate(Request $r){$v=$r->validate(['email'=>'required|email','password'=>'required']); if(Auth::attempt(['email'=>$v['email'],'password'=>$v['password'],'is_active'=>true],$r->boolean('remember'))){$r->session()->regenerate();ActivityLog::create(['user_id'=>$r->user()->id,'action'=>'auth.login','subject_type'=>'User','subject_id'=>$r->user()->id,'ip_address'=>$r->ip()]); return redirect()->intended('/')->with('status','Selamat datang kembali.');} return back()->withErrors(['email'=>'Email atau kata sandi tidak cocok.']);}
    public function logout(Request $r){ActivityLog::create(['user_id'=>$r->user()->id,'action'=>'auth.logout','subject_type'=>'User','subject_id'=>$r->user()->id,'ip_address'=>$r->ip()]);Auth::logout();$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/login');}
    public function forgot(){return view('auth.forgot');}
    public function sendReset(Request $r){$r->validate(['email'=>'required|email']);$status=Password::sendResetLink($r->only('email'));return $status===Password::RESET_LINK_SENT?back()->with('status','Tautan reset dikirim jika email terdaftar.'):back()->withErrors(['email'=>'Email tidak ditemukan.']);}
    public function resetForm(string $token,Request $r){return view('auth.reset',['token'=>$token,'email'=>$r->email]);}
    public function reset(Request $r){$r->validate(['token'=>'required','email'=>'required|email','password'=>'required|min:10|confirmed']);$status=Password::reset($r->only('email','password','password_confirmation','token'),function($user,$password)use($r){$user->forceFill(['password'=>Hash::make($password)])->save();ActivityLog::create(['user_id'=>$user->id,'action'=>'auth.password_reset','subject_type'=>'User','subject_id'=>$user->id,'ip_address'=>$r->ip()]);});return $status===Password::PASSWORD_RESET?redirect('/login')->with('status','Kata sandi berhasil diperbarui.'):back()->withErrors(['email'=>'Token reset tidak valid atau kedaluwarsa.']);}
    public function profile(){return view('profile');}
    public function updateProfile(Request $r){$u=$r->user();$before=$u->only('name','email','phone');$v=$r->validate(['name'=>'required|max:120','email'=>'required|email|unique:users,email,'.$u->id,'phone'=>'nullable|max:50']);$u->update($v);ActivityLog::create(['user_id'=>$u->id,'action'=>'profile.updated','subject_type'=>'User','subject_id'=>$u->id,'before_data'=>$before,'after_data'=>$u->only('name','email','phone'),'ip_address'=>$r->ip()]);return back()->with('status','Profil diperbarui.');}
    public function password(Request $r){$v=$r->validate(['current_password'=>'required','password'=>'required|min:10|confirmed']);if(!Hash::check($v['current_password'],$r->user()->password))return back()->withErrors(['current_password'=>'Kata sandi saat ini salah.']);$r->user()->update(['password'=>Hash::make($v['password'])]);return back()->with('status','Kata sandi diganti.');}
}
