<?php
require_once __DIR__ . '/../includes/init.php';
require_login('client');

$client = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid request token. Please submit again.');
        redirect('/client/request_service');
    }

    $title = trim((string)($_POST['project_name'] ?? ''));
    $category = trim((string)($_POST['service_type'] ?? ''));
    $description = trim((string)($_POST['details'] ?? ''));
    $startDate = trim((string)($_POST['expected_date'] ?? ''));

    if ($title === '' || $category === '') {
        set_flash('error', 'Project name and service type are required.');
        redirect('/client/request_service');
    }

    try {
        $pdo = app_pdo();
        $stmt = $pdo->prepare(
            'insert into service_requests
                (client_id, request_title, category, description, expected_start, status)
             values
                (:client_id, :title, :category, :description, :start_date, \'submitted\')'
        );
        $stmt->execute([
            ':client_id' => $client['id'],
            ':title' => $title,
            ':category' => $category,
            ':description' => $description !== '' ? $description : null,
            ':start_date' => $startDate !== '' ? $startDate : null,
        ]);
        set_flash('success', 'Service request submitted successfully.');
    }
    catch (Throwable $e) {
        set_flash('error', 'Unable to submit request right now. Please try again.');
    }

    redirect('client/request_service.php');
}

$pageTitle = 'Request Service';
$activeNav = '';

require_once __DIR__ . '/../includes/header.php';
?>

<section class="container">
    <section class="card">
        <h2>Request Services</h2>
        <p class="notice">Submit a software or hardware service request to the AIT team.</p>

        <form method="post" action="<?php echo h(url('/client/request_service')); ?>" class="mt-1">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="service_type">Service Type</label>
                    <select id="service_type" name="service_type" required>
                        <option value="">Select</option>
                        <option value="software">Software</option>
                        <option value="hardware">Hardware</option>
                        <option value="talent">Talent / Staffing</option>
                        <option value="amc">IT AMC &amp; Support</option>
                        <option value="cloud">Cloud / Infrastructure</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="expected_date">Expected Start Date</label>
                    <input id="expected_date" name="expected_date" type="date">
                </div>

                <div class="form-group form-group-full">
                    <label for="project_name">Project / Requirement Name</label>
                    <input id="project_name" name="project_name" type="text" required>
                </div>

                <div class="form-group form-group-full">
                    <label for="details">Requirement Details</label>
                    <textarea id="details" name="details"
                              placeholder="Describe your requirements in detail."></textarea>
                </div>
            </div>

            <div class="actions mt-1">
                <button class="btn" type="submit">Submit Request</button>
                <a class="btn btn-outline" href="<?php echo h(url('/client/dashboard')); ?>">Back to Dashboard</a>
            </div>
        </form>
    </section>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
