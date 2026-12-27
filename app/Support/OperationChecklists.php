<?php

namespace App\Support;

/** The standard checklist that comes with each kind of work order. */
class OperationChecklists
{
    private const LISTS = [
        'Move-in' => ['Walk-through with tenant', 'Record meter readings', 'Hand over keys and access cards', 'Photograph condition', 'Tenant signs the condition report'],
        'Move-out' => ['Walk-through with tenant', 'Record meter readings', 'Collect keys and access cards', 'List damages and cleaning needed', 'Settle the security deposit'],
        'Inspection' => ['Electrical and lighting', 'Plumbing and water points', 'Shutter, locks and security', 'Walls, floor and ceiling', 'Fire safety equipment'],
    ];

    /**
     * @return list<string>
     */
    public static function for(string $type): array
    {
        return self::LISTS[$type] ?? [];
    }
}
