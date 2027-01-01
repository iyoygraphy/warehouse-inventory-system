<?php
namespace App\Http\Controllers;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
class LogController extends Controller { public function index(Request $r){abort_unless($r->user()->hasPermission('logs.view'),403);$items=ActivityLog::with('user')->latest()->paginate(50);return view('logs',compact('items'));} }
