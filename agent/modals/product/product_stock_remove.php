<?php

require_once '../../../includes/modal_header.php';

$product_id = intval($_GET['id']);

// Get product name and the stock on hand
$product_name = sanitizeInput(getFieldById('products', $product_id, 'product_name'));
$on_hand = floatval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT COALESCE(SUM(stock_qty), 0) FROM product_stock WHERE stock_product_id = $product_id"))[0] ?? 0);

// Generate the HTML form content using output buffering.
ob_start();
?>

<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fas fa-fw fa-box me-2"></i>Remove stock: <strong><?php echo $product_name; ?></strong></h5>
    <button type="button" class="close text-white" data-bs-dismiss="modal">
        <span>&times;</span>
    </button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
    <div class="modal-body">

        <p class="text-muted">Use this to correct a mistyped count or to record shrinkage or a write-off. In stock now: <strong><?= rtrim(rtrim(number_format($on_hand, 2, '.', ''), '0'), '.') ?></strong>. Stock cannot go below zero.</p>

        <div class="form-group">
            <label>QTY to remove <strong class="text-danger">*</strong></label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-fw fa-balance-scale"></i></span>
                </div>
                <input type="number" min="1" max="1000000" step="1" inputmode="numeric" class="form-control" name="qty" placeholder="Units to remove" required>
            </div>
        </div>

        <div class="form-group">
            <label>Reason <strong class="text-danger">*</strong></label>
            <textarea class="form-control" rows="3" name="note" placeholder="Why is this stock being removed?" required></textarea>
        </div>

    </div>

    <div class="modal-footer">
        <button type="submit" name="remove_product_stock" class="btn btn-danger text-bold"><i class="fas fa-minus me-2"></i>Remove Stock</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Cancel</button>
    </div>
</form>

<?php

require_once '../../../includes/modal_footer.php';
