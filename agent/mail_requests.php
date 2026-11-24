<?php

// MSP-TENANT-1 (r4): declared before the layout include so a role without the module gets a real HTTP 403, not a 200 page after the header
$page_required_module = 'module_support';

require_once "includes/inc_all.php";

enforceUserPermission('module_support');

// Client-scope restriction: a mail request has no client_id of its own until converted,
// so techs restricted via user_client_permissions are scoped by the mailbox's configured
// default client instead. Mailboxes with no default client (shared/general inboxes) stay
// visible to everyone, since there's no client to scope them to.
$sql = mysqli_query($mysqli, "SELECT mr.*, m.mailbox_name, m.mailbox_email,
        (SELECT COUNT(*) FROM mail_request_attachments WHERE mail_request_attachment_mail_request_id = mr.mail_request_id) AS attachment_count
    FROM mail_requests mr
    LEFT JOIN mailboxes m ON m.mailbox_id = mr.mail_request_mailbox_id
    WHERE mr.mail_request_archived_at IS NULL
      AND (
          NOT EXISTS (SELECT 1 FROM user_client_permissions WHERE user_id = $session_user_id LIMIT 1)
          OR m.mailbox_default_client_id IS NULL
          OR EXISTS (SELECT 1 FROM user_client_permissions ucp WHERE ucp.user_id = $session_user_id AND ucp.client_id = m.mailbox_default_client_id LIMIT 1)
      )
    ORDER BY mr.mail_request_created_at DESC");

// RT1121-R5: reason + verdict badges as on the admin queue; verdicts fetched in one IN() pass (mail_log.mail_log_mail_request_id is not indexed)
$mr_rows = [];
while ($r = mysqli_fetch_assoc($sql)) { $mr_rows[] = $r; }
$mr_verdicts = [];
if ($mr_rows) {
    $mr_ids = implode(',', array_map(fn($r) => intval($r['mail_request_id']), $mr_rows));
    $vq = mysqli_query($mysqli, "SELECT mail_log_mail_request_id, mail_log_detail FROM mail_log WHERE mail_log_mail_request_id IN ($mr_ids) ORDER BY mail_log_id");
    while ($vq && ($v = mysqli_fetch_assoc($vq))) { $mr_verdicts[(int) $v['mail_log_mail_request_id']] = $v['mail_log_detail']; }
}

?>

<div class="card card-dark">
    <div class="card-header py-2">
        <h3 class="card-title mt-2"><i class="fas fa-fw fa-inbox me-2"></i>Requests</h3>
    </div>

    <div class="card-body">
        <p class="text-muted">Emails from senders that don't match a known contact or domain land here for review. Convert a request into a ticket (picking the client it belongs to), or dismiss it.</p>
        <hr>
        <div class="table-responsive">
            <table class="table table-striped table-borderless table-hover">
                <thead class="text-dark">
                    <tr>
                        <th>From</th>
                        <th>Subject</th>
                        <th>Mailbox</th>
                        <th>Received</th>
                        <th>Attachments</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($mr_rows as $row) {
                    $row['verdict_detail'] = $mr_verdicts[(int) $row['mail_request_id']] ?? '';
                    $mr_id           = intval($row['mail_request_id']);
                    $mr_from_email   = nullable_htmlentities($row['mail_request_from_email']);
                    $mr_from_name    = nullable_htmlentities($row['mail_request_from_name']);
                    $mr_subject      = nullable_htmlentities($row['mail_request_subject']);
                    $mr_mailbox_name = nullable_htmlentities($row['mailbox_name'] ?: $row['mailbox_email']);
                    $mr_received_at  = nullable_htmlentities($row['mail_request_received_at']);
                    $mr_attachments  = intval($row['attachment_count']);
                ?>
                <tr>
                    <td>
                        <?= $mr_from_name ? "$mr_from_name " : '' ?><span class="text-muted">&lt;<?= $mr_from_email ?>&gt;</span>
                    </td>
                    <td><?= $mr_subject !== '' ? $mr_subject : '<span class="text-muted">No Subject</span>' ?>
                        <?php if (($row['mail_request_reason'] ?? '') === 'rate_limited') { ?><span class="badge text-bg-danger ms-1" title="The sender exceeded the hourly message cap">Rate limited</span>
                        <?php } elseif (($row['mail_request_reason'] ?? '') === 'unverified_sender') { ?><span class="badge text-bg-danger ms-1" title="The mail provider did not verify (SPF/DKIM/DMARC) that this message came from the address it claims. Held instead of being filed under a client or ticket.">Unverified sender</span>
                        <?php } elseif (($row['mail_request_reason'] ?? '') === 'sender_mismatch') { ?><span class="badge text-bg-warning ms-1" title="Reply to a ticket by someone who is not its contact">Not the ticket contact</span><?php } ?>
                        <?php if (($row['mail_request_reason'] ?? '') !== 'unverified_sender' && str_starts_with((string) ($row['verdict_detail'] ?? ''), 'unproven: ')) { ?><span class="badge text-bg-danger ms-1" title="The mail provider did not verify that this message came from the address it claims (failed, or no usable verdict). Confirm by another channel before acting on it.">Not verified</span><?php } ?>
                    </td>
                    <td><?= $mr_mailbox_name ?: '<span class="text-muted">Unknown</span>' ?></td>
                    <td><?= $mr_received_at ?></td>
                    <td>
                        <?php if ($mr_attachments > 0) { ?>
                            <span class="badge text-bg-secondary"><i class="fas fa-paperclip me-1"></i><?= $mr_attachments ?></span>
                        <?php } else { ?>
                            <span class="text-muted">&mdash;</span>
                        <?php } ?>
                    </td>
                    <td class="text-center" style="white-space:nowrap;">
                        <a href="#" class="btn btn-xs btn-secondary ajax-modal" data-modal-url="modals/mail_request/mail_request_view.php?id=<?= $mr_id ?>">
                            <i class="fas fa-eye"></i> View
                        </a>
                        <?php if (lookupUserPermission('module_support') >= 2) { ?>
                        <a href="#" class="btn btn-xs btn-primary ajax-modal" data-modal-url="modals/mail_request/mail_request_convert.php?id=<?= $mr_id ?>">
                            <i class="fas fa-check"></i> Convert to Ticket
                        </a>
                        <a href="post.php?dismiss_mail_request=<?= $mr_id ?>&csrf_token=<?= $_SESSION['csrf_token'] ?>"
                           class="btn btn-xs btn-danger confirm-link ms-1">
                            <i class="fas fa-trash"></i> Dismiss
                        </a>
                        <?php } ?>
                    </td>
                </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
