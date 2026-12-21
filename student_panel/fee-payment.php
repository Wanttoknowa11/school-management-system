<?php
// The old demo payment page showed hard-coded amounts that were never saved.
// Fees are now recorded by the school office, so students see their real
// balance and receipts on the fees page.
header('Location: fees.php');
exit();
