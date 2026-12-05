<?php
require_once 'db.php';
header('Content-Type: text/html; charset=utf-8');

$vStmt = $pdo->query("SELECT v.id, p.name, v.variation_name, v.price, v.stock_quantity 
                      FROM variations v 
                      JOIN products p ON v.product_id = p.id 
                      WHERE v.stock_quantity > 0
                      ORDER BY p.name ASC");
$availableVariations = $vStmt->fetchAll();

// Fetch unique recent customers for auto-suggestion & auto-fill
$cStmt = $pdo->query("SELECT customer_name, customer_phone, customer_address, company 
                      FROM sales 
                      WHERE customer_name IS NOT NULL AND customer_name != '' 
                      ORDER BY id DESC");
$recentCustomers = [];
while ($row = $cStmt->fetch()) {
    $trimmedName = trim($row['customer_name']);
    if (!isset($recentCustomers[$trimmedName])) {
        $recentCustomers[$trimmedName] = [
            'name' => $trimmedName,
            'phone' => trim($row['customer_phone'] ?? ''),
            'address' => trim($row['customer_address'] ?? ''),
            'company' => trim($row['company'] ?? 'N1 Solution')
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        $totalAmount = 0;
        
        // Calculate Total
        foreach ($_POST['items'] as $item) {
            if ($item['qty'] > 0) {
                if ($item['id'] === 'manual') {
                    $totalAmount += (float)$item['price'] * (int)$item['qty'];
                } else {
                    $pStmt = $pdo->prepare("SELECT stock_quantity FROM variations WHERE id = ?");
                    $pStmt->execute([$item['id']]);
                    $var = $pStmt->fetch();
                    if ($var['stock_quantity'] < $item['qty']) {
                        throw new Exception("Not enough stock for variation ID: " . $item['id']);
                    }
                    $unitPrice = isset($item['price']) && $item['price'] !== '' ? (float)$item['price'] : 0;
                    $totalAmount += $unitPrice * (int)$item['qty'];
                }
            }
        }

        // Apply GST
        $gstRate = (float)($_POST['gst_rate'] ?? 0);
        $gstAmount = $totalAmount * ($gstRate / 100);
        $grandTotal = $totalAmount + $gstAmount;

        // Create Sale
        $company = !empty($_POST['company']) ? trim($_POST['company']) : 'N1 Solution';
        $customerAddress = trim($_POST['customer_address'] ?? '');
        $workLocation = trim($_POST['work_location'] ?? '');
        $sStmt = $pdo->prepare("INSERT INTO sales (customer_name, customer_phone, customer_address, work_location, total_amount, total_earnings, payment_status, payment_method, due_date, gst_rate, type, company) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Sale', ?)");
        $sStmt->execute([
            $_POST['customer_name'], 
            $_POST['customer_phone'] ?? '', 
            $customerAddress,
            $workLocation,
            $grandTotal,
            $_POST['total_earnings'] ?? 0,
            $_POST['payment_status'] ?? 'Paid', 
            $_POST['payment_method'] ?? 'Cash',
            $_POST['due_date'] ?: date('Y-m-d'),
            $_POST['gst_rate'] ?? 0,
            $company
        ]);
        $saleId = $pdo->lastInsertId();

        // Add Items
        $iStmt = $pdo->prepare("INSERT INTO sale_items (sale_id, variation_id, manual_product_name, manual_variation_name, quantity, unit_price) VALUES (?, ?, ?, ?, ?, ?)");
        $uStmt = $pdo->prepare("UPDATE variations SET stock_quantity = stock_quantity - ? WHERE id = ?");

        foreach ($_POST['items'] as $item) {
            if ($item['qty'] > 0) {
                if ($item['id'] === 'manual') {
                    $iStmt->execute([$saleId, null, $item['name'], $item['variation'], $item['qty'], $item['price']]);
                } else {
                    $price = isset($item['price']) && $item['price'] !== '' ? (float)$item['price'] : 0;
                    if ($price == 0) {
                        $pStmt = $pdo->prepare("SELECT price FROM variations WHERE id = ?");
                        $pStmt->execute([$item['id']]);
                        $price = $pStmt->fetchColumn();
                    }
                    
                    $iStmt->execute([$saleId, $item['id'], null, null, $item['qty'], $price]);
                    $uStmt->execute([$item['qty'], $item['id']]);
                }
            }
        }
        
        $pdo->commit();

        if (isset($_POST['send_whatsapp']) && !empty($_POST['customer_phone'])) {
            $phone = preg_replace('/[^0-9]/', '', $_POST['customer_phone']);
            if (strlen($phone) < 10) $phone = '91' . $phone; // Default to India country code if not provided
            
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
            $host = $_SERVER['HTTP_HOST'];
            $invoiceUrl = "$protocol://$host" . dirname($_SERVER['PHP_SELF']) . "/invoice.php?id=$saleId";

            $message = "Thank you for shopping with us \u{1F60A}\n";
            $message .= "Please find your invoice details below:\n\n";
            $message .= "*Order:* #INV-" . str_pad($saleId, 5, '0', STR_PAD_LEFT) . "\n";
            $message .= "*Amount:* \u{20B9}" . number_format($totalAmount, 2) . "\n";
            $message .= "*View Invoice:* " . $invoiceUrl . "\n\n";
            $message .= "If you are happy with our service, we would truly appreciate a \u{2B50}\u{2B50}\u{2B50}\u{2B50}\u{2B50} 5-star rating and your valuable feedback. Your support helps us grow and serve you even better.\n\n";
            $message .= "Thank you for choosing us \u{1F49C}";
            
            $waUrl = "https://wa.me/" . $phone . "?text=" . urlencode($message);
            echo "<script>window.open('$waUrl', '_blank'); window.location.href='invoice.php?id=$saleId';</script>";
            exit;
        }

        header("Location: invoice.php?id=" . $saleId);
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
                <h2 class="fw-bold mb-0"><i class="fas fa-file-invoice text-primary me-2"></i>New Invoice / Bill</h2>
                <a href="view_sales.php" class="btn btn-outline-light btn-sm">View Invoices</a>
            </div>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-danger bg-danger bg-opacity-10 border-danger border-opacity-25 text-danger"><?php echo $error; ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="row mb-4">
                    <div class="col-md-4">
                        <label class="form-label text-muted small uppercase fw-bold">Customer / Company Name</label>
                        <input type="text" name="customer_name" id="customer_name" list="customer_suggestions" class="form-control" required placeholder="Enter or select customer name" autocomplete="off">
                        <datalist id="customer_suggestions">
                            <?php foreach ($recentCustomers as $c): ?>
                                <option value="<?php echo htmlspecialchars($c['name']); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">Phone Number (WhatsApp)</label>
                        <input type="text" name="customer_phone" id="customer_phone" class="form-control" placeholder="e.g. 9876543210">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold"><i class="fas fa-building text-info me-1"></i> Invoice Company</label>
                        <select name="company" id="company" class="form-select border-info border-opacity-50">
                            <option value="N1 Solution">N1 Solution</option>
                            <option value="Hello IT">Hello IT</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small uppercase fw-bold"><i class="fas fa-map-marker-alt text-warning me-1"></i> Work Location</label>
                        <input type="text" name="work_location" class="form-control" placeholder="e.g. Kurnool">
                    </div>
                    <div class="col-md-12 mt-3">
                        <label class="form-label text-muted small uppercase fw-bold">Customer Address (Optional - will be shown on Invoice)</label>
                        <textarea name="customer_address" id="customer_address" class="form-control" rows="2" placeholder="e.g. PLOT NO D-7/5, SYSELEC HOUSE, Wagle Estate, Thane..."></textarea>
                    </div>
                </div>

                <div class="row mb-4">
                    <div class="col-md-2">
                        <label class="form-label text-muted small uppercase fw-bold">Payment Status</label>
                        <select name="payment_status" class="form-select">
                            <option value="Paid">Paid</option>
                            <option value="Pending">Pending / Credit</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">Payment Method</label>
                        <select name="payment_method" class="form-select">
                            <option value="Cash">Cash</option>
                            <option value="UPI">UPI / PhonePe / GPay</option>
                            <option value="Card">Credit/Debit Card</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small uppercase fw-bold">Due Date</label>
                        <input type="date" name="due_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label text-muted small uppercase fw-bold">Earnings (₹)</label>
                        <input type="number" step="0.01" name="total_earnings" class="form-control" placeholder="0.00">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small uppercase fw-bold">GST Rate</label>
                        <select name="gst_rate" id="gstRate" class="form-select border-primary border-opacity-50">
                            <option value="0">0% (None)</option>
                            <option value="5">5%</option>
                            <option value="12">12%</option>
                            <option value="18">18%</option>
                            <option value="28">28%</option>
                        </select>
                    </div>
                </div>

                <div class="form-check form-switch mb-5 p-3 rounded-4" style="background: linear-gradient(90deg, rgba(139, 92, 246, 0.1), rgba(0, 210, 255, 0.1)); border: 1px solid rgba(139, 92, 246, 0.2);">
                    <input class="form-check-input ms-0 me-3" type="checkbox" name="send_whatsapp" id="sendWhatsapp" checked style="width: 3rem; height: 1.5rem;">
                    <label class="form-check-label fw-bold text-light" for="sendWhatsapp" style="padding-top: 2px;">
                        <i class="fab fa-whatsapp me-1 text-success"></i> Send Professional WhatsApp Invoice
                    </label>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0">Items to Purchase</h5>
                    <button type="button" id="add-item" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-plus me-1"></i> Add Item
                    </button>
                </div>

                <div id="items-container">
                    <div class="item-row mb-3 p-3 border border-secondary border-opacity-10 rounded-3 bg-dark bg-opacity-25">
                        <div class="row g-3 align-items-start">
                            <div class="col-md-4">
                                <label class="form-label small text-muted">Product Variation</label>
                                <select name="items[0][id]" class="form-select item-select" required>
                                    <option value="">Choose product...</option>
                                    <option value="manual" class="text-primary fw-bold">+ Add Manual Product Entry</option>
                                    <?php foreach ($availableVariations as $av): ?>
                                        <option value="<?php echo $av['id']; ?>" data-price="<?php echo $av['price']; ?>" data-stock="<?php echo $av['stock_quantity']; ?>">
                                            <?php echo htmlspecialchars($av['name'] . ' - ' . $av['variation_name']); ?> 
                                            (₹<?php echo number_format($av['price'], 2); ?> | Stock: <?php echo $av['stock_quantity']; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small text-muted">Selling Rate (₹)</label>
                                <input type="number" step="0.01" name="items[0][price]" class="form-control item-price" placeholder="Rate">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small text-muted">Quantity</label>
                                <input type="number" name="items[0][qty]" class="form-control item-qty" value="1" min="1" required>
                            </div>
                            <div class="col-md-3 manual-fields d-none">
                                <div class="row g-2">
                                    <div class="col-12">
                                        <label class="form-label small text-muted">Prod Name</label>
                                        <input type="text" name="items[0][name]" class="form-control form-control-sm" placeholder="Name">
                                    </div>
                                    <div class="col-12 mt-2">
                                        <input type="text" name="items[0][variation]" class="form-control form-control-sm" placeholder="Variation (Optional)">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-1 text-end pt-4">
                                <button type="button" class="btn btn-outline-danger w-100 remove-item"><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 p-4 mb-4 mt-4" style="background: linear-gradient(135deg, rgba(0, 210, 255, 0.05), rgba(58, 123, 213, 0.05)); border: 1px solid rgba(0, 210, 255, 0.1) !important;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="d-flex align-items-center gap-3 mb-1">
                                <div class="text-muted small">Subtotal: <span id="subtotal-amount" class="fw-bold text-light">₹0.00</span></div>
                                <div class="text-muted small">GST: <span id="gst-amount" class="fw-bold text-warning">₹0.00</span></div>
                            </div>
                            <div class="text-muted small text-uppercase fw-bold">Grand Total</div>
                            <h2 class="mb-0 text-primary fw-bold" id="grand-total">₹0.00</h2>
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-file-invoice me-2"></i> Generate Invoice
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let itemCount = 1;
const addBtn = document.getElementById('add-item');
const container = document.getElementById('items-container');

addBtn.addEventListener('click', function() {
    const newRow = document.createElement('div');
    newRow.className = 'item-row mb-3 p-3 border border-secondary border-opacity-10 rounded-3 bg-dark bg-opacity-25 animate-fade-in';
    newRow.innerHTML = `
        <div class="row g-3 align-items-start">
            <div class="col-md-4">
                <label class="form-label small text-muted">Product Variation</label>
                <select name="items[${itemCount}][id]" class="form-select item-select" required>
                    <option value="">Choose product...</option>
                    <option value="manual" class="text-primary fw-bold">+ Add Manual Product Entry</option>
                    <?php foreach ($availableVariations as $av): ?>
                        <option value="<?php echo $av['id']; ?>" data-price="<?php echo $av['price']; ?>" data-stock="<?php echo $av['stock_quantity']; ?>">
                            <?php echo htmlspecialchars($av['name'] . ' - ' . $av['variation_name']); ?> 
                            (₹<?php echo number_format($av['price'], 2); ?> | Stock: <?php echo $av['stock_quantity']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted">Selling Rate (₹)</label>
                <input type="number" step="0.01" name="items[${itemCount}][price]" class="form-control item-price" placeholder="Rate">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted">Quantity</label>
                <input type="number" name="items[${itemCount}][qty]" class="form-control item-qty" value="1" min="1" required>
            </div>
            <div class="col-md-3 manual-fields d-none">
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label small text-muted">Prod Name</label>
                        <input type="text" name="items[${itemCount}][name]" class="form-control form-control-sm" placeholder="Name">
                    </div>
                    <div class="col-12 mt-2">
                        <input type="text" name="items[${itemCount}][variation]" class="form-control form-control-sm" placeholder="Variation (Optional)">
                    </div>
                </div>
            </div>
            <div class="col-md-1 text-end pt-4">
                <button type="button" class="btn btn-outline-danger w-100 remove-item"><i class="fas fa-trash"></i></button>
            </div>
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
            alert('You must have at least one item in the sale.');
            row.querySelectorAll('input:not([type="checkbox"])').forEach(input => input.value = '');
            updateTotal();
        }
    }
});

document.addEventListener('input', updateTotal);
document.getElementById('gstRate').addEventListener('change', updateTotal);

function updateTotal() {
    let subtotal = 0;
    document.querySelectorAll('.item-row').forEach(row => {
        const select = row.querySelector('.item-select');
        const qtyInput = row.querySelector('.item-qty');
        const priceInput = row.querySelector('.item-price');
        const option = select.options[select.selectedIndex];
        
        const qty = parseInt(qtyInput ? qtyInput.value : 0) || 0;
        let price = parseFloat(priceInput ? priceInput.value : 0) || 0;

        if (price === 0 && option && option.dataset.price) {
            price = parseFloat(option.dataset.price);
        }

        subtotal += price * qty;
    });
    
    const gstRate = parseFloat(document.getElementById('gstRate').value) || 0;
    const gstAmount = subtotal * (gstRate / 100);
    const grandTotal = subtotal + gstAmount;

    document.getElementById('subtotal-amount').textContent = '₹' + subtotal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('gst-amount').textContent = '₹' + gstAmount.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('grand-total').textContent = '₹' + grandTotal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

// Auto-fill customer details from past invoices when selected or typed
const customerDirectory = <?php echo json_encode(array_values($recentCustomers)); ?>;
const custNameInput = document.getElementById('customer_name');
const custPhoneInput = document.getElementById('customer_phone');
const custAddressInput = document.getElementById('customer_address');
const companySelect = document.getElementById('company');

function checkCustomerAutoFill() {
    const val = custNameInput.value.trim().toLowerCase();
    if (!val) return;
    const found = customerDirectory.find(c => c.name.toLowerCase() === val);
    if (found) {
        if (found.phone && (!custPhoneInput.value || custPhoneInput.dataset.autofilled === '1')) {
            custPhoneInput.value = found.phone;
            custPhoneInput.dataset.autofilled = '1';
        }
        if (found.address && (!custAddressInput.value || custAddressInput.dataset.autofilled === '1')) {
            custAddressInput.value = found.address;
            custAddressInput.dataset.autofilled = '1';
        }
        if (found.company && companySelect) {
            companySelect.value = found.company;
        }
    }
}

custNameInput.addEventListener('input', checkCustomerAutoFill);
custNameInput.addEventListener('change', checkCustomerAutoFill);

// If user manually edits phone or address, don't overwrite on subsequent edits
custPhoneInput.addEventListener('input', () => { custPhoneInput.dataset.autofilled = '0'; });
custAddressInput.addEventListener('input', () => { custAddressInput.dataset.autofilled = '0'; });
</script>

<?php include 'includes/footer.php'; ?>
