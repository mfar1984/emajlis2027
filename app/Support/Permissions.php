<?php

namespace App\Support;

/**
 * Kebenaran ditulis sebagai "modul.tindakan", contohnya "orders.edit", atau "special.refund".
 */
class Permissions
{
    /**
     * @return array<string, array{icon: string, actions: array<int, string>}>
     */
    public static function modules(): array
    {
        return array_merge(...array_values(config('admin.groups')));
    }

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        $all = [];

        foreach (self::modules() as $module => $options) {
            foreach ($options['actions'] as $action) {
                $all[] = "$module.$action";
            }
        }

        foreach (config('admin.special') as $special) {
            $all[] = "special.$special";
        }

        return $all;
    }

    /**
     * Buang kebenaran yang tidak wujud. Tambah, ubah dan padam sentiasa membawa kebenaran lihat.
     *
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    public static function clean(array $permissions): array
    {
        foreach ($permissions as $permission) {
            [$module] = explode('.', $permission);

            if ($module !== 'special') {
                $permissions[] = "$module.view";
            }
        }

        return array_values(array_intersect(self::all(), $permissions));
    }

    /**
     * Perbezaan dua senarai mengikut modul, untuk log aktiviti.
     *
     * @param  array<int, string>  $old
     * @param  array<int, string>  $new
     * @return array<int, array{field: string, old: array<int, string>, new: array<int, string>}>
     */
    public static function diff(array $old, array $new): array
    {
        $changes = [];

        foreach ([...array_keys(self::modules()), 'special'] as $module) {
            $of = fn (array $list) => array_values(array_map(
                fn (string $permission) => substr($permission, strlen($module) + 1),
                array_filter($list, fn (string $permission) => str_starts_with($permission, "$module.")),
            ));

            if ($of($old) !== $of($new)) {
                $changes[] = ['field' => "permissions.$module", 'old' => $of($old), 'new' => $of($new)];
            }
        }

        return $changes;
    }
}
