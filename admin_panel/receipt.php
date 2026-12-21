<?php include("../assets/noSessionRedirect.php"); ?>
<?php include("./verifyRoleRedirect.php"); ?>
<?php
// Printable receipt for one payment the school collected.
include_once('../assets/fees.php');

$school = b44_school();
$paymentId = isset($_GET['id']) ? trim((string) $_GET['id']) : '';
$payment = $paymentId !== '' ? fee_payment($conn, $paymentId) : null;

$summary = ['balance' => 0.0];
if ($payment) {
    $student = ['id' => $payment['student_id'], 'class' => $payment['class']];
    $summary = fee_student_term_summary($conn, $student, $payment['term'], $payment['academic_year']);
} else {
    http_response_code(404);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Receipt</title>
    <link rel="icon" type="image/x-icon" href="../images/1.png">
    <style>
        body {
            margin: 0;
            padding: 20px 12px 40px;
            background: #eef1f4;
            font-family: Arial, Helvetica, sans-serif;
        }

        .toolbar {
            max-width: 640px;
            margin: 0 auto 16px;
            display: flex;
            gap: 10px;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }

        .toolbar a,
        .toolbar button {
            font: inherit;
            font-size: 14px;
            padding: 9px 16px;
            border-radius: 8px;
            border: 1px solid #111;
            background: #fff;
            color: #111;
            text-decoration: none;
            cursor: pointer;
        }

        .toolbar button {
            background: #111;
            color: #fff;
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .toolbar {
                display: none;
            }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <a href="fees.php">&larr; Back to fees</a>
        <?php if ($payment): ?>
            <button type="button" onclick="window.print()">Print receipt</button>
        <?php endif; ?>
    </div>

    <?php
    if ($payment) {
        echo fee_receipt_markup($payment, $school, $summary['balance']);
    } else {
        echo '<p style="max-width:640px;margin:0 auto;padding:24px;background:#fff;border-radius:10px;">'
            . 'This receipt was not found for your school.</p>';
    }
    ?>
</body>

</html>
