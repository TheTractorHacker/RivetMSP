<?php

/*
 * Personal to-do list helpers. The owner of a to-do is ALWAYS the signed-in session user; nothing here takes an owner from a request.
 */

if (!function_exists('rivetTodoNavBadge')) {
    /**
     * For the side nav: ['show' => bool, 'overdue' => int]. Shown only while the switch is on and the user has Tickets access; any error (for example the
     * table is not there yet because Update Database has not run) hides the entry's badge rather than breaking the menu.
     *
     * @return array{show:bool,overdue:int}
     */
    function rivetTodoNavBadge(int $userId): array
    {
        static $cache = [];
        if (isset($cache[$userId])) {
            return $cache[$userId];
        }
        $out = ['show' => false, 'overdue' => 0];
        if ($userId > 0 && lookupUserPermission('module_support') >= 1 && \RivetMSP\Core\CoreBridge::enabled('core.todo.enabled')) {
            $out['show'] = true;
            try {
                $svc = \RivetMSP\Core\CoreBridge::todo();
                $out['overdue'] = $svc ? $svc->overdueCount($userId) : 0;
            } catch (\Throwable) {
                $out['overdue'] = 0;
            }
        }

        return $cache[$userId] = $out;
    }
}
