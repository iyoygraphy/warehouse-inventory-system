<?php

namespace Tests\Unit;

use App\Models\Role;
use App\Models\User;
use PHPUnit\Framework\TestCase;

class WarehouseScopeTest extends TestCase
{
    public function test_super_admin_has_unrestricted_warehouse_access_and_all_permissions(): void
    {
        $role = new Role(['slug' => 'super-admin', 'permissions' => ['*']]);
        $user = new User(['name' => 'Admin']);
        $user->setRelation('role', $role);

        $this->assertTrue($user->isSuperAdmin());
        $this->assertNull($user->visibleWarehouseIds());
        $this->assertTrue($user->canAccessWarehouse(99));
        $this->assertTrue($user->hasPermission('settings.manage'));
    }

    public function test_staff_without_scope_cannot_access_any_warehouse(): void
    {
        $role = new Role(['slug' => 'warehouse-staff', 'permissions' => ['products.view']]);
        $user = new User(['name' => 'Staff', 'warehouse_scope' => []]);
        $user->setRelation('role', $role);

        $this->assertFalse($user->isSuperAdmin());
        $this->assertSame([], $user->visibleWarehouseIds());
        $this->assertFalse($user->canAccessWarehouse(1));
        $this->assertTrue($user->hasPermission('products.view'));
        $this->assertFalse($user->hasPermission('settings.manage'));
    }

    public function test_staff_with_scope_can_access_only_assigned_warehouses(): void
    {
        $role = new Role(['slug' => 'warehouse-staff', 'permissions' => ['scanner.use']]);
        $user = new User(['name' => 'Scoped Staff', 'warehouse_scope' => [1, 3]]);
        $user->setRelation('role', $role);

        $this->assertSame([1, 3], $user->visibleWarehouseIds());
        $this->assertTrue($user->canAccessWarehouse(1));
        $this->assertFalse($user->canAccessWarehouse(2));
        $this->assertTrue($user->canAccessWarehouse(3));
    }
}
