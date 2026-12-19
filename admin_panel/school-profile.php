<?php include("../assets/noSessionRedirect.php"); ?>
<?php include("./verifyRoleRedirect.php"); ?>
<?php
// School profile: the details every report card, receipt and message prints.
$saved = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_school_profile'])) {
    $name = trim(isset($_POST['name']) ? $_POST['name'] : '');
    $motto = trim(isset($_POST['motto']) ? $_POST['motto'] : '');
    $address = trim(isset($_POST['address']) ? $_POST['address'] : '');
    $city = trim(isset($_POST['city']) ? $_POST['city'] : '');
    $county = trim(isset($_POST['county']) ? $_POST['county'] : '');
    $phone = trim(isset($_POST['phone']) ? $_POST['phone'] : '');
    $email = trim(isset($_POST['email']) ? $_POST['email'] : '');
    $currency = trim(isset($_POST['currency']) ? $_POST['currency'] : 'LRD');
    $academicYear = trim(isset($_POST['academic_year']) ? $_POST['academic_year'] : '');
    $currentTerm = trim(isset($_POST['current_term']) ? $_POST['current_term'] : '');
    $termsPerYear = (int) (isset($_POST['terms_per_year']) ? $_POST['terms_per_year'] : 3);

    if (!in_array($currency, ['LRD', 'USD'], true)) {
        $currency = 'LRD';
    }
    if ($termsPerYear < 1 || $termsPerYear > 4) {
        $termsPerYear = 3;
    }

    if ($name === '') {
        $error = 'The school name cannot be empty.';
    } else {
        $schoolId = b44_school_id();
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE `schools`
                SET `name` = ?, `motto` = ?, `address` = ?, `city` = ?, `county` = ?,
                    `phone` = ?, `email` = ?, `currency` = ?, `academic_year` = ?,
                    `current_term` = ?, `terms_per_year` = ?
              WHERE `s_no` = ?"
        );
        mysqli_stmt_bind_param(
            $stmt,
            'ssssssssssii',
            $name,
            $motto,
            $address,
            $city,
            $county,
            $phone,
            $email,
            $currency,
            $academicYear,
            $currentTerm,
            $termsPerYear,
            $schoolId
        );
        $saved = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$saved) {
            $error = 'We could not save the school profile. Please try again.';
        }
    }
}

$school = b44_school();
include('partials/_header.php');
?>

<!-- Sidebar -->
<?php include('partials/_sidebar.php') ?>
<input type="hidden" value="13" id="checkFileName">
<!-- End of Sidebar -->

<!-- Main Content -->
<div class="content">
    <?php include("partials/_navbar.php"); ?>

    <main>
        <div class="header">
            <div class="left">
                <h1>School Profile</h1>
                <ul class="breadcrumb">
                    <li><a href="#"></a></li>
                </ul>
            </div>
        </div>

        <div class="bottom-data">
            <div class="orders">
                <div class="tab-content">
                    <div class="tab-pane active" id="home" role="tabpanel" tabindex="0">
                        <br>
                        <div class="attendenceTable" style="display: block;">
                            <div class="header">
                                <i class='bx bx-building-house'></i>
                                <h3><?php echo htmlspecialchars($school['name']); ?></h3>
                            </div>
                            <hr>

                            <?php if ($saved): ?>
                                <div class="alert alert-success py-2">School profile saved.</div>
                            <?php endif; ?>
                            <?php if ($error !== ''): ?>
                                <div class="alert alert-danger py-2"><?php echo htmlspecialchars($error); ?></div>
                            <?php endif; ?>

                            <form method="post" action="school-profile.php" class="container p-0">
                                <div class="row">
                                    <div class="col-12 col-md-6 mb-3">
                                        <label for="name" class="form-label">School name</label>
                                        <input type="text" class="form-control" id="name" name="name" required
                                            value="<?php echo htmlspecialchars($school['name']); ?>">
                                    </div>
                                    <div class="col-12 col-md-6 mb-3">
                                        <label for="motto" class="form-label">Motto</label>
                                        <input type="text" class="form-control" id="motto" name="motto"
                                            value="<?php echo htmlspecialchars($school['motto']); ?>">
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label for="address" class="form-label">Address</label>
                                        <input type="text" class="form-control" id="address" name="address"
                                            value="<?php echo htmlspecialchars($school['address']); ?>">
                                    </div>
                                    <div class="col-12 col-md-6 mb-3">
                                        <label for="city" class="form-label">City or town</label>
                                        <input type="text" class="form-control" id="city" name="city"
                                            value="<?php echo htmlspecialchars($school['city']); ?>">
                                    </div>
                                    <div class="col-12 col-md-6 mb-3">
                                        <label for="county" class="form-label">County</label>
                                        <input type="text" class="form-control" id="county" name="county"
                                            value="<?php echo htmlspecialchars($school['county']); ?>">
                                    </div>
                                    <div class="col-12 col-md-6 mb-3">
                                        <label for="phone" class="form-label">Phone</label>
                                        <input type="tel" class="form-control" id="phone" name="phone"
                                            value="<?php echo htmlspecialchars($school['phone']); ?>">
                                    </div>
                                    <div class="col-12 col-md-6 mb-3">
                                        <label for="email" class="form-label">Email</label>
                                        <input type="email" class="form-control" id="email" name="email"
                                            value="<?php echo htmlspecialchars($school['email']); ?>">
                                    </div>
                                </div>

                                <hr>

                                <div class="row">
                                    <div class="col-12 col-md-3 mb-3">
                                        <label for="currency" class="form-label">Currency</label>
                                        <select class="form-select" id="currency" name="currency">
                                            <option value="LRD" <?php echo $school['currency'] === 'LRD' ? 'selected' : ''; ?>>LRD (Liberian dollar)</option>
                                            <option value="USD" <?php echo $school['currency'] === 'USD' ? 'selected' : ''; ?>>USD (US dollar)</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-3 mb-3">
                                        <label for="academic_year" class="form-label">Academic year</label>
                                        <input type="text" class="form-control" id="academic_year" name="academic_year"
                                            placeholder="2026/2027"
                                            value="<?php echo htmlspecialchars($school['academic_year']); ?>">
                                    </div>
                                    <div class="col-12 col-md-3 mb-3">
                                        <label for="current_term" class="form-label">Current term</label>
                                        <select class="form-select" id="current_term" name="current_term">
                                            <?php foreach (['First Term', 'Second Term', 'Third Term'] as $term): ?>
                                                <option value="<?php echo $term; ?>" <?php echo $school['current_term'] === $term ? 'selected' : ''; ?>>
                                                    <?php echo $term; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-3 mb-3">
                                        <label for="terms_per_year" class="form-label">Terms per year</label>
                                        <input type="number" class="form-control" id="terms_per_year" name="terms_per_year"
                                            min="1" max="4" value="<?php echo (int) $school['terms_per_year']; ?>">
                                    </div>
                                </div>

                                <button type="submit" name="save_school_profile" value="1" class="btn btn-warning">
                                    Save changes
                                </button>
                            </form>

                            <hr>
                            <p class="text-muted small mb-0">
                                School ID: <strong><?php echo htmlspecialchars($school['id']); ?></strong>
                                &middot; Workspace: <strong><?php echo htmlspecialchars($school['slug']); ?></strong>
                                &middot; Status: <strong><?php echo htmlspecialchars($school['status']); ?></strong>
                                &middot; Joined: <strong><?php echo htmlspecialchars($school['created_at']); ?></strong>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include('partials/_footer.php'); ?>
