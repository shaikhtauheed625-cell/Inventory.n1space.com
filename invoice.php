<?php
require_once 'db.php';
header('Content-Type: text/html; charset=utf-8');

if (!isset($_GET['id'])) {
    die("Invoice ID not specified.");
}

$saleId = $_GET['id'];

// Fetch Sale Info
$sStmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
$sStmt->execute([$saleId]);
$sale = $sStmt->fetch();

if (!$sale) {
    die("Sale not found.");
}

// Fetch Items
$iStmt = $pdo->prepare("SELECT si.*, 
                               COALESCE(p.name, si.manual_product_name) as product_name, 
                               COALESCE(v.variation_name, si.manual_variation_name) as variation_name 
                        FROM sale_items si 
                        LEFT JOIN variations v ON si.variation_id = v.id 
                        LEFT JOIN products p ON v.product_id = p.id 
                        WHERE si.sale_id = ?");
$iStmt->execute([$saleId]);
$items = $iStmt->fetchAll();

// Fetch Settings
$settings = [];
try {
    $setStmt = $pdo->query("SELECT * FROM settings");
    while ($row = $setStmt->fetch()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (Exception $e) {
}

// Company profiles & resolution
$selectedCompany = $_GET['company'] ?? ($sale['company'] ?? 'N1 Solution');
if ($selectedCompany !== 'Hello IT') {
    $selectedCompany = 'N1 Solution';
}

// Determine financial year for invoice numbering: format HI/26-27/number
$saleTimestamp = strtotime($sale['sale_date']);
$saleMonth = (int) date('n', $saleTimestamp);
$saleYear = (int) date('Y', $saleTimestamp);
if ($saleMonth >= 4) {
    $fyStart = substr($saleYear, -2);
    $fyEnd = substr($saleYear + 1, -2);
} else {
    $fyStart = substr($saleYear - 1, -2);
    $fyEnd = substr($saleYear, -2);
}
$fyString = $fyStart . '-' . $fyEnd;
$formattedHelloItInvoiceNum = "HI/{$fyString}/" . $sale['id'];

$companies = [
    'N1 Solution' => [
        'name' => $settings['n1_name'] ?? 'N1 SOLUTION',
        'tagline' => $settings['n1_tagline'] ?? 'Premium Inventory Solutions',
        'top_tagline' => $settings['n1_top_tagline'] ?? 'Delivering Quality, Building Trust.',
        'icon' => 'fas fa-cube',
        'address_name' => $settings['n1_display_name'] ?? 'N1 Solution',
        'address_line' => $settings['n1_address'] ?? "Sandhurst Road, In front J.J. Hospital Gate No. 9<br>Mumbai, Maharashtra, Pincode 400003",
        'phone' => $settings['n1_phone'] ?? '+91 96162 73393',
        'email' => $settings['n1_email'] ?? 'support@n1shopping.com',
        'website' => $settings['n1_website'] ?? 'www.n1shopping.com',
        'bank_name' => $settings['n1_bank_name'] ?? 'HDFC Bank',
        'ac_name' => $settings['n1_ac_name'] ?? 'N1 Solution',
        'ac_no' => $settings['n1_ac_no'] ?? '1234 5678 9012 34',
        'ifsc' => $settings['n1_ifsc'] ?? 'HDFC0001234',
        'inv_number' => ($sale['type'] === 'Quotation' ? 'QT' : 'INV') . '-' . date('Y', $saleTimestamp) . '-' . str_pad($sale['id'], 3, '0', STR_PAD_LEFT),
    ],
    'Hello IT' => [
        'name' => $settings['hello_name'] ?? 'HELLOIT',
        'tagline' => $settings['hello_tagline'] ?? 'IT Solutions Under A Roof',
        'top_tagline' => $settings['hello_top_tagline'] ?? '',
        'icon' => 'fas fa-mountain',
        'address_name' => $settings['hello_display_name'] ?? 'Hello IT',
        'address_line' => $settings['hello_address'] ?? "Jabalpur, MP",
        'phone' => $settings['hello_phone'] ?? '+919399285780',
        'email' => $settings['hello_email'] ?? 'support@helloit.com',
        'website' => $settings['hello_website'] ?? '',
        'bank_name' => $settings['hello_bank_name'] ?? 'IndusInd Bank',
        'ac_name' => $settings['hello_ac_name'] ?? 'Hello IT',
        'ac_no' => $settings['hello_ac_no'] ?? '100124333272',
        'ifsc' => $settings['hello_ifsc'] ?? 'INDB0000001',
        'inv_number' => $formattedHelloItInvoiceNum,
    ]
];

$comp = $companies[$selectedCompany];
include 'includes/header.php';
?>
<script>
document.title = <?php
$docWord = ($sale['type'] === 'Quotation') ? 'Quotation' : 'Invoice';
$billDateStr = date('d-m-Y', strtotime($sale['sale_date']));
$locStr = trim($sale['work_location'] ?? '');
$pdfTitle = trim("$docWord to " . trim($sale['customer_name']) . " $billDateStr" . ($locStr !== '' ? " $locStr" : ''));
echo json_encode($pdfTitle);
?>;
</script>

<link rel="stylesheet" href="assets/css/invoice.css?v=<?php echo time(); ?>">

<div class="invoice-page-body">
    <!-- Header Actions -->
    <div class="invoice-actions d-print-none flex-wrap align-items-center justify-content-between gap-3">
        <a href="<?php echo $sale['type'] === 'Quotation' ? 'quotations.php' : 'view_sales.php'; ?>"
            class="btn btn-dark px-4 shadow-sm">
            <i class="fas fa-arrow-left me-2"></i>
            <?php echo $sale['type'] === 'Quotation' ? 'Back to Quotations' : 'Back to Sales'; ?>
        </a>

        <!-- Multi-Company Live Switcher -->
        <div
            class="d-flex align-items-center bg-dark p-1 rounded-pill border border-secondary border-opacity-50 shadow-sm px-2 gap-1">
            <span class="text-muted small fw-bold px-2 text-uppercase" style="font-size: 11px;">Company:</span>
            <a href="?id=<?php echo $saleId; ?>&company=N1+Solution"
                class="btn btn-sm rounded-pill px-3 <?php echo $selectedCompany === 'N1 Solution' ? 'btn-primary fw-bold' : 'btn-outline-secondary border-0 text-white'; ?>">
                <i class="fas fa-cube me-1"></i> N1 Solution
            </a>
            <a href="?id=<?php echo $saleId; ?>&company=Hello+IT"
                class="btn btn-sm rounded-pill px-3 <?php echo $selectedCompany === 'Hello IT' ? 'btn-info text-dark fw-bold' : 'btn-outline-secondary border-0 text-white'; ?>">
                <i class="fas fa-laptop-code me-1"></i> Hello IT
            </a>
        </div>

        <?php if ($selectedCompany === 'Hello IT'): ?>
            <!-- Bank Account Switcher -->
            <div
                class="d-flex align-items-center bg-dark p-1 rounded-pill border border-secondary border-opacity-50 shadow-sm px-3 gap-2">
                <span class="text-muted small fw-bold text-uppercase" style="font-size: 11px;"><i
                        class="fas fa-university me-1 text-warning"></i>Bank:</span>
                <select id="bankSwitcher" class="form-select form-select-sm bg-dark text-white border-0 py-0 ps-1 pe-4"
                    style="font-size: 12px; width: auto; box-shadow: none;">
                    <option value="default" data-bank="<?php echo htmlspecialchars($comp['bank_name']); ?>"
                        data-ac="<?php echo htmlspecialchars($comp['ac_no']); ?>"
                        data-ifsc="<?php echo htmlspecialchars($comp['ifsc']); ?>">
                        <?php echo htmlspecialchars($comp['bank_name']); ?> (Default)
                    </option>
                    <option value="indusind" data-bank="IndusInd Bank" data-ac="100124333272" data-ifsc="INDB0000001">
                        IndusInd Bank (100124333272)</option>
                    <option value="sbi" data-bank="State Bank Of India" data-ac="42145829178" data-ifsc="SBIN0005348">State
                        Bank Of India (42145829178)</option>
                    <option value="hdfc" data-bank="HDFC Bank" data-ac="1234 5678 9012 34" data-ifsc="HDFC0001234">HDFC Bank
                    </option>
                </select>
            </div>
        <?php endif; ?>

        <div class="d-flex gap-3">
            <?php if (!empty($sale['customer_phone'])):
                $phone = preg_replace('/[^0-9]/', '', $sale['customer_phone']);
                if (strlen($phone) < 10)
                    $phone = '91' . $phone;

                $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
                $host = $_SERVER['HTTP_HOST'];
                $invoiceUrl = "$protocol://$host" . dirname($_SERVER['PHP_SELF']) . "/invoice.php?id=" . $sale['id'] . "&company=" . urlencode($selectedCompany);

                if ($sale['type'] === 'Quotation') {
                    $message = "Hello \u{1F60A}\n";
                    $message .= "Please find your quotation from *" . $comp['address_name'] . "* below:\n\n";
                    $message .= "*Quotation:* #" . $comp['inv_number'] . "\n";
                    $message .= "*Amount:* \u{20B9}" . number_format($sale['total_amount'], 2) . "\n";
                    $message .= "*View Quotation:* " . $invoiceUrl . "\n\n";
                    $message .= "Please let us know if you would like to proceed.\n";
                    $message .= "Thank you! \u{1F49C}";
                } else {
                    $message = "Thank you for choosing *" . $comp['address_name'] . "* \u{1F60A}\n";
                    $message .= "Please find your invoice details below:\n\n";
                    $message .= "*Invoice:* #" . $comp['inv_number'] . "\n";
                    $message .= "*Amount:* \u{20B9}" . number_format($sale['total_amount'], 2) . "\n";
                    $message .= "*View Invoice:* " . $invoiceUrl . "\n\n";
                    $message .= "If you are happy with our service, we would truly appreciate a \u{2B50}\u{2B50}\u{2B50}\u{2B50}\u{2B50} 5-star rating and your valuable feedback. Your support helps us grow and serve you even better.\n\n";
                    $message .= "Thank you for choosing us \u{1F49C}";
                }

                $waUrl = "https://wa.me/" . $phone . "?text=" . urlencode($message);
                ?>
                <a href="<?php echo $waUrl; ?>" target="_blank" class="btn btn-success px-4 shadow-sm">
                    <i class="fab fa-whatsapp me-2"></i> Send via WhatsApp
                </a>
            <?php endif; ?>
            <a href="edit_sale.php?id=<?php echo $sale['id']; ?>" class="btn btn-warning px-4 shadow-sm fw-bold">
                <i class="fas fa-edit me-2"></i> Edit
            </a>
            <button onclick="window.print()" class="btn btn-primary px-4 shadow-sm">
                <i class="fas fa-print me-2"></i> Print / PDF
            </button>
        </div>
    </div>

    <?php if ($selectedCompany === 'Hello IT'): ?>
        <!-- ════════════════ HELLO IT TEMPLATE (EXACT DESIGN MATCH) ════════════════ -->
        <div class="invoice-a4-container helloit-mode" style="background: #ffffff; position: relative;">

            <!-- Header Dark Blue Top Bar -->
            <div class="hit-top-bar">
                <div class="hit-logo-wrap">
                    <!-- Hello IT SVG Mountain Logo -->
                    <svg class="hit-logo-icon" viewBox="0 0 160 100" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M55 10L105 85H82L55 42L28 85H5L55 10Z" fill="#E2A84B" />
                        <path d="M105 10L155 85H132L105 42L78 85H55L105 10Z" fill="#F8FAFC" />
                        <path d="M40 70L55 92L70 70H40Z" fill="#E2A84B" />
                        <path d="M90 70L105 92L120 70H90Z" fill="#F8FAFC" />
                    </svg>
                    <div class="hit-logo-text">
                        <span class="hit-brand-title">HELLOIT</span>
                        <span class="hit-brand-sub">IT Solutions Under A Roof</span>
                    </div>
                </div>
                <div>
                    <span
                        class="hit-header-right-title"><?php echo $sale['type'] === 'Quotation' ? 'QUOTATION' : 'INVOICE'; ?></span>
                </div>
            </div>

            <!-- Info Section (Invoice To & Total Due / Date / Invoice Number) -->
            <div class="hit-info-section">
                <div class="hit-inv-to-card">
                    <div class="hit-inv-to-label">INVOICE TO :</div>
                    <div class="hit-cust-name"><?php echo htmlspecialchars($sale['customer_name']); ?></div>
                    <div class="hit-cust-address">
                        <?php if (!empty($sale['customer_address'])): ?>
                            <?php echo nl2br(htmlspecialchars($sale['customer_address'])); ?>
                        <?php elseif (!empty($sale['customer_phone'])): ?>
                            Phone: <?php echo htmlspecialchars($sale['customer_phone']); ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hit-info-right">
                    <div class="hit-total-due-label">INVOICE DETAILS</div>
                    <div class="hit-dash-divider" style="margin-top: 6px;"></div>
                    <div class="hit-inv-num-block" style="margin-top: 4px; margin-bottom: 6px;">
                        <strong>Invoice No :</strong> <?php echo $formattedHelloItInvoiceNum; ?>
                    </div>
                    <div class="hit-date-block">
                        <strong>Date :</strong> <?php echo date('d/m/Y', strtotime($sale['sale_date'])); ?>
                    </div>
                </div>
            </div>

            <!-- Table & Summary Section -->
            <div class="hit-table-wrap">
                <table class="hit-table">
                    <thead>
                        <tr>
                            <th style="width: 50%; text-align: left;">ITEMS/SERVICES</th>
                            <th style="width: 15%; text-align: center;">QTY</th>
                            <th style="width: 17%; text-align: center;">PRICE</th>
                            <th style="width: 18%; text-align: center;">TOTAL</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                    <?php if (!empty($item['variation_name'])): ?>
                                        <br><small
                                            class="text-muted"><?php echo htmlspecialchars($item['variation_name']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;"><?php echo $item['quantity']; ?></td>
                                <td style="text-align: center;">₹<?php echo number_format($item['unit_price'], 2); ?></td>
                                <td style="text-align: center; font-weight: 600;">
                                    ₹<?php echo number_format($item['quantity'] * $item['unit_price'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-top: 15px;">
                    <!-- Payment Method details -->
                    <div class="hit-payment-box" style="flex: 1; max-width: 55%;">
                        <div class="hit-pay-label">Payment Method :</div>
                        <div class="hit-pay-row"><strong>Bank Name :</strong>
                            <span id="inv-bank-name" contenteditable="true"
                                title="Click to edit"><?php echo htmlspecialchars($comp['bank_name']); ?></span>
                        </div>
                        <div class="hit-pay-row"><strong>Bank Account :</strong>
                            <span id="inv-bank-ac" contenteditable="true"
                                title="Click to edit"><?php echo htmlspecialchars($comp['ac_no']); ?></span>
                        </div>
                        <div class="hit-pay-row"><strong>IFSC Code :</strong>
                            <span id="inv-bank-ifsc" contenteditable="true"
                                title="Click to edit"><?php echo htmlspecialchars($comp['ifsc']); ?></span>
                        </div>
                    </div>

                    <!-- Sub-total and Total Box -->
                    <div style="width: 45%; max-width: 320px;">
                        <?php
                        $gstRate = isset($sale['gst_rate']) ? (float) $sale['gst_rate'] : 0;
                        $subtotal = $sale['total_amount'] / (1 + ($gstRate / 100));
                        $gstAmount = $sale['total_amount'] - $subtotal;
                        ?>
                        <table class="hit-summary-table">
                            <tr>
                                <td style="text-align: right; width: 50%;">Sub-total :</td>
                                <td style="text-align: right; font-weight: 600;">₹<?php echo number_format($subtotal, 2); ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="text-align: right;">Tax
                                    (<?php echo rtrim(rtrim(number_format($gstRate, 2), '0'), '.'); ?>%) :</td>
                                <td style="text-align: right; font-weight: 600;">
                                    <?php echo $gstAmount > 0 ? '₹' . number_format($gstAmount, 2) : '-'; ?>
                                </td>
                            </tr>
                            <tr class="hit-summary-total-row">
                                <td style="text-align: right; font-weight: 800;">Total :</td>
                                <td style="text-align: right; font-weight: 800;">
                                    ₹<?php echo number_format($sale['total_amount'], 2); ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Footer Wave Curved Background -->
            <div class="hit-footer-curves">
                <svg viewBox="0 0 800 200" preserveAspectRatio="none" style="width: 100%; height: 100%;">
                    <path d="M0,50 C240,110 440,140 800,20 L800,200 L0,200 Z" fill="#E2A84B" />
                    <path d="M0,65 C280,120 480,145 800,45 L800,200 L0,200 Z" fill="#F5CF7B" />
                    <path d="M0,80 C270,135 480,145 800,70 L800,200 L0,200 Z" fill="#0E2038" />
                </svg>
            </div>

            <!-- Contact details & Auto Generated Note over footer navy area -->
            <div class="hit-footer-content">
                <div class="hit-footer-contacts">
                    <div class="hit-footer-item">
                        <span class="hit-footer-icon-circle">
                            <!-- Crisp inline phone SVG -->
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="#0E2038">
                                <path
                                    d="M6.62 10.79a15.053 15.053 0 006.59 6.59l2.2-2.2a1 1 0 011.02-.24c1.12.37 2.33.57 3.57.57a1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.25 1.02l-2.2 2.2z" />
                            </svg>
                        </span>
                        <span><?php echo htmlspecialchars($comp['phone']); ?></span>
                    </div>
                    <div class="hit-footer-item">
                        <span class="hit-footer-icon-circle">
                            <!-- Crisp inline location pin SVG -->
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="#0E2038">
                                <path
                                    d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 110-5 2.5 2.5 0 010 5z" />
                            </svg>
                        </span>
                        <span><?php echo htmlspecialchars($comp['address_line']); ?></span>
                    </div>
                </div>

                <!-- Auto Generated Note -->
                <div class="hit-auto-gen-note">
                    * This is a computer generated invoice and does not require a signature.
                </div>
            </div>

        </div>

    <?php else: ?>
        <!-- ════════════════ N1 SOLUTION ORIGINAL TEMPLATE ════════════════ -->
        <!-- A4 Paper Container -->
        <div class="invoice-a4-container">

            <div class="tagline-top">
                <?php echo htmlspecialchars($comp['top_tagline']); ?>
            </div>

            <div class="invoice-header-container">
                <div class="invoice-header-bg-accent"></div>
                <div class="invoice-header-shape">
                    <div class="invoice-header-content">
                        <div class="header-left">
                            <i class="<?php echo htmlspecialchars($comp['icon']); ?> company-logo"></i>
                            <div>
                                <h1 class="company-name"><?php echo htmlspecialchars($comp['name']); ?></h1>
                                <p class="company-tagline"><?php echo htmlspecialchars($comp['tagline']); ?></p>
                            </div>
                        </div>
                        <div class="header-right">
                            <h2 class="doc-title"><?php echo $sale['type'] === 'Quotation' ? 'QUOTATION' : 'INVOICE'; ?>
                            </h2>
                            <p class="doc-meta">
                                <strong><?php echo $sale['type'] === 'Quotation' ? 'Quotation' : 'Invoice'; ?> #:</strong>
                                <?php echo htmlspecialchars($comp['inv_number']); ?>
                            </p>
                            <p class="doc-meta">
                                <strong>Date:</strong> <?php echo date('d M Y', strtotime($sale['sale_date'])); ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="address-section">
                <div class="address-block">
                    <div class="address-title"><?php echo $sale['type'] === 'Quotation' ? 'FROM' : 'BILL FROM'; ?></div>
                    <h4><?php echo htmlspecialchars($comp['address_name']); ?></h4>
                    <p><?php echo $comp['address_line']; ?></p>
                    <p><i class="fas fa-phone-alt"></i> <?php echo htmlspecialchars($comp['phone']); ?></p>
                    <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($comp['email']); ?></p>
                    <p><i class="fas fa-globe"></i> <?php echo htmlspecialchars($comp['website']); ?></p>
                </div>

                <div class="address-block">
                    <div class="address-title"><?php echo $sale['type'] === 'Quotation' ? 'TO' : 'BILL TO'; ?></div>
                    <h4><?php echo htmlspecialchars($sale['customer_name']); ?></h4>
                    <p>
                        <?php if (!empty($sale['customer_address'])): ?>
                            <?php echo nl2br(htmlspecialchars($sale['customer_address'])); ?>
                        <?php endif; ?>
                    </p>
                    <?php if (!empty($sale['customer_phone'])): ?>
                        <p><i class="fas fa-phone-alt"></i> <?php echo htmlspecialchars($sale['customer_phone']); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-section">
                <table class="invoice-items-table">
                    <thead>
                        <tr>
                            <th style="width: 50%;">ITEM DESCRIPTION</th>
                            <th style="width: 15%;">QTY</th>
                            <th style="width: 20%;">UNIT PRICE</th>
                            <th style="width: 15%;"><?php echo $sale['type'] === 'Quotation' ? 'TOTAL' : 'AMOUNT'; ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <?php echo htmlspecialchars($item['product_name']); ?>
                                    <?php if (!empty($item['variation_name'])): ?>
                                        <br><small
                                            class="text-muted"><?php echo htmlspecialchars($item['variation_name']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $item['quantity']; ?></td>
                                <td>₹ <?php echo number_format($item['unit_price'], 2); ?></td>
                                <td>₹ <?php echo number_format($item['quantity'] * $item['unit_price'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="totals-section" style="position: relative;">
                <?php
                $gstRate = isset($sale['gst_rate']) ? (float) $sale['gst_rate'] : 0;
                // Calculate subtotal and GST amount backward from the grand total
                $subtotal = $sale['total_amount'] / (1 + ($gstRate / 100));
                $gstAmount = $sale['total_amount'] - $subtotal;
                ?>
                <table class="totals-table">
                    <tr>
                        <td>SUBTOTAL</td>
                        <td>₹ <?php echo number_format($subtotal, 2); ?></td>
                    </tr>
                    <tr>
                        <td>GST (<?php echo rtrim(rtrim(number_format($gstRate, 2), '0'), '.'); ?>%)</td>
                        <td>₹ <?php echo number_format($gstAmount, 2); ?></td>
                    </tr>
                    <tr class="total-due">
                        <td>TOTAL DUE</td>
                        <td>₹ <?php echo number_format($sale['total_amount'], 2); ?></td>
                    </tr>
                </table>
            </div>

            <div class="footer-sections">
                <?php
                $terms_key = $sale['type'] === 'Quotation' ? 'quotation_terms' : 'invoice_terms';
                $terms = isset($settings[$terms_key]) && trim($settings[$terms_key]) !== '' ? explode("\n", trim($settings[$terms_key])) : [];
                if (!empty($terms)):
                    ?>
                    <div class="footer-block">
                        <div class="footer-title">TERMS & CONDITIONS</div>
                        <ul>
                            <?php
                            foreach ($terms as $term) {
                                if (trim($term))
                                    echo "<li>" . htmlspecialchars(trim($term)) . "</li>";
                            }
                            ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="footer-block">
                    <?php if ($sale['type'] === 'Quotation'): ?>
                        <?php
                        $notes = isset($settings['quotation_notes']) ? explode("\n", trim($settings['quotation_notes'])) : [];
                        if (!empty($notes) && trim(implode("", $notes)) !== ''):
                            ?>
                            <div class="footer-title">NOTES</div>
                            <?php
                            foreach ($notes as $note) {
                                if (trim($note))
                                    echo "<p>" . htmlspecialchars(trim($note)) . "</p>";
                            }
                        endif;
                        ?>
                    <?php else: ?>
                        <div class="footer-title">PAYMENT OPTIONS</div>
                        <div style="font-size: 9pt; margin-bottom: 12px; line-height: 1.6;">
                            <div><strong>Payment Method:</strong>
                                <?php echo htmlspecialchars($sale['payment_method'] ?? 'Cash'); ?></div>
                            <div style="color: #64748b; font-size: 8.5pt; margin-top: 3px;">
                                Accepted: <span style="color: #0b1a2e; font-weight: 600;">Cash</span> | <span
                                    style="color: #0b1a2e; font-weight: 600;">UPI (GPay / PhonePe / Paytm)</span> | <span
                                    style="color: #0b1a2e; font-weight: 600;">Bank Transfer (NEFT/IMPS)</span>
                            </div>
                        </div>
                        <div class="thank-you-title">THANK YOU!</div>
                        <?php
                        $default_notes = ["We appreciate your business."];
                        if ($sale['payment_status'] !== 'Paid') {
                            $default_notes[] = "Payment is due within 7 days from the invoice date.";
                        }
                        $inv_notes = isset($settings['invoice_notes']) && trim($settings['invoice_notes']) !== '' ? explode("\n", trim($settings['invoice_notes'])) : $default_notes;
                        foreach ($inv_notes as $note) {
                            if (trim($note))
                                echo "<p style=\"margin-bottom: 2px;\">" . htmlspecialchars(trim($note)) . "</p>";
                        }
                        ?>
                    <?php endif; ?>
                </div>
            </div>

            <div style="position: absolute; bottom: 50px; left: 0; width: 100%; text-align: center;">
                <p class="text-muted small mb-0" style="font-size: 8.5pt; font-style: italic;">This is a computer generated
                    document. No signature is required.</p>
            </div>

            <div class="invoice-bottom-bar"></div>
        </div>
    <?php endif; ?>
</div>

<?php if ($selectedCompany === 'Hello IT'): ?>
    <script>
        document.getElementById('bankSwitcher')?.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt) {
                document.getElementById('inv-bank-name').textContent = opt.dataset.bank || '';
                document.getElementById('inv-bank-ac').textContent = opt.dataset.ac || '';
                document.getElementById('inv-bank-ifsc').textContent = opt.dataset.ifsc || '';
            }
        });
    </script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>