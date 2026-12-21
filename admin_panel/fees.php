<?php include("../assets/noSessionRedirect.php"); ?>
<?php include("./verifyRoleRedirect.php"); ?>
<?php
// Fees: the term fee per class, the payments the school collects by hand and
// the receipt printed for each payment. Amounts are in the school's currency.
include_once('../assets/fees.php');

function fee_h($value)
{
    return htmlspecialchars((string) $value);
}

$school = b44_school();
$term = $school['current_term'] !== '' ? $school['current_term'] : 'First Term';
$year = $school['academic_year'] !== '' ? $school['academic_year'] : date('Y');
$currency = $school['currency'] !== '' ? $school['currency'] : 'LRD';

$classes = fee_class_options();
$sections = fee_sections();
$methods = fee_methods();

$notice = '';
$error = '';
$receipt = null;

$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$class = strtolower(trim(isset($source['class']) ? (string) $source['class'] : ''));
if (!isset($classes[$class])) {
    $class = '12c';
}
$section = strtoupper(trim(isset($source['section']) ? (string) $source['section'] : ''));
if (!in_array($section, $sections, true)) {
    $section = $sections[0];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'save_fee') {
        $feeClass = strtolower(trim(isset($_POST['fee_class']) ? (string) $_POST['fee_class'] : ''));
        $amount = round((float) (isset($_POST['fee_amount']) ? $_POST['fee_amount'] : 0), 2);

        if (!isset($classes[$feeClass])) {
            $error = 'Choose the class this fee belongs to.';
        } elseif ($amount < 0) {
            $error = 'The class fee cannot be negative.';
        } elseif (fee_structure_save($conn, $feeClass, $term, $year, $amount)) {
            $notice = 'Saved ' . b44_money($amount) . ' as the ' . $term . ' fee for ' . fee_class_label($feeClass) . '.';
        } else {
            $error = 'We could not save that class fee. Please try again.';
        }
    } elseif ($action === 'record_payment') {
        $result = fee_record_payment($conn, [
            'student_id' => isset($_POST['student_id']) ? $_POST['student_id'] : '',
            'amount' => isset($_POST['amount']) ? $_POST['amount'] : 0,
            'method' => isset($_POST['method']) ? $_POST['method'] : 'cash',
            'term' => $term,
            'academic_year' => $year,
            'paid_on' => isset($_POST['paid_on']) ? $_POST['paid_on'] : date('Y-m-d'),
            'note' => isset($_POST['note']) ? $_POST['note'] : '',
            'recorded_by' => isset($_SESSION['uid']) ? $_SESSION['uid'] : '',
        ]);

        if (!empty($result['ok'])) {
            $notice = 'Payment saved. Receipt ' . $result['receipt_no'] . ' is ready to print.';
            $receipt = $result;
        } else {
            $error = isset($result['error']) ? $result['error'] : 'We could not save the payment.';
        }
    }
}

$students = fee_class_students($conn, $class, $section);
$classFee = fee_structure_amount($conn, $class, $term, $year);
$paidMap = fee_term_paid_map($conn, $class, $section, $term, $year);
$structure = fee_structure_list($conn, $term, $year);
$recent = fee_recent_payments($conn, '', 20);
?>

<?php include('partials/_header.php') ?>

<!-- Sidebar -->
<?php include('partials/_sidebar.php') ?>
<input type="hidden" value="15" id="checkFileName">
<!-- End of Sidebar -->

<!-- Main Content -->
<div class="content">
    <!-- Navbar -->
    <?php include("partials/_navbar.php"); ?>
    <!-- End of Navbar -->

    <main>
        <div class="header">
            <div class="left">
                <h1>Fees</h1>
                <ul class="breadcrumb">
                    <li><a href="#"></a></li>
                </ul>
            </div>
        </div>

        <div class="bottom-data">
            <div class="orders">

                <?php if ($notice !== ''): ?>
                    <div class="alert alert-success">
                        <?php echo fee_h($notice); ?>
                        <?php if ($receipt !== null): ?>
                            <a class="btn btn-sm btn-dark ms-2"
                                href="receipt.php?id=<?php echo urlencode($receipt['id']); ?>">Print receipt</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?php echo fee_h($error); ?></div>
                <?php endif; ?>

                <!-- Record a payment -->
                <div class="attendenceTable" style="display: block;">
                    <div class="header">
                        <i class='bx bx-wallet'></i>
                        <h3>Record a payment</h3>
                    </div>
                    <hr>
                    <p class="container small text-muted">
                        <?php echo fee_h($term . ' ' . $year); ?>
                        &middot; Class fee: <strong><?php echo fee_h(b44_money($classFee)); ?></strong>
                        &middot; School currency: <strong><?php echo fee_h($currency); ?></strong>
                    </p>

                    <form method="get" action="fees.php" class="container">
                        <div class="row g-3 align-items-end">
                            <div class="col-12 col-md-4">
                                <label class="form-label" for="pick-class">Class</label>
                                <select class="form-select" id="pick-class" name="class">
                                    <?php foreach ($classes as $value => $label): ?>
                                        <option value="<?php echo fee_h($value); ?>" <?php echo $value === $class ? 'selected' : ''; ?>>
                                            <?php echo fee_h($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label" for="pick-section">Section</label>
                                <select class="form-select" id="pick-section" name="section">
                                    <?php foreach ($sections as $value): ?>
                                        <option value="<?php echo fee_h($value); ?>" <?php echo $value === $section ? 'selected' : ''; ?>>
                                            <?php echo fee_h($value); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <button type="submit" class="btn btn-secondary w-100">
                                    <i class='bx bx-search-alt'></i>&nbsp; Find students
                                </button>
                            </div>
                        </div>
                    </form>

                    <hr>

                    <?php if (!$students): ?>
                        <p class="container text-muted mb-0">
                            No student is in <?php echo fee_h(fee_class_label($class) . ' ' . $section); ?> yet.
                        </p>
                    <?php else: ?>
                        <form method="post" action="fees.php" class="container" id="record-payment-form">
                            <input type="hidden" name="action" value="record_payment">
                            <input type="hidden" name="class" value="<?php echo fee_h($class); ?>">
                            <input type="hidden" name="section" value="<?php echo fee_h($section); ?>">

                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label" for="payment-student">Student</label>
                                    <select class="form-select" id="payment-student" name="student_id" required>
                                        <?php foreach ($students as $student): ?>
                                            <?php
                                            $paid = isset($paidMap[$student['id']]) ? $paidMap[$student['id']] : 0.0;
                                            $owed = max(0, round($classFee - $paid, 2));
                                            ?>
                                            <option value="<?php echo fee_h($student['id']); ?>" data-balance="<?php echo fee_h($owed); ?>">
                                                <?php echo fee_h(trim($student['fname'] . ' ' . $student['lname'])); ?>
                                                &mdash; balance <?php echo fee_h(b44_money($owed)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label" for="payment-amount">Amount received (<?php echo fee_h($currency); ?>)</label>
                                    <input type="number" class="form-control" id="payment-amount" name="amount"
                                        min="0" step="0.01" required
                                        value="<?php echo $classFee > 0 ? fee_h($classFee) : ''; ?>">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="payment-method">Paid by</label>
                                    <select class="form-select" id="payment-method" name="method">
                                        <?php foreach ($methods as $value => $label): ?>
                                            <option value="<?php echo fee_h($value); ?>"><?php echo fee_h($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="payment-date">Date paid</label>
                                    <input type="date" class="form-control" id="payment-date" name="paid_on"
                                        value="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="payment-note">Note (optional)</label>
                                    <input type="text" class="form-control" id="payment-note" name="note"
                                        maxlength="255" placeholder="e.g. first instalment">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-warning mt-3">
                                <i class='bx bx-save'></i>&nbsp; Save payment
                            </button>
                        </form>

                        <script>
                            // Fill the amount with what the chosen student still owes.
                            document.getElementById('payment-student').addEventListener('change', function () {
                                var owed = this.options[this.selectedIndex].getAttribute('data-balance');
                                var amount = document.getElementById('payment-amount');
                                if (owed !== null && parseFloat(owed) > 0) {
                                    amount.value = parseFloat(owed).toFixed(2);
                                }
                            });
                        </script>
                    <?php endif; ?>
                </div>

                <!-- Term fee per class -->
                <div class="attendenceTable" style="display: block; margin-top: 24px;">
                    <div class="header">
                        <i class='bx bx-purchase-tag'></i>
                        <h3>Class fee &mdash; <?php echo fee_h($term . ' ' . $year); ?></h3>
                    </div>
                    <hr>

                    <form method="post" action="fees.php" class="container">
                        <input type="hidden" name="action" value="save_fee">
                        <input type="hidden" name="class" value="<?php echo fee_h($class); ?>">
                        <input type="hidden" name="section" value="<?php echo fee_h($section); ?>">
                        <div class="row g-3 align-items-end">
                            <div class="col-12 col-md-5">
                                <label class="form-label" for="fee-class">Class</label>
                                <select class="form-select" id="fee-class" name="fee_class">
                                    <?php foreach ($classes as $value => $label): ?>
                                        <option value="<?php echo fee_h($value); ?>" <?php echo $value === $class ? 'selected' : ''; ?>>
                                            <?php echo fee_h($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label" for="fee-amount">Term fee (<?php echo fee_h($currency); ?>)</label>
                                <input type="number" class="form-control" id="fee-amount" name="fee_amount"
                                    min="0" step="0.01" required value="<?php echo $classFee > 0 ? fee_h($classFee) : ''; ?>">
                            </div>
                            <div class="col-12 col-md-3">
                                <button type="submit" class="btn btn-warning w-100">
                                    <i class='bx bx-check'></i>&nbsp; Save fee
                                </button>
                            </div>
                        </div>
                    </form>

                    <hr>

                    <?php if (!$structure): ?>
                        <p class="container text-muted mb-0">No class fee is set for this term yet.</p>
                    <?php else: ?>
                        <div class="table-responsive container p-0">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Class</th>
                                        <th class="text-end">Term fee</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($classes as $value => $label): ?>
                                        <?php if (!isset($structure[$value])) {
                                            continue;
                                        } ?>
                                        <tr>
                                            <td><?php echo fee_h($label); ?></td>
                                            <td class="text-end"><?php echo fee_h(b44_money($structure[$value])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Recent payments -->
                <div class="attendenceTable" style="display: block; margin-top: 24px;">
                    <div class="header">
                        <i class='bx bx-receipt'></i>
                        <h3>Recent payments</h3>
                    </div>
                    <hr>

                    <?php if (!$recent): ?>
                        <p class="container text-muted mb-0">No payment has been recorded yet.</p>
                    <?php else: ?>
                        <div class="table-responsive container p-0">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Receipt</th>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <th class="text-end">Amount</th>
                                        <th>Paid by</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent as $payment): ?>
                                        <tr>
                                            <td><?php echo fee_h(date('d M Y', strtotime($payment['paid_on']))); ?></td>
                                            <td><?php echo fee_h($payment['receipt_no']); ?></td>
                                            <td><?php echo fee_h(trim($payment['fname'] . ' ' . $payment['lname'])); ?></td>
                                            <td><?php echo fee_h(fee_class_label($payment['class']) . ' ' . $payment['section']); ?></td>
                                            <td class="text-end"><?php echo fee_h(b44_money($payment['amount'], $payment['currency'])); ?></td>
                                            <td><?php echo fee_h(fee_method_label($payment['method'])); ?></td>
                                            <td class="text-end">
                                                <a class="btn btn-sm btn-outline-dark"
                                                    href="receipt.php?id=<?php echo urlencode($payment['id']); ?>">Receipt</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </main>
</div>

<?php include('partials/_footer.php'); ?>
