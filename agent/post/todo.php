<?php

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

/*
 * Personal to-do list POST handler. Owner = the session user, always. CSRF on every action; Core treats another person's item as missing (404 -> a message here).
 */

require_once __DIR__ . '/../../includes/core_module_gates.php';

/** Run one to-do action and turn Core's exceptions into a flash message. */
function rivetTodoRun(callable $fn, string $okMessage = ''): void
{
    $svc = rivetModuleServiceOrBail(\RivetMSP\Core\CoreBridge::todo(), 'To-do', 'todo.php');
    try {
        $fn($svc);
        if ($okMessage !== '') {
            flash_alert($okMessage);
        }
    } catch (\RivetCore\Todo\TodoNotFound) {
        flash_alert('That item no longer exists.', 'error');
    } catch (\RivetCore\Todo\TodoLimitReached) {
        flash_alert('You have too many open items; finish or delete some first.', 'error');
    } catch (\InvalidArgumentException $e) {
        flash_alert($e->getMessage(), 'error');
    } catch (\Throwable $e) {
        error_log('to-do action failed: ' . $e->getMessage());
        flash_alert('That did not work. If this keeps happening ask an administrator to run Update Database.', 'error');
    }
    redirect();   // back to the page the form was on (view and filters kept)
}

foreach (['todo_add', 'todo_update', 'todo_complete', 'todo_reopen', 'todo_star', 'todo_delete', 'todo_clear_done', 'todo_status', 'todo_move'] as $__todo_action) {
    if (!isset($_POST[$__todo_action])) {
        continue;
    }
    validateCSRFToken($_POST['csrf_token'] ?? '');
    enforceUserPermission('module_support', 1);
    $owner = (int) $session_user_id;
    $id = intval($_POST['id'] ?? 0);
    $due = static function (): ?string {
        $c = (string) ($_POST['due_choice'] ?? '');
        if ($c === 'today' || $c === 'tomorrow') {
            return $c;
        }
        $d = trim((string) ($_POST['due_date'] ?? ''));

        return $d !== '' ? $d : null;
    };

    switch ($__todo_action) {
        case 'todo_add':
            $parent = intval($_POST['parent'] ?? 0) ?: null;   // a subtask when set; Core refuses a parent that is not the owner's top-level task
            rivetTodoRun(fn ($s) => $s->add($owner, trim((string) ($_POST['title'] ?? '')), $due(), isset($_POST['starred']) && $_POST['starred'] === '1',
                null, (string) ($_POST['priority'] ?? '') ?: null, trim((string) ($_POST['list'] ?? '')) ?: null, 'todo', $parent), 'Added.');
            break;
        case 'todo_update':
            rivetTodoRun(fn ($s) => $s->update($owner, $id, ['title' => trim((string) ($_POST['title'] ?? '')), 'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null, 'due' => trim((string) ($_POST['due_date'] ?? '')) ?: null,
                'priority' => (string) ($_POST['priority'] ?? 'none'), 'list' => trim((string) ($_POST['list'] ?? '')) ?: null]), 'Saved.');
            break;
        case 'todo_complete':
            rivetTodoRun(fn ($s) => $s->complete($owner, $id));
            break;
        case 'todo_reopen':
            rivetTodoRun(fn ($s) => $s->reopen($owner, $id));
            break;
        case 'todo_star':
            rivetTodoRun(fn ($s) => $s->setStarred($owner, $id, ($_POST['starred'] ?? '') === '1'));
            break;
        case 'todo_status':
            rivetTodoRun(fn ($s) => $s->setStatus($owner, $id, (string) ($_POST['status'] ?? '')));
            break;
        case 'todo_move':
            rivetTodoRun(fn ($s) => $s->move($owner, $id, (string) ($_POST['status'] ?? ''), max(0, intval($_POST['position'] ?? 0))));
            break;
        case 'todo_delete':
            rivetTodoRun(fn ($s) => $s->delete($owner, $id), 'Deleted.');
            break;
        case 'todo_clear_done':
            rivetTodoRun(fn ($s) => $s->clearDone($owner), 'Cleared.');
            break;
    }
}
