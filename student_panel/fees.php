<?php include("../assets/noSessionRedirect.php"); ?>
<?php include("./verifyRoleRedirect.php"); ?>
<?php
// A student's own fees: the term fee, what has been paid, the balance and the
// receipt of every payment the school recorded.
include_once("../assets/config.php");
include_once("../assets/fees.php");

function fee_h($value)
{
    return htmlspecialchars((string) $value);
}

$school = b44_school();
$term = $school['current_term'] !== '' ? $school['current_term'] : 'First Term';
$year = $school['academic_year'] !== '' ? $school['academic_year'] : date('Y');
$currency = $school['currency'] !== '' ? $school['currency'] : 'LRD';
$studentId = isset($_SESSION['uid']) ? $_SESSION['uid'] : '';

$student = null;
$stmt = mysqli_prepare($conn, "SELECT * FROM `students` WHERE `id` = ? AND `school_id` = ?");
if ($stmt) {
    $schoolId = b44_school_id();
    mysqli_stmt_bind_param($stmt, "si", $studentId, $schoolId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $student = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);
}

$summary = $student
    ? fee_student_term_summary($conn, $student, $term, $year)
    : ['expected' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
$payments = $student ? fee_student_payments($conn, $studentId) : [];

// A receipt is only shown to the student it was written for.
$receiptId = isset($_GET['receipt']) ? trim((string) $_GET['receipt']) : '';
$receipt = $receiptId !== '' ? fee_payment($conn, $receiptId) : null;
if ($receipt && $receipt['student_id'] !== $studentId) {
    $receipt = null;
}
$receiptBalance = $summary['balance'];
if ($receipt) {
    $receiptSummary = fee_student_term_summary($conn, $student, $receipt['term'], $receipt['academic_year']);
    $receiptBalance = $receiptSummary['balance'];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Fees</title>

    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Sharp" rel="stylesheet">
    <link rel="shortcut icon" href="../images/1.png">
    <link rel="stylesheet" href="style.css">

    <style>
        body {
            overflow-y: scroll;
        }

        .fee-page {
            width: 92%;
            max-width: 900px;
            margin: 2rem auto 3rem;
        }

        .fee-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin: 1rem 0 1.5rem;
        }

        .fee-card {
            flex: 1 1 180px;
            padding: 16px;
            border-radius: 10px;
            background: #fff;
            color: #111;
            border: 1px solid #e2e6ea;
        }

        .fee-card small {
            display: block;
            font-size: 12px;
            letter-spacing: .5px;
            text-transform: uppercase;
            color: #6b7280;
            margin-bottom: 6px;
        }

        .fee-card strong {
            font-size: 20px;
        }

        .fee-table {
            width: 100%;
            border-collapse: collapse;
            background: #fff;
            color: #111;
            border-radius: 10px;
            overflow: hidden;
            font-size: 14px;
        }

        .fee-table th,
        .fee-table td {
            padding: 10px 8px;
            border-bottom: 1px solid #eef0f2;
            text-align: left;
        }

        .fee-table th {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .4px;
            color: #6b7280;
        }

        .fee-table td.num,
        .fee-table th.num {
            text-align: right;
        }

        .fee-table a {
            color: #1d4ed8;
        }

        .fee-print-bar {
            display: flex;
            gap: 10px;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin: 1rem 0;
        }

        .fee-print-bar a,
        .fee-print-bar button {
            font: inherit;
            font-size: 14px;
            padding: 8px 14px;
            border-radius: 8px;
            border: 1px solid #111;
            background: #fff;
            color: #111;
            text-decoration: none;
            cursor: pointer;
        }

        .fee-print-bar button {
            background: #111;
            color: #fff;
        }

        @media print {
            header,
            .fee-print-bar {
                display: none;
            }

            .fee-page {
                width: 100%;
                margin: 0;
            }
        }
    </style>
</head>

<body>
    <header>
        <div class="logo">
            <img src="./images/logo.png" alt="">
            <h2>E<span class="danger">R</span>P</h2>
        </div>
        <div class="navbar">
            <a href="index.php">
                <span class="material-icons-sharp">home</span>
                <h3>Home</h3>
            </a>
            <a href="timetable.php">
                <span class="material-icons-sharp">today</span>
                <h3>Time Table</h3>
            </a>
            <a href="exam.php">
                <span class="material-icons-sharp">grid_view</span>
                <h3>Examination</h3>
            </a>
            <a href="report-card.php">
                <span class="material-icons-sharp">description</span>
                <h3>Report Card</h3>
            </a>
            <a href="fees.php" class="active">
                <span class="material-icons-sharp">receipt_long</span>
                <h3>My Fees</h3>
            </a>
            <a href="workspace.php">
                <span class="material-icons-sharp">folder</span>
                <h3>Workspace</h3>
            </a>
            <a href="password.php">
                <span class="material-icons-sharp">password</span>
                <h3>Change Password</h3>
            </a>
            <a href="logout.php">
                <span class="material-icons-sharp">logout</span>
                <h3>Logout</h3>
            </a>
        </div>
        <div class="theme-toggler">
            <span class="material-icons-sharp active">light_mode</span>
            <span class="material-icons-sharp">dark_mode</span>
        </div>
    </header>

    <main>
        <div class="fee-page">
            <?php if (!$student): ?>
                <h2>My Fees</h2>
                <p>Your student record could not be found. Please contact the school office.</p>
            <?php elseif ($receipt): ?>
                <div class="fee-print-bar">
                    <a href="fees.php">&larr; Back to my fees</a>
                    <button type="button" onclick="window.print()">Print receipt</button>
                </div>
                <?php echo fee_receipt_markup($receipt, $school, $receiptBalance); ?>
            <?php else: ?>
                <h2>My Fees</h2>
                <p style="color:#6b7280;font-size:14px;">
                    <?php echo fee_h($term . ' ' . $year); ?>
                    &middot; <?php echo fee_h(fee_class_label($student['class']) . ' ' . $student['section']); ?>
                </p>

                <div class="fee-summary">
                    <div class="fee-card">
                        <small>Term fee</small>
                        <strong><?php echo fee_h(b44_money($summary['expected'])); ?></strong>
                    </div>
                    <div class="fee-card">
                        <small>Paid</small>
                        <strong><?php echo fee_h(b44_money($summary['paid'])); ?></strong>
                    </div>
                    <div class="fee-card">
                        <small>Balance</small>
                        <strong><?php echo fee_h(b44_money($summary['balance'])); ?></strong>
                    </div>
                </div>

                <h3 style="margin-bottom:8px;">Payments</h3>
                <?php if (!$payments): ?>
                    <p style="color:#6b7280;">No payment has been recorded for you yet.</p>
                <?php else: ?>
                    <table class="fee-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Receipt</th>
                                <th>Term</th>
                                <th>Paid by</th>
                                <th class="num">Amount</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td><?php echo fee_h(date('d M Y', strtotime($payment['paid_on']))); ?></td>
                                    <td><?php echo fee_h($payment['receipt_no']); ?></td>
                                    <td><?php echo fee_h(trim($payment['term'] . ' ' . $payment['academic_year'])); ?></td>
                                    <td><?php echo fee_h(fee_method_label($payment['method'])); ?></td>
                                    <td class="num"><?php echo fee_h(b44_money($payment['amount'], $payment['currency'])); ?></td>
                                    <td><a href="fees.php?receipt=<?php echo urlencode($payment['id']); ?>">Receipt</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>
</body>

<script src="app.js"></script>

</html>
