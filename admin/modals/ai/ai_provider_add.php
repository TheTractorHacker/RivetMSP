<?php

require_once '../../../includes/modal_header.php';

ob_start();

?>

<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fa fa-fw fa-robot me-2"></i>New AI Provider</h5>
    <button type="button" class="close text-white" data-bs-dismiss="modal">
        <span>&times;</span>
    </button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?>">

    <div class="modal-body">

        <div class="form-group">
            <label>Provider Name <strong class="text-danger">*</strong></label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-fw fa-robot"></i></span>
                </div>
                <input type="text" class="form-control" name="provider" placeholder="ex OpenAI" required>
            </div>
        </div>

        <div class="form-group">
            <label>URL <strong class="text-danger">*</strong></label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-fw fa-globe"></i></span>
                </div>
                <input type="url" class="form-control" name="url" placeholder="ex https://api.openai.com/v1" required>
            </div>
            <div class="form-check small mt-1">
                <input type="hidden" name="outbound_allow_private_present" value="1">
                <input class="form-check-input" type="checkbox" name="outbound_allow_private" value="1" id="oap_ai_<?= bin2hex(random_bytes(3)) ?>" <?= rivetOutboundAllowPrivate($mysqli, 'ai') ? 'checked' : '' ?>>
                <label class="form-check-label text-muted">Allow a private (LAN) address for this integration. Off: only public hosts are accepted when you save a new address.</label>
            </div>
        </div>

        <div class="form-group">
            <label>API Key</label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-fw fa-key"></i></span>
                </div>
                <input type="text" class="form-control" name="api_key" placeholder="Enter API key here">
            </div>
        </div>

    </div>
    <div class="modal-footer">
        <button type="submit" name="add_ai_provider" class="btn btn-primary text-bold"><i class="fa fa-check me-2"></i>Create</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fa fa-times me-2"></i>Cancel</button>
    </div>
</form>

<?php
require_once '../../../includes/modal_footer.php';
