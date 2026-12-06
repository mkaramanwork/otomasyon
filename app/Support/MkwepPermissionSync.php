<?php
namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Illuminate\Support\Facades\DB;

/**
 * Config remains authoritative. Adds only missing Spatie permission definitions;
 * it never changes users, roles, grants or existing permission rows.
 */
final class MkwepPermissionSync
{
    public static function synchronize(?string $module = null): int
    {
        $modules = config('mkwep_access.modules', []);
        $actions = array_keys(config('mkwep_access.actions', []));
        if ($module !== null) {
            if (!array_key_exists($module, $modules)) return 0;
            $modules = [$module => $modules[$module]];
        }
        $expected = [];
        foreach (array_keys($modules) as $key) {
            foreach ($actions as $action) $expected[] = "mkwep.{$key}.{$action}";
        }
        if (!$expected) return 0;

        $existing = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $expected)
            ->pluck('name')->all();
        $missing = array_values(array_diff($expected, $existing));
        // Unique (name, guard_name) DB index + firstOrCreate avoids duplicate names.
        foreach ($missing as $name) {
            Permission::findOrCreate($name, 'web');
        }
        if ($missing) app(PermissionRegistrar::class)->forgetCachedPermissions();
        return count($missing);
    }
}
