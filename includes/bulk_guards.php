<?php
// Shared guards for the bulk actions: refuse a blank or invalid target before anything is written, check every selected record first, and run
// the whole action in one transaction with side effects (logs, custom actions, push) after the commit.

require_once __DIR__ . '/same_client.php';
require_once __DIR__ . '/billing_guards.php';

/** Flash the reason and go back. Nothing has been committed at this point: a transaction still open is rolled back when the request ends. */
function bulkRefuse(string $message): void
{
    flash_alert($message, 'error');
    redirect();
    exit;
}

/** Selected ids from $_POST[$key]: unique integers. */
function bulkIds(string $key): array
{
    $v = $_POST[$key] ?? [];

    return is_array($v) ? array_values(array_unique(array_map('intval', $v))) : [];
}

/** First row of a query, or null. */
function bulkRow(string $sql): ?array
{
    global $mysqli;
    $r = mysqli_query($mysqli, $sql);

    return $r ? (mysqli_fetch_assoc($r) ?: null) : null;
}

/**
 * Every selected record, by id, checked before the action writes anything: one that is missing refuses the whole action, and with
 * $clientCol each record's client must be accessible to the user. $allowNoClient: client 0 records (tickets, expenses) need no client check.
 */
function bulkRecords(string $key, string $table, string $idCol, string $clientCol = '', bool $allowNoClient = false): array
{
    $rows = [];
    foreach (bulkIds($key) as $id) {
        $row = bulkRow("SELECT * FROM $table WHERE $idCol = $id");
        if (!$row) {
            bulkRefuse('Choose the records again: one of them no longer exists. Nothing was changed.');
        }
        if ($clientCol !== '' && (!$allowNoClient || (int) $row[$clientCol] > 0)) {
            enforceClientAccess((int) $row[$clientCol]);
        }
        $rows[$id] = $row;
    }
    if (!$rows) {
        bulkRefuse('Choose at least one record. Nothing was changed.');
    }
    $_POST[$key] = array_keys($rows);   // a repeated id is handled once

    return $rows;
}

/**
 * Refuses the whole action when any of $records fails $fits, naming the ones to untick. The records come from bulkRecords(), so the user may see
 * every one of them. Names are escaped: the message is shown as HTML.
 */
function bulkRequireAll(array $records, callable $fits, callable $name, string $reason): void
{
    $bad = array_values(array_filter($records, static fn (array $r): bool => !$fits($r)));
    if (!$bad) {
        return;
    }
    $names = array_map(static fn (array $r): string => htmlspecialchars((string) $name($r), ENT_QUOTES, 'UTF-8'), array_slice($bad, 0, 3));
    $more = count($bad) - count($names);
    bulkRefuse("Nothing was changed. $reason: " . implode(', ', $names) . ($more > 0 ? " and $more more" : '') . '. Untick them and try again.');
}

/** True when a text or rich-editor value has no content (an empty editor posts <p>&nbsp;</p> and the like). */
function bulkTextIsBlank($value): bool
{
    $text = html_entity_decode(strip_tags((string) $value, '<img><video><iframe><table><hr>'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $text) === '';
}

/** The explicit "Clear this field on the selected items" tick. */
function bulkClearRequested(): bool
{
    return !empty($_POST['clear_value']);
}

/**
 * Tag assignment input: [remove the existing tags first, tag ids to add]. Nothing chosen changes nothing unless the clear box is ticked.
 */
function bulkTags(string $tagsKey, string $removeKey, int $tagType): array
{
    $tags = bulkIds($tagsKey);
    $clear = bulkClearRequested();
    if (!$tags && !$clear) {
        bulkRefuse('No tags entered. Nothing was changed.');
    }
    foreach ($tags as $tag) {
        if (!bulkRow("SELECT tag_id FROM tags WHERE tag_id = $tag AND tag_type = $tagType")) {
            bulkRefuse('Choose a tag. Nothing was changed.');
        }
    }

    return [$clear || !empty($_POST[$removeKey]), $tags];
}

/** Open the action's transaction. A failing query throws, so nothing of the action is committed. */
function bulkBegin(): void
{
    global $mysqli;
    $GLOBALS['bulk_report_mode'] = (new mysqli_driver())->report_mode;
    $GLOBALS['bulk_after'] = [];
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    beginMoneyTransaction($mysqli);
}

/** Queue a side effect (log line, custom action, push) for after the commit. */
function bulkAfter(callable $effect): void
{
    $GLOBALS['bulk_after'][] = $effect;
}

function bulkCommit(): void
{
    global $mysqli;
    mysqli_commit($mysqli);
    mysqli_report($GLOBALS['bulk_report_mode']);
    foreach ($GLOBALS['bulk_after'] as $effect) {
        $effect();
    }
    $GLOBALS['bulk_after'] = [];
}

/**
 * A yes-no-like choice made from $_POST[$key]: blank (nothing chosen) refuses with $blank. Returns the chosen number, 0 included.
 */
function bulkNumber(string $key, string $blank): int
{
    $v = $_POST[$key] ?? '';
    $v = is_scalar($v) ? (string) $v : '';
    if (!ctype_digit($v)) {
        bulkRefuse($blank);
    }

    return (int) $v;
}

/** An unarchived category of $type, by id; anything else refuses. */
function bulkCategory(int $id, string $type): void
{
    if (!bulkRow("SELECT category_id FROM categories WHERE category_id = $id AND category_type = '$type' AND category_archived_at IS NULL")) {
        bulkRefuse('Choose a category. Nothing was changed.');
    }
}

/** An unarchived category of $type, by (already SQL-escaped) name; anything else refuses with "Choose $thing". */
function bulkCategoryName(string $name, string $type, string $thing): void
{
    if (!bulkRow("SELECT category_id FROM categories WHERE category_name = '$name' AND category_type = '$type' AND category_archived_at IS NULL")) {
        bulkRefuse("Choose $thing. Nothing was changed.");
    }
}

/** Target folder of a bulk move, as [id, name]: "0" is the root; a folder must be of the right kind and belong to every record's client. */
function bulkFolder(bool $credentialFolder, array $records, string $clientCol, string $nameCol): array
{
    $id = bulkNumber('bulk_folder_id', 'Choose a folder. Nothing was changed.');
    if ($id === 0) {
        return [0, '/'];
    }
    $row = bulkRow("SELECT folder_name, folder_client_id FROM folders WHERE folder_id = $id AND folder_location " . ($credentialFolder ? '= 2' : '!= 2'));
    if (!$row) {
        bulkRefuse('Choose a folder. Nothing was changed.');
    }
    bulkRequireAll($records, static fn (array $r): bool => (int) ($r[$clientCol] ?? $r['document_client_id'] ?? 0) === (int) $row['folder_client_id'],
        static fn (array $r): string => (string) ($r[$nameCol] ?? $r['document_name'] ?? ''), 'These belong to another client than the chosen folder');

    return [$id, sanitizeInput($row['folder_name'])];
}

/** The fields the two "create a ticket for each selected record" actions share; a value that was submitted but does not exist refuses. */
function bulkTicketInput(): void
{
    global $mysqli;
    $id = static fn (string $k): int => (int) ($_POST[$k] ?? 0);
    if (!in_array($_POST['bulk_priority'] ?? '', ['Low', 'Medium', 'High'], true)) {
        bulkRefuse('Choose a priority. Nothing was created.');
    }
    if ($id('bulk_category') && !bulkRow("SELECT category_id FROM categories WHERE category_id = {$id('bulk_category')} AND category_type = 'Ticket' AND category_archived_at IS NULL")) {
        bulkRefuse('Choose a category. Nothing was created.');
    }
    if ($id('bulk_project') && !bulkRow("SELECT project_id FROM projects WHERE project_id = {$id('bulk_project')} AND project_completed_at IS NULL AND project_archived_at IS NULL")) {
        bulkRefuse('Choose a project. Nothing was created.');
    }
    if ($id('bulk_assigned_to') && !staffUserIdOrZero($mysqli, $id('bulk_assigned_to'))) {
        bulkRefuse('Choose an agent. Nothing was created.');
    }
    if ($id('bulk_ticket_template_id') && !bulkRow("SELECT ticket_template_id FROM ticket_templates WHERE ticket_template_id = {$id('bulk_ticket_template_id')}")) {
        bulkRefuse('Choose a template. Nothing was created.');
    }
}
