<?php
// A child object linked to a ticket, asset, contact or other record must belong to that record's client (MSP-DS-11 / MSP-DS-30 / MSP-INJ-12).

/**
 * True when object $id of $kind belongs to $client_id. An id of 0 (nothing chosen) is fine. A project with client 0 is a shared
 * project and fits any client (the project pickers list "this client or 0"). Anything else must carry exactly the ticket's client,
 * so an internal ticket (client 0) links only objects with no client.
 */
function childBelongsToClient(mysqli $mysqli, string $kind, int $id, int $client_id): bool
{
    static $map = [
        'contact'  => ['contacts',  'contact_id',  'contact_client_id'],
        'asset'    => ['assets',    'asset_id',    'asset_client_id'],
        'vendor'   => ['vendors',   'vendor_id',   'vendor_client_id'],
        'location' => ['locations', 'location_id', 'location_client_id'],
        'project'  => ['projects',  'project_id',  'project_client_id'],
        'document'    => ['documents',    'document_id',    'document_client_id'],
        'credential'  => ['credentials',  'credential_id',  'credential_client_id'],
        'domain'      => ['domains',      'domain_id',      'domain_client_id'],
        'certificate' => ['certificates', 'certificate_id', 'certificate_client_id'],
        'file'        => ['files',        'file_id',        'file_client_id'],      // MSP-TENANT-2 (r4): the document/asset/contact link handlers
        'software'    => ['software',     'software_id',    'software_client_id'],
        'service'     => ['services',     'service_id',     'service_client_id'],
        'network'     => ['networks',     'network_id',     'network_client_id'],   // MSP-TENANT-2 (r5): asset primary-interface network
    ];
    if ($id <= 0) {
        return true;
    }
    // RT1121-R6 (MSP-TENANT-2): a network interface belongs to the client of the asset that owns it
    if ($kind === 'interface') {
        $res = mysqli_query($mysqli, "SELECT asset_client_id AS c FROM asset_interfaces JOIN assets ON asset_id = interface_asset_id WHERE interface_id = $id LIMIT 1");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return $row && (int) $row['c'] === $client_id;
    }
    if (!isset($map[$kind])) {
        return false;
    }
    [$table, $idCol, $clientCol] = $map[$kind];
    $res = mysqli_query($mysqli, "SELECT $clientCol AS c FROM $table WHERE $idCol = $id LIMIT 1");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) {
        return false;
    }
    $owner = (int) $row['c'];
    return $owner === $client_id || ($kind === 'project' && $owner === 0);
}

/** Same check for a list of ids (additional assets). */
function childrenBelongToClient(mysqli $mysqli, string $kind, $ids, int $client_id): bool
{
    foreach ((array) $ids as $id) {
        if (!childBelongsToClient($mysqli, $kind, (int) $id, $client_id)) {
            return false;
        }
    }
    return true;
}

/** Handler guard: flashes an error and redirects back when the child does not belong to the ticket's client. */
function assertSameClient(string $kind, $id, int $client_id): void
{
    global $mysqli;
    $ids = is_array($id) ? $id : [$id];
    if (!childrenBelongToClient($mysqli, $kind, $ids, $client_id)) {
        flash_alert("That $kind does not belong to this record's client; nothing was changed.", 'error');
        redirect();
        exit;
    }
}

/**
 * MSP-TENANT-2 (r5): EDIT handler guard. A value that is unchanged from what is already stored passes (a legacy cross-client link must
 * not make the whole record unsaveable); a changed value must belong to the record's client.
 */
function assertSameClientUnlessUnchanged(string $kind, int $id, int $stored_id, int $client_id): void
{
    if ($id === $stored_id) {
        return;
    }
    assertSameClient($kind, $id, $client_id);
}

/**
 * R7: list variant of the above (additional assets). Ids already stored on the record (legacy) stay saveable; only newly added ids are checked.
 */
function assertSameClientListUnlessUnchanged(string $kind, $ids, array $stored_ids, int $client_id): void
{
    $stored = array_map('intval', $stored_ids);
    assertSameClient($kind, array_values(array_diff(array_map('intval', (array) $ids), $stored)), $client_id);
}

/**
 * MSP-TENANT-2 (r4): LINK handler guard. Call right after enforceClientAccess() and BEFORE any name lookup. The record being linked
 * must exist and belong to the same client as the record it is linked to. The refusal is generic: it never echoes a name.
 */
function assertLinkSameClient(string $kind, int $id, int $client_id): void
{
    global $mysqli;
    if ($id <= 0 || !childBelongsToClient($mysqli, $kind, $id, $client_id)) {
        flash_alert('That record does not belong to this client; nothing was changed.', 'error');
        redirect();
        exit;
    }
}

/**
 * Display name of a linked record for UNLINK handlers (flash/audit text). Unlink must keep working for legacy cross-client link rows,
 * so it does not require a same-client record, but the name of a record in another client is never read or echoed: "#<id>" instead.
 */
function linkChildLabel(mysqli $mysqli, string $kind, int $id, int $client_id): string
{
    static $nameCol = [
        'contact' => 'contact_name', 'asset' => 'asset_name', 'vendor' => 'vendor_name', 'file' => 'file_name',
        'software' => 'software_name', 'service' => 'service_name', 'credential' => 'credential_name',
    ];
    static $tables = [
        'contact' => ['contacts', 'contact_id', 'contact_client_id'], 'asset' => ['assets', 'asset_id', 'asset_client_id'],
        'vendor' => ['vendors', 'vendor_id', 'vendor_client_id'], 'file' => ['files', 'file_id', 'file_client_id'],
        'software' => ['software', 'software_id', 'software_client_id'], 'service' => ['services', 'service_id', 'service_client_id'],
        'credential' => ['credentials', 'credential_id', 'credential_client_id'],
    ];
    if ($id <= 0 || !isset($tables[$kind])) {
        return '#' . max(0, $id);
    }
    [$t, $idc, $cc] = $tables[$kind];
    $nc = $nameCol[$kind];
    $res = mysqli_query($mysqli, "SELECT $nc AS n FROM $t WHERE $idc = $id AND $cc = " . (int) $client_id . " LIMIT 1");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return $row ? (string) $row['n'] : '#' . $id;
}
