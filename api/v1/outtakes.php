<?php
// GET    /api/v1/tickets/{id}/outtakes  - list outtake forms for a ticket
// POST   /api/v1/tickets/{id}/outtake   - create outtake form
// GET    /api/v1/outtakes/{id}          - outtake detail
// POST   /api/v1/outtakes/{id}/sign     - sign an outtake
// DELETE /api/v1/outtakes/{id}          - delete an outtake
defined('FROM_API') || die();
require_once __DIR__ . '/includes/api_permissions.php';

$uid = $api_user_id;

api_require_module_permission($mysqli, $uid, 'module_support', $method === 'GET' ? 1 : 2);

// The sign token opens the guest signing page, so it is a write capability: read-only roles and read-only API keys get null.
$can_sign = api_module_permission_ok($mysqli, $uid, 'module_support', 2)
    && !(!empty($legacy_api_key_auth) && ($legacy_key_permission ?? 'write') === 'read');

// Client-scope restriction, mirroring tickets.php/worksheets.php: agents with rows in
// user_client_permissions may only access tickets/outtakes whose client is in their
// permitted set.
function _api_outtakes_ticket_scope_ok($mysqli, int $uid, int $ticket_id): bool {
    return (bool) mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT t.ticket_id FROM tickets t
         WHERE t.ticket_id = $ticket_id
           AND " . api_client_scope_sql('t.ticket_client_id') . "
         LIMIT 1"
    ));
}

// tickets/{id}/outtakes and tickets/{id}/outtake: $id is the ticket_id directly.
if ($resource === 'tickets' && $id !== null) {
    if (!_api_outtakes_ticket_scope_ok($mysqli, $uid, $id)) api_error(403, 'Access denied');
}

// outtakes/{id}/*: $id is the outtake_id — resolve to its ticket to check scope.
if ($resource === 'outtakes' && $id !== null) {
    $ot_ticket = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT outtake_ticket_id FROM ticket_outtake_forms WHERE outtake_id = $id LIMIT 1"));
    if (!$ot_ticket) api_error(404, 'Outtake not found');
    if (!_api_outtakes_ticket_scope_ok($mysqli, $uid, intval($ot_ticket['outtake_ticket_id']))) {
        api_error(403, 'Access denied');
    }
}

// List outtakes for a ticket
if ($resource === 'tickets' && $id !== null && $sub === 'outtakes' && $method === 'GET') {
    $outtakes = [];
    $sql = mysqli_query($mysqli,
        "SELECT ot.outtake_id, ot.outtake_sign_token, ot.outtake_tech_notes,
                ot.outtake_created_at, ot.outtake_signed_name, ot.outtake_signed_at,
                u.user_name AS created_by_name
         FROM ticket_outtake_forms ot
         LEFT JOIN users u ON ot.outtake_created_by = u.user_id
         WHERE ot.outtake_ticket_id = $id
         ORDER BY ot.outtake_created_at DESC"
    );
    while ($row = mysqli_fetch_assoc($sql)) {
        $outtakes[] = [
            'id'          => intval($row['outtake_id']),
            'sign_token'  => $can_sign ? $row['outtake_sign_token'] : null,
            'notes'       => $row['outtake_tech_notes'],
            'created_by'  => $row['created_by_name'],
            'created_at'  => $row['outtake_created_at'],
            'signed_name' => $row['outtake_signed_name'],
            'signed_at'   => $row['outtake_signed_at'],
            'signed'      => !empty($row['outtake_signed_at']),
        ];
    }
    api_response(200, $outtakes);
}

// Create outtake form
if ($resource === 'tickets' && $id !== null && $sub === 'outtake' && $method === 'POST') {
    $sign_token = bin2hex(random_bytes(32));
    mysqli_query($mysqli,
        "INSERT INTO ticket_outtake_forms
         (outtake_ticket_id, outtake_sign_token, outtake_created_by)
         VALUES ($id, '$sign_token', $uid)"
    );
    $outtake_id = mysqli_insert_id($mysqli);
    api_response(201, ['id' => $outtake_id]);
}

// Outtake detail
if ($resource === 'outtakes' && $id !== null && $sub === null && $method === 'GET') {
    $row = mysqli_fetch_assoc(mysqli_query($mysqli,
        "SELECT ot.*, u.user_name AS created_by_name,
                t.ticket_subject, c.client_name,
                co.contact_name
         FROM ticket_outtake_forms ot
         LEFT JOIN users u ON ot.outtake_created_by = u.user_id
         LEFT JOIN tickets t ON ot.outtake_ticket_id = t.ticket_id
         LEFT JOIN clients c ON t.ticket_client_id = c.client_id
         LEFT JOIN contacts co ON t.ticket_contact_id = co.contact_id
         WHERE ot.outtake_id = $id LIMIT 1"
    ));
    if (!$row) api_error(404, 'Outtake not found');
    api_response(200, [
        'id'             => intval($row['outtake_id']),
        'sign_token'     => $can_sign ? $row['outtake_sign_token'] : null,
        'notes'          => $row['outtake_tech_notes'],
        'created_by'     => $row['created_by_name'],
        'created_at'     => $row['outtake_created_at'],
        'signed_name'    => $row['outtake_signed_name'],
        'signed_at'      => $row['outtake_signed_at'],
        'signed'         => !empty($row['outtake_signed_at']),
        'ticket_subject' => $row['ticket_subject'],
        'client'         => $row['client_name'],
        'contact_name'   => $row['contact_name'],
    ]);
}

// Sign an outtake
if ($resource === 'outtakes' && $id !== null && $sub === 'sign' && $method === 'POST') {
    $body        = json_decode(file_get_contents('php://input'), true) ?? [];
    $signed_name = trim((string) ($body['signed_name'] ?? ''));   // raw: signOuttakeForm() sanitises it itself (escaping here would double-escape an apostrophe)
    $signature   = $body['signature'] ?? '';

    if (empty($signed_name)) api_error(400, 'signed_name required');

    if ($signature && strlen($signature) > 524288) api_error(400, 'Signature payload too large');
    if ($signature && !preg_match('/^data:image\/(png|jpeg);base64,[A-Za-z0-9+\/=]+$/', $signature)) {
        api_error(400, 'Invalid signature format');
    }

    // The phone signs through the SAME routine as the web (agent/post/outtake.php, guest/guest_post.php): it marks the form signed (once, atomically), builds
    // the signed PDF, files it under the client's "Outtake Forms" folder, attaches it to the ticket and adds the Internal ticket note. The old inline
    // UPDATE + one-line reply did none of that, so a form signed on the phone left no signed PDF or attachment on the ticket in the web portal (TCK-144).
    require_once __DIR__ . '/../../includes/outtake_functions.php';
    $result = signOuttakeForm($mysqli, $id, $signed_name, $signature);
    if (empty($result['ok'])) {
        $err = (string) ($result['error'] ?? 'Could not sign the outtake form');
        api_error(str_contains($err, 'already been signed') ? 409 : 400, $err);   // MSP-DS-86: a signed outtake can never be re-signed
    }

    api_response(200, ['ok' => true]);
}

// Delete an outtake
if ($resource === 'outtakes' && $id !== null && $sub === null && $method === 'DELETE') {
    // MSP-DS-86: a signed outtake form is evidence and is not deleted.
    mysqli_query($mysqli, "DELETE FROM ticket_outtake_forms WHERE outtake_id = $id AND outtake_signed_at IS NULL");
    if (mysqli_affected_rows($mysqli) < 1) api_error(409, 'Outtake form is already signed');
    api_response(200, ['ok' => true]);
}

api_error(404, 'Not found');
