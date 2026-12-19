<?php include('partials/_header.php') ?>

<?php
include_once('../assets/reportCard.php');

rc_ensure_schema($conn);

$class = isset($_GET['class']) && $_GET['class'] !== '' ? $_GET['class'] : '12c';
$section = isset($_GET['section']) && $_GET['section'] !== '' ? $_GET['section'] : 'A';
$sessions = rc_sessions($conn);
$sessionYear = isset($_GET['session']) ? (int)$_GET['session'] : rc_current_session_year();
if (!in_array($sessionYear, $sessions, true)) {
    $sessionYear = rc_current_session_year();
}
$studentId = isset($_GET['student']) ? $_GET['student'] : '';
$student = $studentId !== '' ? rc_student($conn, $studentId) : null;
$students = rc_class_students($conn, $class, $section);
?>

<!-- Sidebar -->
<?php include('partials/_sidebar.php') ?>
<input type="hidden" value="10" id="checkFileName">
<!-- End of Sidebar -->

<!-- Main Content -->
<div class="content">
    <!-- Navbar -->
    <?php include("partials/_navbar.php"); ?>
    <!-- End of Navbar -->

    <main>
        <div class="header">
            <div class="left">
                <h1>Report Card</h1>
            </div>
        </div>

        <div class="bottom-data">
            <div class="orders">
                <div class="header">
                    <i class='bx bx-file'></i>
                    <h3>Class, Section &amp; School Year</h3>
                </div>
                <hr>

                <form method="get" action="report-card.php" class="container" style="display:flex;gap:14px;flex-wrap:wrap;align-items:flex-end;">
                    <div>
                        <label class="form-label" for="rc-class">Class</label>
                        <select class="form-select" name="class" id="rc-class">
                            <?php include('partials/select_classes.php') ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="rc-section">Section</label>
                        <select class="form-select" name="section" id="rc-section">
                            <option>A</option>
                            <option>B</option>
                            <option>C</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="rc-session">School Year</label>
                        <select class="form-select" name="session" id="rc-session">
                            <?php foreach ($sessions as $year): ?>
                                <option value="<?php echo $year; ?>" <?php echo $year === $sessionYear ? 'selected' : ''; ?>>
                                    <?php echo rc_session_label($year); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button class="btn btn-primary" type="submit"><i class='bx bx-search-alt'></i>&nbsp; Find</button>
                    </div>
                </form>

                <hr>

                <?php if ($student): ?>
                    <div class="mb-3">
                        <a class="btn btn-secondary btn-sm"
                            href="report-card.php?class=<?php echo urlencode($class); ?>&section=<?php echo urlencode($section); ?>&session=<?php echo $sessionYear; ?>">
                            <i class='bx bx-arrow-back'></i>&nbsp; Back to student list
                        </a>
                    </div>
                    <?php echo rc_render_card($conn, $student, $sessionYear); ?>
                <?php else: ?>
                    <div class="students-table">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Roll No.</th>
                                    <th scope="col">Name</th>
                                    <th scope="col">Report Card</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($students)): ?>
                                    <tr>
                                        <td colspan="4" style="text-align:center;">No students in this class and section.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($students as $index => $row): ?>
                                        <tr>
                                            <td><?php echo $index + 1; ?>.&nbsp;</td>
                                            <td><?php echo htmlspecialchars($row['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars(ucwords(strtolower($row['fname'] . ' ' . $row['lname'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <a class="btn btn-warning btn-sm"
                                                    href="report-card.php?class=<?php echo urlencode($class); ?>&section=<?php echo urlencode($section); ?>&session=<?php echo $sessionYear; ?>&student=<?php echo urlencode($row['id']); ?>">
                                                    View Report Card
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<script>
    document.getElementById('rc-class').value = <?php echo json_encode($class); ?>;
    document.getElementById('rc-section').value = <?php echo json_encode($section); ?>;
</script>

<?php include('partials/_footer.php'); ?>
