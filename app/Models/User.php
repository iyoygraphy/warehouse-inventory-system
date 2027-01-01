<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;
    protected $fillable=['name','email','password','role_id','warehouse_scope','phone','is_active'];
    protected $hidden=['password','remember_token'];
    protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','warehouse_scope'=>'array','is_active'=>'boolean']; }
    public function role(){return $this->belongsTo(Role::class);}
    public function isSuperAdmin(): bool { return $this->role?->slug==='super-admin'; }
    public function visibleWarehouseIds(): ?array { if($this->isSuperAdmin()) return null; if(!empty($this->warehouse_scope)) return $this->warehouse_scope; return $this->role?->slug==='warehouse-staff' ? [] : null; }
    public function canAccessWarehouse(?int $warehouseId): bool { if($warehouseId===null) return true; $ids=$this->visibleWarehouseIds(); return $ids===null || in_array($warehouseId,$ids); }
    public function hasPermission(string $permission): bool { return $this->isSuperAdmin() || in_array($permission,$this->role?->permissions ?? [],true); }
}
