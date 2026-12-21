<?php

/*
 * Personal to-do list (RivetCore\Todo, rc.84): List and Board views, priority, list names, one level of subtasks. Private to the signed-in technician: the owner is
 * ALWAYS the session user, never a request value, and Core answers someone else's item like a missing one. No admin view, no report, no search hit, no audit row with item text.
 * Shown to technicians and administrators with Tickets access (module_support), not to other roles.
 */

// declared before the layout include so a role without the module gets a real HTTP 403, not a 200 page after the header
$page_required_module = 'module_support';

require_once "includes/inc_all.php";
require_once "../includes/core_module_gates.php";
require_once "../includes/todo_functions.php";

enforceUserPermission('module_support');
if (!rivetModulePageOn('core.todo.enabled', 'To-do')) {
    require_once "../includes/footer.php";
    exit;
}

$todo = \RivetMSP\Core\CoreBridge::todo();
$owner = (int) $session_user_id;
$view = ($_GET['view'] ?? 'list') === 'board' ? 'board' : 'list';
$f_list = isset($_GET['list']) ? mb_substr(trim((string) $_GET['list']), 0, \RivetCore\Todo\TodoRules::MAX_LIST) : null;   // '' = items with no list; absent = all
$f_prio = in_array($_GET['priority'] ?? '', \RivetCore\Todo\TodoRules::PRIORITIES, true) ? (string) $_GET['priority'] : '';
$filter = [];
if ($f_list !== null && $f_list !== '__all') { $filter['list'] = $f_list; }
if ($f_prio !== '') { $filter['priority'] = $f_prio; }
$qs = static function (array $over = []) use ($view, $f_list, $f_prio): string {
    $q = array_filter(['view' => $view === 'board' ? 'board' : null, 'list' => $f_list, 'priority' => $f_prio !== '' ? $f_prio : null, 'edit' => null] + [], static fn ($v) => $v !== null);
    foreach ($over as $k => $v) { if ($v === null) { unset($q[$k]); } else { $q[$k] = $v; } }

    return 'todo.php' . ($q ? '?' . http_build_query($q) : '');
};
$open = $done = $cols = $kids = $lists = [];
$counts = ['todo' => 0, 'doing' => 0, 'done' => 0, 'overdue' => 0];
$load_error = '';
try {
    $counts = $todo->counts($owner);
    $lists = $todo->lists($owner);
    if ($view === 'board') {
        $cols = $todo->board($owner, $filter);
        $kids = $cols['children'];
    } else {
        $open = $todo->open($owner, $filter);
        $done = $todo->done($owner, $filter);
        $kids = $todo->children($owner, array_map(static fn ($i) => $i->id, [...$open, ...$done]));
    }
} catch (\Throwable $e) {
    error_log('to-do page: ' . $e->getMessage());
    $load_error = 'The to-do list could not be loaded. If an administrator has just turned it on, run Update Database first.';
}
$today = $todo ? $todo->today() : date('Y-m-d');
$edit_id = intval($_GET['edit'] ?? 0);
$csrf = $_SESSION['csrf_token'];
$prio_label = ['none' => 'No priority', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];
$prio_class = ['low' => 'bg-info text-dark', 'medium' => 'bg-warning text-dark', 'high' => 'bg-danger'];

/** A small POST button. */
function todoBtn(string $csrf, string $name, int $id, string $icon, string $title, string $cls = 'btn-outline-secondary', array $extra = []): string
{
    $h = '<form action="post.php" method="post" class="d-inline"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '">';
    foreach ($extra as $k => $v) { $h .= '<input type="hidden" name="' . nullable_htmlentities((string) $k) . '" value="' . nullable_htmlentities((string) $v) . '">'; }

    return $h . '<button type="submit" name="' . $name . '" class="btn btn-sm ' . $cls . '" title="' . nullable_htmlentities($title) . '" aria-label="' . nullable_htmlentities($title) . '"><i class="' . $icon . '"></i></button></form>';
}

/** Chips: priority, list, due, subtask count. */
function todoChips(\RivetCore\Todo\TodoItem $i, array $prio_label, array $prio_class): string
{
    $h = '';
    if ($i->priority !== 'none') { $h .= '<span class="badge ' . ($prio_class[$i->priority] ?? 'bg-secondary') . ' ms-1">' . nullable_htmlentities($prio_label[$i->priority] ?? $i->priority) . '</span>'; }
    if ($i->list !== null && $i->list !== '') { $h .= '<span class="badge bg-secondary ms-1"><i class="fas fa-list me-1"></i>' . nullable_htmlentities($i->list) . '</span>'; }
    if ($i->dueDate !== null) {
        $cls = match ($i->dueState) { 'overdue' => 'bg-danger', 'today' => 'bg-warning text-dark', default => 'bg-secondary' };
        $label = $i->dueState === 'today' ? 'Today' : date('M j', strtotime($i->dueDate));
        $h .= '<span class="badge ' . $cls . ' ms-1" title="Due ' . nullable_htmlentities($i->dueDate) . '">' . nullable_htmlentities($label) . ($i->dueState === 'overdue' ? ' · overdue' : '') . '</span>';
    }
    if ($i->subtaskCount > 0) { $h .= '<span class="badge bg-dark ms-1" title="Subtasks done">' . (int) $i->subtasksDone . '/' . (int) $i->subtaskCount . '</span>'; }

    return $h;
}

/** The subtask rows and the "add subtask" box of one task. */
function todoSubtasks(array $kids, \RivetCore\Todo\TodoItem $i, string $csrf): string
{
    $h = '<ul class="list-unstyled ms-4 mb-1">';
    foreach ($kids[$i->id] ?? [] as $s) {
        $h .= '<li class="d-flex align-items-center gap-2">' . ($s->isDone()
            ? todoBtn($csrf, 'todo_reopen', $s->id, 'fas fa-check-square', 'Put back', 'btn-link p-0 text-muted') . '<span class="text-decoration-line-through text-muted">' . nullable_htmlentities($s->title) . '</span>'
            : todoBtn($csrf, 'todo_complete', $s->id, 'far fa-square', 'Mark done', 'btn-link p-0 text-success') . '<span>' . nullable_htmlentities($s->title) . '</span>')
            . todoBtn($csrf, 'todo_delete', $s->id, 'fas fa-times', 'Delete subtask', 'btn-link p-0 text-danger') . '</li>';
    }
    if (!$i->isDone()) {
        $h .= '<li><form action="post.php" method="post" class="d-flex gap-1 mt-1"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="parent" value="' . $i->id . '">'
            . '<input type="text" name="title" class="form-control form-control-sm" maxlength="' . \RivetCore\Todo\TodoRules::MAX_TITLE . '" placeholder="Add a subtask" aria-label="Add a subtask">'
            . '<button type="submit" name="todo_add" class="btn btn-sm btn-outline-primary" title="Add subtask"><i class="fas fa-plus"></i></button></form></li>';
    }

    return $h . '</ul>';
}
?>

<div class="card card-dark">
    <div class="card-header py-2">
        <h3 class="card-title mt-2"><i class="fas fa-fw fa-check-double mr-2"></i>My to-do</h3>
        <div class="card-tools d-flex align-items-center gap-2">
            <span class="text-muted small"><i class="fas fa-lock me-1"></i>Private: only you can see these</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="View">
                <a class="btn <?= $view === 'list' ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= nullable_htmlentities($qs(['view' => null])) ?>"><i class="fas fa-list me-1"></i>List</a>
                <a class="btn <?= $view === 'board' ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= nullable_htmlentities($qs(['view' => 'board'])) ?>"><i class="fas fa-columns me-1"></i>Board</a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <?php if ($load_error !== '') { ?>
            <div class="alert alert-warning"><?= nullable_htmlentities($load_error) ?></div>
        <?php } else { ?>

        <div class="small text-muted mb-3">To do <?= (int) $counts['todo'] ?> · Doing <?= (int) $counts['doing'] ?> · Done <?= (int) $counts['done'] ?><?php if ($counts['overdue'] > 0) { ?> · <span class="text-danger"><?= (int) $counts['overdue'] ?> overdue</span><?php } ?></div>

        <form action="post.php" method="post" class="row g-2 align-items-end mb-3" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="col-md-4"><label class="form-label small mb-1" for="todo-title">New item</label>
                <input type="text" class="form-control" id="todo-title" name="title" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_TITLE ?>" placeholder="What needs doing?" required></div>
            <div class="col-md-2"><label class="form-label small mb-1" for="todo-due">Due</label>
                <select class="form-select" id="todo-due" name="due_choice"><option value="">No date</option><option value="today">Today</option><option value="tomorrow">Tomorrow</option><option value="date">Pick a date…</option></select></div>
            <div class="col-md-2"><label class="form-label small mb-1" for="todo-date">Date</label>
                <input type="date" class="form-control" id="todo-date" name="due_date" min="<?= nullable_htmlentities($today) ?>"></div>
            <div class="col-md-1"><label class="form-label small mb-1" for="todo-prio">Priority</label>
                <select class="form-select" id="todo-prio" name="priority"><?php foreach ($prio_label as $k => $l) { ?><option value="<?= $k ?>"><?= nullable_htmlentities($l) ?></option><?php } ?></select></div>
            <div class="col-md-2"><label class="form-label small mb-1" for="todo-listname">List</label>
                <input type="text" class="form-control" id="todo-listname" name="list" list="todo-lists" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_LIST ?>" placeholder="e.g. Work">
                <datalist id="todo-lists"><?php foreach ($lists as $l) { ?><option value="<?= nullable_htmlentities($l['name']) ?>"><?php } ?></datalist></div>
            <div class="col-md-1"><button type="submit" name="todo_add" class="btn btn-primary w-100" title="Add"><i class="fas fa-plus"></i></button></div>
            <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="starred" value="1" id="todo-star"><label class="form-check-label small" for="todo-star">Star it (shown first)</label></div></div>
        </form>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-3 small">
            <span class="text-muted">List:</span>
            <a class="badge <?= $f_list === null ? 'bg-primary' : 'bg-secondary' ?> text-decoration-none" href="<?= nullable_htmlentities($qs(['list' => null])) ?>">All</a>
            <?php foreach ($lists as $l) { ?>
                <a class="badge <?= $f_list === $l['name'] ? 'bg-primary' : 'bg-secondary' ?> text-decoration-none" href="<?= nullable_htmlentities($qs(['list' => $l['name']])) ?>"><?= nullable_htmlentities($l['name']) ?> (<?= (int) $l['open'] ?>)</a>
            <?php } ?>
            <span class="text-muted ms-3">Priority:</span>
            <?php foreach (['' => 'Any', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $k => $l) { ?>
                <a class="badge <?= $f_prio === $k ? 'bg-primary' : 'bg-secondary' ?> text-decoration-none" href="<?= nullable_htmlentities($qs(['priority' => $k === '' ? null : $k])) ?>"><?= $l ?></a>
            <?php } ?>
        </div>

        <?php if ($view === 'board') { ?>
        <div class="row g-3">
            <?php foreach (['todo' => 'To do', 'doing' => 'Doing', 'done' => 'Done'] as $col => $colName) { ?>
            <div class="col-md-4"><div class="border rounded p-2 h-100">
                <div class="fw-bold mb-2"><?= $colName ?> <span class="badge bg-dark"><?= count($cols[$col]) ?></span></div>
                <?php foreach ($cols[$col] as $idx => $i) { ?>
                <div class="border rounded p-2 mb-2">
                    <div class="d-flex align-items-start gap-1">
                        <div class="flex-grow-1"><?php if ($i->starred) { ?><i class="fas fa-star text-warning me-1"></i><?php } ?><span class="<?= $col === 'done' ? 'text-decoration-line-through text-muted' : '' ?>"><?= nullable_htmlentities($i->title) ?></span><?= todoChips($i, $prio_label, $prio_class) ?>
                            <?php if ($i->notes !== null && $i->notes !== '') { ?><div class="small text-muted" style="white-space:pre-wrap"><?= nullable_htmlentities($i->notes) ?></div><?php } ?></div>
                    </div>
                    <div class="d-flex flex-wrap gap-1 mt-1">
                        <?php if ($col !== 'todo') { echo todoBtn($csrf, 'todo_status', $i->id, 'fas fa-arrow-left', $col === 'doing' ? 'Back to To do' : 'Back to Doing', 'btn-outline-secondary', ['status' => $col === 'doing' ? 'todo' : 'doing']); } ?>
                        <?php if ($col !== 'done') { echo todoBtn($csrf, 'todo_status', $i->id, 'fas fa-arrow-right', $col === 'todo' ? 'Start (Doing)' : 'Done', 'btn-outline-success', ['status' => $col === 'todo' ? 'doing' : 'done']); } ?>
                        <?php if ($idx > 0) { echo todoBtn($csrf, 'todo_move', $i->id, 'fas fa-arrow-up', 'Move up', 'btn-outline-secondary', ['status' => $col, 'position' => $idx - 1]); } ?>
                        <?php if ($idx < count($cols[$col]) - 1) { echo todoBtn($csrf, 'todo_move', $i->id, 'fas fa-arrow-down', 'Move down', 'btn-outline-secondary', ['status' => $col, 'position' => $idx + 1]); } ?>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= nullable_htmlentities($qs(['edit' => $i->id])) ?>#edit" title="Edit"><i class="fas fa-pen"></i></a>
                        <?= todoBtn($csrf, 'todo_delete', $i->id, 'fas fa-trash', 'Delete', 'btn-outline-danger') ?>
                    </div>
                    <?= todoSubtasks($kids, $i, $csrf) ?>
                </div>
                <?php } ?>
                <?php if (!$cols[$col]) { ?><p class="text-muted small mb-0">Nothing here.</p><?php } ?>
            </div></div>
            <?php } ?>
        </div>
        <?php
        $edit_item = null;
        foreach (['todo', 'doing', 'done'] as $c) { foreach ($cols[$c] as $i) { if ($i->id === $edit_id) { $edit_item = $i; } } }
        ?>
        <?php } else { ?>
            <?php if (!$open) { ?><p class="text-muted">Nothing open. Add the first item above.</p><?php } ?>
            <ul class="list-group list-group-flush mb-3">
            <?php $edit_item = null; foreach ($open as $i) { if ($i->id === $edit_id) { $edit_item = $i; } ?>
                <li class="list-group-item bg-transparent px-0">
                    <div class="d-flex align-items-center gap-2">
                        <?= todoBtn($csrf, 'todo_complete', $i->id, 'far fa-square', 'Mark done', 'btn-outline-success') ?>
                        <?= todoBtn($csrf, 'todo_star', $i->id, ($i->starred ? 'fas' : 'far') . ' fa-star', $i->starred ? 'Remove star' : 'Star', 'btn-link p-0 ' . ($i->starred ? 'text-warning' : 'text-muted'), ['starred' => $i->starred ? 0 : 1]) ?>
                        <div class="flex-grow-1"><span><?= nullable_htmlentities($i->title) ?></span><?= todoChips($i, $prio_label, $prio_class) ?>
                            <?php if ($i->status === 'doing') { ?><span class="badge bg-primary ms-1">Doing</span><?php } ?>
                            <?php if ($i->notes !== null && $i->notes !== '') { ?><div class="small text-muted" style="white-space:pre-wrap"><?= nullable_htmlentities($i->notes) ?></div><?php } ?></div>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= nullable_htmlentities($qs(['edit' => $i->id])) ?>#edit" title="Edit"><i class="fas fa-pen"></i></a>
                        <?= todoBtn($csrf, 'todo_delete', $i->id, 'fas fa-trash', 'Delete', 'btn-outline-danger') ?>
                    </div>
                    <?= todoSubtasks($kids, $i, $csrf) ?>
                </li>
            <?php } ?>
            </ul>
            <?php if ($done) { ?>
            <details>
                <summary class="mb-2">Done (<?= count($done) ?>)</summary>
                <ul class="list-group list-group-flush mb-2">
                <?php foreach ($done as $i) { ?>
                    <li class="list-group-item bg-transparent px-0 d-flex align-items-center gap-2 text-muted">
                        <?= todoBtn($csrf, 'todo_reopen', $i->id, 'fas fa-check-square', 'Put back on the list') ?>
                        <span class="text-decoration-line-through"><?= nullable_htmlentities($i->title) ?></span>
                    </li>
                <?php } ?>
                </ul>
                <form action="post.php" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <button type="submit" name="todo_clear_done" class="btn btn-sm btn-outline-danger"><i class="fas fa-broom me-1"></i>Clear done</button></form>
            </details>
            <?php } ?>
        <?php } ?>

        <?php if (!empty($edit_item)) { $i = $edit_item; ?>
        <form action="post.php" method="post" class="row g-2 mt-3 border-top pt-3" id="edit">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $i->id ?>">
            <div class="col-md-5"><input type="text" class="form-control" name="title" value="<?= nullable_htmlentities($i->title) ?>" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_TITLE ?>" required aria-label="Title"></div>
            <div class="col-md-2"><input type="date" class="form-control" name="due_date" value="<?= nullable_htmlentities((string) $i->dueDate) ?>" aria-label="Due date"></div>
            <div class="col-md-2"><select class="form-select" name="priority" aria-label="Priority"><?php foreach ($prio_label as $k => $l) { ?><option value="<?= $k ?>"<?= $i->priority === $k ? ' selected' : '' ?>><?= nullable_htmlentities($l) ?></option><?php } ?></select></div>
            <div class="col-md-3"><input type="text" class="form-control" name="list" list="todo-lists" value="<?= nullable_htmlentities((string) $i->list) ?>" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_LIST ?>" placeholder="List" aria-label="List"></div>
            <div class="col-12"><textarea class="form-control" name="notes" rows="2" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_NOTES ?>" placeholder="Notes (optional)"><?= nullable_htmlentities((string) $i->notes) ?></textarea></div>
            <div class="col-12"><button type="submit" name="todo_update" class="btn btn-primary btn-sm">Save</button> <a class="btn btn-link btn-sm" href="<?= nullable_htmlentities($qs([])) ?>">Cancel</a></div>
        </form>
        <?php } ?>
        <?php } ?>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
