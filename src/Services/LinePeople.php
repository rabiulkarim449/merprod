<?php

namespace ME\MerchandisingSfl\Services;

use Illuminate\Support\Collection;
use ME\MerchandisingSfl\Models\Line;

/**
 * Line Chief / Supervisor of lines (Line Setup): the HR employee picked there — name, card ID
 * and profile photo straight from HR — or, for a line not linked yet, the name typed before.
 */
class LinePeople
{
    public const ROLES = ['line_chief', 'supervisor'];

    /**
     * line id => ['line_chief' => person, 'supervisor' => person]; person = [id, code, name, photo] (all may be null).
     *
     * @param iterable<Line> $lines
     */
    public static function for(iterable $lines): array
    {
        $lines = collect($lines);
        $ids = [];
        foreach ($lines as $line) {
            foreach (self::ROLES as $role) {
                if ($line->{$role . '_employee_id'}) {
                    $ids[] = (int) $line->{$role . '_employee_id'};
                }
            }
        }
        $employees = $ids ? app(OperatorProduction::class)->employees($ids)->keyBy('id') : collect();

        $out = [];
        foreach ($lines as $line) {
            foreach (self::ROLES as $role) {
                $out[$line->id][$role] = self::person($employees, $line->{$role . '_employee_id'}, $line->{$role});
            }
        }

        return $out;
    }

    private static function person(Collection $employees, $employeeId, ?string $typed): array
    {
        $e = $employeeId ? $employees->get((int) $employeeId) : null;
        if ($e) {
            return ['id' => $e['id'], 'code' => $e['code'], 'name' => $e['name'], 'photo' => $e['photo'], 'designation' => $e['designation']];
        }

        return ['id' => null, 'code' => null, 'name' => filled($typed) ? trim($typed) : null, 'photo' => null, 'designation' => null];
    }
}
