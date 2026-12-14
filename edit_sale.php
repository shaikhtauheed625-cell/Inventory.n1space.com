<?php
require_once 'db.php';
header('Content-Type: text/html; charset=utf-8');

if (!isset($_GET['id'])) {
    die("Sale/Invoice ID not specified.");
}

$saleId = (int)$_GET['id'];

// Fetch Sale Info
$sStmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
$sStmt->execute([$saleId]);
$sale = $sStmt->fetch();

if (!$sale) {
    die("Invoice not found.");
}

// Fetch Existing Items
$iStmt = $pdo->prepare("SELECT si.*, 
                               COALESCE(p.name, si.manual_product_name) as display_name,
                               COALESCE(v.variation_name, si.manual_variation_name) as display_variation
                        FROM sale_items si
                        LEFT JOIN variations v ON si.variation_id = v.id
                        LEFT JOIN products p ON v.product_id = p.id
                        WHERE si.sale_id = ?");
$iStmt->execute([$saleId]);
$currentItems = $iStmt->fetchAll();

// Available products/variations
$vStmt = $pdo->query("SELECT v.id, p.name, v.variation_name, v.price, v.stock_quantity 
                      FROM variations v 
                      JOIN products p ON v.product_id = p.id 
                      ORDER BY p.name ASC");
$availableVariations = $vStmt->fetchAll();

// Handle Update Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        // 1. Revert previous stock changes if they were linked variations
        $prevItemsStmt = $pdo->prepare("SELECT variation_id, quantity FROM sale_items WHERE sale_id = ? AND variation_id IS NOT NULL");
        $prevItemsStmt->execute([$saleId]);
        $revertItems = $prevItemsStmt->fetchAll();
        $revertStmt = $pdo->prepare("UPDATE variations SET stock_quantity = stock_quantity + ? WHERE id = ?");
        foreach ($revertItems as $r) {
            $revertStmt->execute([$r['quantity'], $r['variation_id']]);
        }

        // 2. Delete existing items for this sale
        $delStmt = $pdo->prepare("DELETE FROM sale_items WHERE sale_id = ?");
        $delStmt->execute([$saleId]);

        // 3. Process new items and calculate totals
        $totalAmount = 0;
        $insertItemStmt = $pdo->prepare("INSERT INTO sale_items (sale_id, variation_id, manual_product_name, manual_variation_name, quantity, unit_price) VALUES (?, ?, ?, ?, ?, ?)");
        $deductStockStmt = $pdo->prepare("UPDATE variations SET stock_quantity = stock_quantity - ? WHERE id = ?");

        if (!empty($_POST['items'])) {
            foreach ($_POST['items'] as $item) {
                $qty = (int)($item['qty'] ?? 0);
                if ($qty <= 0) continue;

                $unitPrice = (float)($item['price'] ?? 0);
                $lineTotal = $unitPrice * $qty;
                $totalAmount += $lineTotal;

                if ($item['id'] === 'manual') {
                    $insertItemStmt->execute([
                        $saleId,
                        null,
                        $item['manual_name'] ?? 'Custom Item',
                        $item['variation'] ?? null,
                        $qty,
                        $unitPrice
                    ]);
                } else {
                    $varId = (int)$item['id'];
                    $insertItemStmt->execute([
                        $saleId,
                        $varId,
                        null,
                        null,
                        $qty,
                        $unitPrice
                    ]);
                    $deductStockStmt->execute([$qty, $varId]);
                }
            }
        }

        // Apply GST
        $gstRate = (float)($_POST['gst_rate'] ?? 0);
        $gstAmount = $totalAmount * ($gstRate / 100);
        $grandTotal = $totalAmount + $gstAmount;

        // 4. Update sales record
        $company = !empty($_POST['company']) ? trim($_POST['company']) : 'N1 Solution';
        $customerAddress = trim($_POST['customer_address'] ?? '');
        $workLocation = trim($_POST['work_location'] ?? '');
        $newDate = !empty($_POST['due_date']) ? $_POST['due_date'] : date('Y-m-d');
        $newSaleDateTime = $newDate . ' ' . date('H:i:s', strtotime($sale['sale_date']));

        $uSaleStmt = $pdo->prepare("UPDATE sales SET 
            customer_name = ?, 
            customer_phone = ?, 
            customer_address = ?, 
            work_location = ?, 
            total_amount = ?, 
            payment_status = ?, 
            payment_method = ?, 
            sale_date = ?,
            due_date = ?, 
            gst_rate = ?, 
            company = ?
            WHERE id = ?");

        $uSaleStmt->execute([
            trim($_POST['customer_name']),
            trim($_POST['customer_phone'] ?? ''),
            $customerAddress,
            $workLocation,
            $grandTotal,
            $_POST['payment_status'] ?? 'Paid',
            $_POST['payment_method'] ?? 'Cash',
            $newSaleDateTime,
            $newDate,
            $gstRate,
            $company,
            $saleId
        ]);

        $pdo->commit();
        header("Location: invoice.php?id=" . $saleId . "&company=" . urlencode($company));
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

include 'includes/header.php';
?>

<div class="row justify-content-center animate-fade-in">
    <div class="col-md-10">
        <div class="card p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="fw-bold mb-0">
                    <i class="fas fa-edit text-warning me-2"></i>Edit <?php echo $sale['type'] === 'Quotation' ? 'Quotation' : 'Invoice'; ?> #<?php echo str_pad($sale['id'], 5, '0', STR_PAD_LEFT); ?>
                </h2>
                <div>
                    <a href="invoice.php?id=<?php echo $sale['id']; ?>" class="btn btn-outline-info btn-sm me-2">View Invoice</a>
                    <a href="view_sales.php" class="btn btn-outline-secondary btn-sm">Back</a>
                </div>
            </div>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger bg-danger bg-opacity-10 border-danger border-opacity-25 text-danger"><?php echo $error; ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="row mb-4">
                    <div class="col-md-4">
                        <label class="form-label text-muted small uppercase fw-bold">Customer / Company Name</label>
                        <input type="text" name="customer_name" id="customer_name" class="form-control" required value="<?php echo htmlspecialchars($sale['customer_name']); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">Phone Number (WhatsApp)</label>
                        <input type="text" name="customer_phone" id="customer_phone" class="form-control" value="<?php echo htmlspecialchars($sale['customer_phone']); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold"><i class="fas fa-building text-info me-1"></i> Invoice Company</label>
                        <select name="company" id="company" class="form-select border-info border-opacity-50">
                            <option value="N1 Solution" <?php echo ($sale['company'] ?? '') === 'N1 Solution' ? 'selected' : ''; ?>>N1 Solution</option>
                            <option value="Hello IT" <?php echo ($sale['company'] ?? '') === 'Hello IT' ? 'selected' : ''; ?>>Hello IT</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small uppercase fw-bold"><i class="fas fa-map-marker-alt text-warning me-1"></i> Work Location</label>
                        <input type="text" name="work_location" class="form-control" placeholder="e.g. Kurnool" value="<?php echo htmlspecialchars($sale['work_location'] ?? ''); ?>">
                    </div>
                    <div class="col-md-12 mt-3">
                        <label class="form-label text-muted small uppercase fw-bold">Customer Address (Optional - will be shown on Invoice)</label>
                        <textarea name="customer_address" id="customer_address" class="form-control" rows="2"><?php echo htmlspecialchars($sale['customer_address'] ?? ''); ?></textarea>
                    </div>
                </div>

                <div class="row mb-4">
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">Payment Status</label>
                        <select name="payment_status" class="form-select">
                            <option value="Paid" <?php echo $sale['payment_status'] === 'Paid' ? 'selected' : ''; ?>>Paid</option>
                            <option value="Pending" <?php echo $sale['payment_status'] === 'Pending' ? 'selected' : ''; ?>>Pending / Credit</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">Payment Method</label>
                        <select name="payment_method" class="form-select">
                            <option value="Cash" <?php echo $sale['payment_method'] === 'Cash' ? 'selected' : ''; ?>>Cash</option>
                            <option value="UPI" <?php echo $sale['payment_method'] === 'UPI' ? 'selected' : ''; ?>>UPI / PhonePe / GPay</option>
                            <option value="Card" <?php echo $sale['payment_method'] === 'Card' ? 'selected' : ''; ?>>Credit/Debit Card</option>
                            <option value="Bank Transfer" <?php echo $sale['payment_method'] === 'Bank Transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">Date</label>
                        <input type="date" name="due_date" class="form-control" value="<?php echo date('Y-m-d', strtotime($sale['sale_date'])); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">GST Rate (%)</label>
                        <select name="gst_rate" id="gstRate" class="form-select">
                            <option value="0" <?php echo (float)$sale['gst_rate'] == 0 ? 'selected' : ''; ?>>0% (No GST)</option>
                            <option value="5" <?php echo (float)$sale['gst_rate'] == 5 ? 'selected' : ''; ?>>5%</option>
                            <option value="12" <?php echo (float)$sale['gst_rate'] == 12 ? 'selected' : ''; ?>>12%</option>
                            <option value="18" <?php echo (float)$sale['gst_rate'] == 18 ? 'selected' : ''; ?>>18%</option>
                            <option value="28" <?php echo (float)$sale['gst_rate'] == 28 ? 'selected' : ''; ?>>28%</option>
                        </select>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0">Invoice Items / Services</h5>
                    <button type="button" id="add-item" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-plus me-1"></i> Add Another Item
                    </button>
                </div>

                <div id="items-container">
                    <?php 
                    $itemIndex = 0;
                    foreach ($currentItems as $cItem): 
                        $isManual = empty($cItem['variation_id']);
                    ?>
                    <div class="row mb-3 item-row border-bottom border-secondary border-opacity-10 pb-3">
                        <div class="col-md-5">
                            <label class="form-label text-muted small">Select Product / Service</label>
                            <select name="items[<?php echo $itemIndex; ?>][id]" class="form-select item-select" required>
                                <option value="manual" <?php echo $isManual ? 'selected' : ''; ?>>-- Custom / Manual Entry --</option>
                                <?php foreach ($availableVariations as $var): ?>
                                    <option value="<?php echo $var['id']; ?>" 
                                            data-price="<?php echo $var['price']; ?>" 
                                            data-stock="<?php echo $var['stock_quantity']; ?>"
                                            <?php echo (!$isManual && $cItem['variation_id'] == $var['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($var['name'] . ' - ' . $var['variation_name'] . ' (₹' . $var['price'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            
                            <div class="manual-fields mt-2 <?php echo $isManual ? '' : 'd-none'; ?>">
                                <input type="text" name="items[<?php echo $itemIndex; ?>][manual_name]" class="form-control form-control-sm mb-1" placeholder="Item / Service Name" value="<?php echo htmlspecialchars($cItem['manual_product_name'] ?? ''); ?>" <?php echo $isManual ? 'required' : ''; ?>>
                                <input type="text" name="items[<?php echo $itemIndex; ?>][variation]" class="form-control form-control-sm" placeholder="Details / Notes (Optional)" value="<?php echo htmlspecialchars($cItem['manual_variation_name'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-muted small">Quantity</label>
                            <input type="number" name="items[<?php echo $itemIndex; ?>][qty]" class="form-control item-qty" min="1" value="<?php echo $cItem['quantity']; ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-muted small">Unit Price (₹)</label>
                            <input type="number" step="0.01" name="items[<?php echo $itemIndex; ?>][price]" class="form-control item-price" value="<?php echo $cItem['unit_price']; ?>" required>
                        </div>
                        <div class="col-md-2 text-end pt-4">
                            <button type="button" class="btn btn-outline-danger w-100 remove-item"><i class="fas fa-trash"></i></button>
                        </div>
                    </div>
                    <?php 
                    $itemIndex++;
                    endforeach; 
                    ?>
                </div>

                <!-- Totals Section -->
                <div class="row justify-content-end my-4">
                    <div class="col-md-5">
                        <div class="card p-3 border-secondary border-opacity-25" style="background: rgba(15, 23, 42, 0.4);">
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Subtotal:</span>
                                <span class="fw-bold" id="subtotal-amount">₹0.00</span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">GST Amount:</span>
                                <span class="fw-bold text-info" id="gst-amount">₹0.00</span>
                            </div>
                            <hr class="border-secondary opacity-25 my-2">
                            <div class="d-flex justify-content-between">
                                <span class="fs-5 fw-bold">Grand Total:</span>
                                <span class="fs-5 fw-bold text-success" id="grand-total">₹0.00</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-warning btn-lg fw-bold">
                        <i class="fas fa-save me-2"></i> Update Invoice
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let itemCount = <?php echo $itemIndex; ?>;

document.getElementById('add-item').addEventListener('click', function() {
    const container = document.getElementById('items-container');
    const newRow = document.createElement('div');
    newRow.className = 'row mb-3 item-row border-bottom border-secondary border-opacity-10 pb-3';
    newRow.innerHTML = `
        <div class="col-md-5">
            <label class="form-label text-muted small">Select Product / Service</label>
            <select name="items[${itemCount}][id]" class="form-select item-select" required>
                <option value="manual" selected>-- Custom / Manual Entry --</option>
                <?php foreach ($availableVariations as $var): ?>
                    <option value="<?php echo $var['id']; ?>" data-price="<?php echo $var['price']; ?>" data-stock="<?php echo $var['stock_quantity']; ?>">
                        <?php echo htmlspecialchars($var['name'] . ' - ' . $var['variation_name'] . ' (₹' . $var['price'] . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="manual-fields mt-2">
                <input type="text" name="items[${itemCount}][manual_name]" class="form-control form-control-sm mb-1" placeholder="Item / Service Name" required>
                <input type="text" name="items[${itemCount}][variation]" class="form-control form-control-sm" placeholder="Details / Notes (Optional)">
            </div>
        </div>
        <div class="col-md-2">
            <label class="form-label text-muted small">Quantity</label>
            <input type="number" name="items[${itemCount}][qty]" class="form-control item-qty" value="1" min="1" required>
        </div>
        <div class="col-md-3">
            <label class="form-label text-muted small">Unit Price (₹)</label>
            <input type="number" step="0.01" name="items[${itemCount}][price]" class="form-control item-price" placeholder="0.00" required>
        </div>
        <div class="col-md-2 text-end pt-4">
            <button type="button" class="btn btn-outline-danger w-100 remove-item"><i class="fas fa-trash"></i></button>
        </div>
    `;
    container.appendChild(newRow);
    itemCount++;
    updateTotal();
});

document.addEventListener('change', function(e) {
    if (e.target.classList.contains('item-select')) {
        const row = e.target.closest('.item-row');
        const manualFields = row.querySelector('.manual-fields');
        const priceInput = row.querySelector('.item-price');
        const option = e.target.options[e.target.selectedIndex];
        
        if (e.target.value === 'manual') {
            manualFields.classList.remove('d-none');
            manualFields.querySelectorAll('input').forEach(i => i.required = true);
            row.querySelector('[name*="[variation]"]').required = false;
        } else {
            manualFields.classList.add('d-none');
            manualFields.querySelectorAll('input').forEach(i => i.required = false);
            if (option && option.dataset.price) {
                priceInput.value = parseFloat(option.dataset.price).toFixed(2);
            }
        }
        updateTotal();
    }
});

document.addEventListener('click', function(e) {
    const btn = e.target.closest('.remove-item');
    if (btn) {
        const row = btn.closest('.item-row');
        if (document.querySelectorAll('.item-row').length > 1) {
            row.remove();
            updateTotal();
        } else {
            alert('You must have at least one item.');
        }
    }
});

document.addEventListener('input', updateTotal);
document.getElementById('gstRate').addEventListener('change', updateTotal);

function updateTotal() {
    let subtotal = 0;
    document.querySelectorAll('.item-row').forEach(row => {
        const qtyInput = row.querySelector('.item-qty');
        const priceInput = row.querySelector('.item-price');
        const qty = parseInt(qtyInput ? qtyInput.value : 0) || 0;
        let price = parseFloat(priceInput ? priceInput.value : 0) || 0;
        subtotal += price * qty;
    });
    
    const gstRate = parseFloat(document.getElementById('gstRate').value) || 0;
    const gstAmount = subtotal * (gstRate / 100);
    const grandTotal = subtotal + gstAmount;

    document.getElementById('subtotal-amount').textContent = '₹' + subtotal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('gst-amount').textContent = '₹' + gstAmount.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('grand-total').textContent = '₹' + grandTotal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

// Initial calculation
updateTotal();
</script>

<?php include 'includes/footer.php'; ?>
