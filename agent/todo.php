<?php

/*
 * Personal to-do list (RivetCore\Todo, rc.83). Private to the signed-in technician: the owner is ALWAYS the session user, never a request value, and
 * Core answers someone else's item like a missing one. No admin view, no report, no search hit, no audit row with item text.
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
$open = $done = [];
$load_error = '';
try {
    $open = $todo->open($owner);
    $done = $todo->done($owner);
} catch (\Throwable $e) {
    error_log('to-do page: ' . $e->getMessage());
    $load_error = 'The to-do list could not be loaded. If an administrator has just turned it on, run Update Database first.';
}
$today = $todo ? $todo->today() : date('Y-m-d');
$edit_id = intval($_GET['edit'] ?? 0);
$csrf = $_SESSION['csrf_token'];

/** One row's due chip. */
function todoDueChip(\RivetCore\Todo\TodoItem $i): string
{
    if ($i->dueDate === null) {
        return '';
    }
    $cls = match ($i->dueState) { 'overdue' => 'bg-danger', 'today' => 'bg-warning text-dark', default => 'bg-secondary' };
    $label = $i->dueState === 'today' ? 'Today' : date('M j', strtotime($i->dueDate));

    return '<span class="badge ' . $cls . ' ms-2" title="Due ' . nullable_htmlentities($i->dueDate) . '">' . nullable_htmlentities($label) . ($i->dueState === 'overdue' ? ' · overdue' : '') . '</span>';
}
?>

<div class="card card-dark">
    <div class="card-header py-2">
        <h3 class="card-title mt-2"><i class="fas fa-fw fa-check-double mr-2"></i>My to-do</h3>
        <div class="card-tools"><span class="text-muted small"><i class="fas fa-lock me-1"></i>Private: only you can see these</span></div>
    </div>
    <div class="card-body">
        <?php if ($load_error !== '') { ?>
            <div class="alert alert-warning"><?= nullable_htmlentities($load_error) ?></div>
        <?php } else { ?>

        <form action="post.php" method="post" class="row g-2 align-items-end mb-4" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="col-md-6"><label class="form-label small mb-1" for="todo-title">New item</label>
                <input type="text" class="form-control" id="todo-title" name="title" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_TITLE ?>" placeholder="What needs doing?" required></div>
            <div class="col-md-3"><label class="form-label small mb-1" for="todo-due">Due</label>
                <select class="form-select" id="todo-due" name="due_choice"><option value="">No date</option><option value="today">Today</option><option value="tomorrow">Tomorrow</option><option value="date">Pick a date…</option></select></div>
            <div class="col-md-2"><label class="form-label small mb-1" for="todo-date">Date</label>
                <input type="date" class="form-control" id="todo-date" name="due_date" min="<?= nullable_htmlentities($today) ?>"></div>
            <div class="col-md-1"><button type="submit" name="todo_add" class="btn btn-primary w-100" title="Add"><i class="fas fa-plus"></i></button></div>
            <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="starred" value="1" id="todo-star"><label class="form-check-label small" for="todo-star">Star it (shown first)</label></div></div>
        </form>

        <?php if (!$open) { ?>
            <p class="text-muted mb-0">Nothing open. Add the first item above.</p>
        <?php } ?>
        <ul class="list-group list-group-flush mb-3">
        <?php foreach ($open as $i) { ?>
            <li class="list-group-item bg-transparent px-0">
                <div class="d-flex align-items-center gap-2">
                    <form action="post.php" method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $i->id ?>">
                        <button type="submit" name="todo_complete" class="btn btn-sm btn-outline-success" title="Mark done" aria-label="Mark done"><i class="far fa-square"></i></button></form>
                    <form action="post.php" method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $i->id ?>"><input type="hidden" name="starred" value="<?= $i->starred ? 0 : 1 ?>">
                        <button type="submit" name="todo_star" class="btn btn-sm btn-link p-0 <?= $i->starred ? 'text-warning' : 'text-muted' ?>" title="<?= $i->starred ? 'Remove star' : 'Star' ?>" aria-label="<?= $i->starred ? 'Remove star' : 'Star' ?>"><i class="<?= $i->starred ? 'fas' : 'far' ?> fa-star"></i></button></form>
                    <div class="flex-grow-1"><span><?= nullable_htmlentities($i->title) ?></span><?= todoDueChip($i) ?>
                        <?php if ($i->notes !== null && $i->notes !== '') { ?><div class="small text-muted" style="white-space:pre-wrap"><?= nullable_htmlentities($i->notes) ?></div><?php } ?></div>
                    <a class="btn btn-sm btn-outline-secondary" href="todo.php?edit=<?= (int) $i->id ?>#edit" title="Edit"><i class="fas fa-pen"></i></a>
                    <form action="post.php" method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $i->id ?>">
                        <button type="submit" name="todo_delete" class="btn btn-sm btn-outline-danger confirm-link" title="Delete" aria-label="Delete"><i class="fas fa-trash"></i></button></form>
                </div>
                <?php if ($edit_id === (int) $i->id) { ?>
                <form action="post.php" method="post" class="row g-2 mt-2" id="edit">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $i->id ?>">
                    <div class="col-md-5"><input type="text" class="form-control" name="title" value="<?= nullable_htmlentities($i->title) ?>" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_TITLE ?>" required></div>
                    <div class="col-md-3"><input type="date" class="form-control" name="due_date" value="<?= nullable_htmlentities((string) $i->dueDate) ?>"></div>
                    <div class="col-12"><textarea class="form-control" name="notes" rows="2" maxlength="<?= \RivetCore\Todo\TodoRules::MAX_NOTES ?>" placeholder="Notes (optional)"><?= nullable_htmlentities((string) $i->notes) ?></textarea></div>
                    <div class="col-12"><button type="submit" name="todo_update" class="btn btn-primary btn-sm">Save</button> <a class="btn btn-link btn-sm" href="todo.php">Cancel</a></div>
                </form>
                <?php } ?>
            </li>
        <?php } ?>
        </ul>

        <?php if ($done) { ?>
        <details>
            <summary class="mb-2">Done (<?= count($done) ?>)</summary>
            <ul class="list-group list-group-flush mb-2">
            <?php foreach ($done as $i) { ?>
                <li class="list-group-item bg-transparent px-0 d-flex align-items-center gap-2 text-muted">
                    <form action="post.php" method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $i->id ?>">
                        <button type="submit" name="todo_reopen" class="btn btn-sm btn-outline-secondary" title="Put back on the list" aria-label="Put back on the list"><i class="fas fa-check-square"></i></button></form>
                    <span class="text-decoration-line-through"><?= nullable_htmlentities($i->title) ?></span>
                </li>
            <?php } ?>
            </ul>
            <form action="post.php" method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <button type="submit" name="todo_clear_done" class="btn btn-sm btn-outline-danger confirm-link"><i class="fas fa-broom me-1"></i>Clear done</button></form>
        </details>
        <?php } ?>
        <?php } ?>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
