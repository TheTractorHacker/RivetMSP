<?php

/*
 * ITFlow - GET/POST request handler for client domains
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['add_domain'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    require_once 'domain_model.php';
    $extended_log_description = '';
    $client_id = intval($_POST['client_id']);

    enforceClientAccess();

    // MSP-TENANT-2 (r5): linked records must belong to this client, checked BEFORE the write
    require_once dirname(__DIR__, 2) . '/includes/same_client.php';
    foreach ([$registrar, $dnshost, $webhost, $mailhost] as $dom_vendor) { assertSameClient('vendor', $dom_vendor, $client_id); }

    // A public mailbox provider is nobody's client domain (inbound mail from it must never be routed to one client, MSP-DS-33)
    require_once dirname(__DIR__, 2) . '/includes/inbound_routing.php';
    if (inboundIsFreemailDomain($name)) {
        flash_alert("<strong>" . nullable_htmlentities($name) . "</strong> is a public mailbox provider and cannot be added as a client domain", 'error');
        redirect();
    }

    // Set/check/lookup expiry date
    if (strtotime($expire)) {
        $expire = "'" . $expire . "'";
    }
    else {
        $expire = getDomainExpirationDate($name);
        if (strtotime($expire)) {
            $expire = "'" . $expire . "'";
        } else {
            $expire = 'NULL';
        }
    }

    // NS, MX, A and WHOIS records/data
    $records = getDomainRecords($name);
    $a = sanitizeInput($records['a']);
    $ns = sanitizeInput($records['ns']);
    $mx = sanitizeInput($records['mx']);
    $txt = sanitizeInput($records['txt']);
    $whois = sanitizeInput($records['whois']);

    // MSP-DS-16/33: only an administrator may switch on 'route inbound mail' for a domain (a Write-level tech could otherwise claim any sender domain)
    $route_mail = ($session_is_admin && !empty($_POST['route_mail'])) ? 1 : 0;

    // Add domain record
    mysqli_query($mysqli,"INSERT INTO domains SET domain_route_mail = $route_mail, domain_name = '$name', domain_description = '$description', domain_registrar = $registrar,  domain_webhost = $webhost, domain_dnshost = $dnshost, domain_mailhost = $mailhost, domain_expire = $expire, domain_ip = '$a', domain_name_servers = '$ns', domain_mail_servers = '$mx', domain_txt = '$txt', domain_raw_whois = '$whois', domain_notes = '$notes', domain_client_id = $client_id");

    // Get inserted ID (for linking certificate, if exists)
    $domain_id = mysqli_insert_id($mysqli);

    // Get SSL cert for domain (if exists)
    $certificate = getSSL($name);
    if ($certificate['success'] == "TRUE") {
        $expire = sanitizeInput($certificate['expire']);
        $issued_by = sanitizeInput($certificate['issued_by']);
        $public_key = sanitizeInput($certificate['public_key']);

        mysqli_query($mysqli,"INSERT INTO certificates SET certificate_name = '$name', certificate_domain = '$name', certificate_issued_by = '$issued_by', certificate_expire = '$expire', certificate_public_key = '$public_key', certificate_domain_id = $domain_id, certificate_client_id = $client_id");
        $extended_log_description = ', with associated SSL cert';
    }

    logAction("Domain", "Create", "$session_name created domain $name$extended_log_description", $client_id, $domain_id);

    flash_alert("Domain <strong>$name</strong> created");

    redirect();

}

if (isset($_POST['edit_domain'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    require_once 'domain_model.php';

    $domain_id = intval($_POST['domain_id']);

    $client_id = intval(getFieldById('domains', $domain_id, 'domain_client_id'));

    enforceClientAccess();

    // MSP-TENANT-2 (r5): linked records must belong to this client, checked BEFORE the write
    require_once dirname(__DIR__, 2) . '/includes/same_client.php';
    $dom_old = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT domain_registrar, domain_dnshost, domain_webhost, domain_mailhost FROM domains WHERE domain_id = $domain_id"));
    assertSameClientUnlessUnchanged('vendor', $registrar, intval($dom_old['domain_registrar'] ?? 0), $client_id);
    assertSameClientUnlessUnchanged('vendor', $dnshost, intval($dom_old['domain_dnshost'] ?? 0), $client_id);
    assertSameClientUnlessUnchanged('vendor', $webhost, intval($dom_old['domain_webhost'] ?? 0), $client_id);
    assertSameClientUnlessUnchanged('vendor', $mailhost, intval($dom_old['domain_mailhost'] ?? 0), $client_id);

    // Renaming a domain to a public mailbox provider is refused as on add (MSP-DS-33); an untouched legacy name still saves
    require_once dirname(__DIR__, 2) . '/includes/inbound_routing.php';
    if (inboundIsFreemailDomain($name) && strcasecmp((string) getFieldById('domains', $domain_id, 'domain_name', 'raw'), $name) !== 0) {
        flash_alert("<strong>" . nullable_htmlentities($name) . "</strong> is a public mailbox provider and cannot be added as a client domain", 'error');
        redirect();
    }

    // Set/check/lookup expiry date
    if (strtotime($expire) && (new DateTime($expire)) > (new DateTime())) {
        $expire = "'" . $expire . "'";

    } else {
        $expire = getDomainExpirationDate($name);
        if (strtotime($expire)) {
            $expire = "'" . $expire . "'";
        } else {
            $expire = 'NULL';
        }
    }


    // Update NS, MX, A and WHOIS records/data
    $records = getDomainRecords($name);
    $a = sanitizeInput($records['a']);
    $ns = sanitizeInput($records['ns']);
    $mx = sanitizeInput($records['mx']);
    $txt = sanitizeInput($records['txt']);
    $whois = sanitizeInput($records['whois']);

    // Current domain info
    $original_domain_info = mysqli_fetch_assoc(mysqli_query($mysqli,"
        SELECT
            domains.*,
            registrar.vendor_name AS registrar_name,
            dnshost.vendor_name AS dnshost_name,
            mailhost.vendor_name AS mailhost_name,
            webhost.vendor_name AS webhost_name
        FROM domains
        LEFT JOIN vendors AS registrar ON domains.domain_registrar = registrar.vendor_id
        LEFT JOIN vendors AS dnshost ON domains.domain_dnshost = dnshost.vendor_id
        LEFT JOIN vendors AS mailhost ON domains.domain_mailhost = mailhost.vendor_id
        LEFT JOIN vendors AS webhost ON domains.domain_webhost = webhost.vendor_id
        WHERE domain_id = $domain_id
    "));

    // MSP-DS-16/33: the 'route inbound mail' flag is admin-only; a non-admin edit keeps it, except that renaming a domain clears it
    // (the flag was granted to the old name, not to whatever name a technician types next)
    if ($session_is_admin) {
        $route_mail = !empty($_POST['route_mail']) ? 1 : 0;
    } else {
        $route_mail = strcasecmp((string) ($original_domain_info['domain_name'] ?? ''), $name) === 0 ? intval($original_domain_info['domain_route_mail'] ?? 0) : 0;
    }

    // Update domain
    mysqli_query($mysqli,"UPDATE domains SET domain_route_mail = $route_mail, domain_name = '$name', domain_description = '$description', domain_registrar = $registrar,  domain_webhost = $webhost, domain_dnshost = $dnshost, domain_mailhost = $mailhost, domain_expire = $expire, domain_ip = '$a', domain_name_servers = '$ns', domain_mail_servers = '$mx', domain_txt = '$txt', domain_raw_whois = '$whois', domain_notes = '$notes' WHERE domain_id = $domain_id");

    // Fetch updated info
    $new_domain_info = mysqli_fetch_assoc(mysqli_query($mysqli,"
        SELECT
            domains.*,
            registrar.vendor_name AS registrar_name,
            dnshost.vendor_name AS dnshost_name,
            mailhost.vendor_name AS mailhost_name,
            webhost.vendor_name AS webhost_name
        FROM domains
        LEFT JOIN vendors AS registrar ON domains.domain_registrar = registrar.vendor_id
        LEFT JOIN vendors AS dnshost ON domains.domain_dnshost = dnshost.vendor_id
        LEFT JOIN vendors AS mailhost ON domains.domain_mailhost = mailhost.vendor_id
        LEFT JOIN vendors AS webhost ON domains.domain_webhost = webhost.vendor_id
        WHERE domain_id = $domain_id
    "));

    // Compare/log changes
    $ignored_columns = ["domain_updated_at", "domain_accessed_at", "domain_registrar", "domain_webhost", "domain_dnshost", "domain_mailhost"];
    foreach ($original_domain_info as $column => $old_value) {
        $new_value = $new_domain_info[$column];
        if ($old_value != $new_value && !in_array($column, $ignored_columns)) {
            $column = sanitizeInput($column);
            $old_value = sanitizeInput($old_value);
            $new_value = sanitizeInput($new_value);
            mysqli_query($mysqli,"INSERT INTO domain_history SET domain_history_column = '$column', domain_history_old_value = '$old_value', domain_history_new_value = '$new_value', domain_history_domain_id = $domain_id");
        }
    }

    logAction("Domain", "Edit", "$session_name edited domain $name", $client_id, $domain_id);

    flash_alert("Domain <strong>$name</strong> edited");

    redirect();

}

if (isset($_GET['archive_domain'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 2);

    $domain_id = intval($_GET['archive_domain']);

    //Get domain Name
    $sql = mysqli_query($mysqli,"SELECT * FROM domains WHERE domain_id = $domain_id");
    $row = mysqli_fetch_assoc($sql);
    $domain_name = sanitizeInput($row['domain_name']);
    $client_id = intval($row['domain_client_id']);

    enforceClientAccess();

    mysqli_query($mysqli,"UPDATE domains SET domain_archived_at = NOW() WHERE domain_id = $domain_id");

    logAction("Domain", "Archive", "$session_name archived domain $domain_name", $client_id, $domain_id);

    flash_alert("Domain <strong>$domain_name archived", 'error');

    redirect();

}

if(isset($_GET['restore_domain'])){

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 2);

    $domain_id = intval($_GET['restore_domain']);

    // Get Name and Client ID for logging and alert message
    $sql = mysqli_query($mysqli,"SELECT domain_name, domain_client_id FROM domains WHERE domain_id = $domain_id");
    $row = mysqli_fetch_assoc($sql);
    $domain_name = sanitizeInput($row['domain_name']);
    $client_id = intval($row['domain_client_id']);

    enforceClientAccess();

    mysqli_query($mysqli,"UPDATE domains SET domain_archived_at = NULL WHERE domain_id = $domain_id");

    logAction("Domain", "Restore", "$session_name restored domain $domain_name", $client_id, $domain_id);

    flash_alert("Domain <strong>$domain_name</strong> restored");

    redirect();

}

if (isset($_GET['delete_domain'])) {

    validateCSRFToken($_GET['csrf_token']);

    enforceUserPermission('module_support', 3);

    $domain_id = intval($_GET['delete_domain']);

    // Get Domain Name and Client ID for logging and alert message
    $sql = mysqli_query($mysqli,"SELECT domain_name, domain_client_id FROM domains WHERE domain_id = $domain_id");
    $row = mysqli_fetch_assoc($sql);
    $domain_name = sanitizeInput($row['domain_name']);
    $client_id = intval($row['domain_client_id']);

    enforceClientAccess();

    mysqli_query($mysqli,"DELETE FROM domains WHERE domain_id = $domain_id");

    logAction("Domain", "Delete", "$session_name deleted domain $domain_name", $client_id);

    flash_alert("Domain <strong>$domain_name</strong> deleted", 'error');

    redirect();

}

if (isset($_POST['bulk_archive_domains'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 3);

    if (isset($_POST['domain_ids'])) {

        // Get Selected Count
        $count = count($_POST['domain_ids']);

        // Cycle through array and archive each record
        foreach ($_POST['domain_ids'] as $domain_id) {

            $domain_id = intval($domain_id);

            // Get Name and Client ID for logging and alert message
            $sql = mysqli_query($mysqli,"SELECT domain_name, domain_client_id FROM domains WHERE domain_id = $domain_id");
            $row = mysqli_fetch_assoc($sql);
            $domain_name = sanitizeInput($row['domain_name']);
            $client_id = intval($row['domain_client_id']);

            enforceClientAccess();

            mysqli_query($mysqli,"UPDATE domains SET domain_archived_at = NOW() WHERE domain_id = $domain_id");

            logAction("Domain", "Archive", "$session_name archived domain $domain_name", $client_id, $domain_id);
        }

        logAction("Domain", "Bulk Archive", "$session_name archived $count domain(s)", $client_id);

        flash_alert("Archived <strong>$count</strong> domain(s)", 'error');

    }

    redirect();

}

if (isset($_POST['bulk_restore_domains'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 2);

    if (isset($_POST['domain_ids'])) {

        // Get Selected Count
        $count = count($_POST['domain_ids']);

        // Cycle through array and restore
        foreach ($_POST['domain_ids'] as $domain_id) {

            $domain_id = intval($domain_id);

            // Get Name and Client ID for logging and alert message
            $sql = mysqli_query($mysqli,"SELECT domain_name, domain_client_id FROM domains WHERE domain_id = $domain_id");
            $row = mysqli_fetch_assoc($sql);
            $domain_name = sanitizeInput($row['domain_name']);
            $client_id = intval($row['domain_client_id']);

            enforceClientAccess();

            mysqli_query($mysqli,"UPDATE domains SET domain_archived_at = NULL WHERE domain_id = $domain_id");

            logAction("Domain", "Restore", "$session_name restored domain $domain_name", $client_id, $domain_id);

        }

        logAction("Domain", "Bulk Restore", "$session_name restored $count domain(s)", $client_id);

        flash_alert("Restored <strong>$count</strong> domain(s)");

    }

    redirect();

}

if (isset($_POST['bulk_delete_domains'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support', 3);

    if (isset($_POST['domain_ids'])) {

        // Get Selected Count
        $count = count($_POST['domain_ids']);

        // Cycle through array and delete each domain
        foreach ($_POST['domain_ids'] as $domain_id) {

            $domain_id = intval($domain_id);

            // Get Name and Client ID for logging and alert message
            $sql = mysqli_query($mysqli,"SELECT domain_name, domain_client_id FROM domains WHERE domain_id = $domain_id");
            $row = mysqli_fetch_assoc($sql);
            $domain_name = sanitizeInput($row['domain_name']);
            $client_id = intval($row['domain_client_id']);

            enforceClientAccess();

            mysqli_query($mysqli, "DELETE FROM domains WHERE domain_id = $domain_id AND domain_client_id = $client_id");

            logAction("Domain", "Delete", "$session_name deleted domain $domain_name", $client_id);
        }

        logAction("Domain", "Bulk Delete", "$session_name deleted $count domain(s)", $client_id);

        flash_alert("Deleted <strong>$count</strong> domain(s)", 'error');

    }

    redirect();

}

if (isset($_POST['export_domains_csv'])) {

    validateCSRFToken($_POST['csrf_token']);

    enforceUserPermission('module_support');

    if ($_POST['client_id']) {
        $client_id = intval($_POST['client_id']);
        $client_query = "AND domain_client_id = $client_id";
        $client_name = getFieldById('clients', $client_id, 'client_name');
        $file_name_prepend = "$client_name-";
        enforceClientAccess();
    } else {
        $client_query = '';
        $client_id = 0;
        $file_name_prepend = "$session_company_name-";
    }

    $sql = mysqli_query($mysqli,"SELECT * FROM domains LEFT JOIN clients ON client_id = domain_client_id WHERE domain_archived_at IS NULL $client_query $access_permission_query ORDER BY domain_name ASC");

    $num_rows = mysqli_num_rows($sql);

    if ($num_rows > 0) {
        $delimiter = ",";
        $enclosure = '"';
        $escape    = '';   // empty: plain RFC 4180 quoting; a backslash escape lets  x\",=2+5  split into a formula cell (MSP-DS-99, review R21)
        $filename = sanitize_filename($file_name_prepend . "Domains-" . date('Y-m-d_H-i-s') . ".csv");

        //create a file pointer
        $f = fopen('php://memory', 'w');

        //set column headers
        $fields = array('Domain', 'Description', 'Registrar', 'Web Host', 'Expiration Date');
        fputcsv($f, $fields, $delimiter, $enclosure, $escape);

        //output each row of the data, format line as csv and write to file pointer
        while($row = $sql->fetch_assoc()) {
            $lineData = array($row['domain_name'], $row['domain_description'], $row['domain_registrar'], $row['domain_webhost'], $row['domain_expire']);
            fputcsv($f, csvSafeRow($lineData), $delimiter, $enclosure, $escape);
        }

        //move back to beginning of file
        fseek($f, 0);

        //set headers to download file rather than displayed
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '";');

        //output all remaining data on a file pointer
        fpassthru($f);
    }

    logAction("Domain", "Export", "$session_name exported $num_rows domain(s)", $client_id);

    exit;

}
