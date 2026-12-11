<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Csrf;
use SeatPass\Core\Database;
use SeatPass\Core\Session;
use SeatPass\Core\View;
use SeatPass\Models\User;
use SeatPass\Services\AuthService;

Auth::requireAuth();

$sessionUser = Auth::user();
assert($sessionUser !== null);

$profileErrors = [];
$passwordErrors = [];
$profileValues = [
    'name' => $sessionUser['name'],
    'email' => $sessionUser['email'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!Csrf::verifyRequest()) {
        Session::flash('danger', 'Your form token expired. Please try again.');
        View::redirect('/profile.php');
    }

    try {
        $authService = new AuthService(new User(Database::getConnection()));

        if ($action === 'update_profile') {
            $profileValues['name'] = trim((string) ($_POST['name'] ?? ''));
            $profileValues['email'] = trim((string) ($_POST['email'] ?? ''));

            $result = $authService->updateProfile($sessionUser['id'], $_POST);
            if ($result['ok'] && $result['user'] !== null) {
                Session::loginUser($result['user']);
                Session::flash('success', 'Your profile has been updated.');
                View::redirect('/profile.php');
            }
            $profileErrors = $result['errors'];
        } elseif ($action === 'change_password') {
            $result = $authService->changePassword($sessionUser['id'], $_POST);
            if ($result['ok']) {
                Session::flash('success', 'Your password has been changed.');
                View::redirect('/profile.php');
            }
            $passwordErrors = $result['errors'];
        }
    } catch (Throwable $e) {
        Session::flash('danger', 'Unable to save changes right now. Please verify database connectivity.');
        View::redirect('/profile.php');
    }
}

$pageTitle = 'My Profile — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Account Profile</h1>
        <p class="text-muted mb-0">
            Role: <span class="badge text-bg-primary text-capitalize"><?= View::e($sessionUser['role']) ?></span>
        </p>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <h2 class="h5 fw-semibold mb-3">Profile Details</h2>
                <form method="post" action="<?= View::e(View::url('/profile.php')) ?>" class="needs-validation" novalidate>
                    <?= Csrf::input() ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="mb-3">
                        <label for="profile_name" class="form-label">Full Name</label>
                        <input
                            type="text"
                            id="profile_name"
                            name="name"
                            class="form-control <?= isset($profileErrors['name']) ? 'is-invalid' : '' ?>"
                            value="<?= View::e($profileValues['name']) ?>"
                            minlength="2"
                            maxlength="100"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($profileErrors['name'] ?? 'Please enter your full name (2-100 characters).') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="profile_email" class="form-label">Email Address</label>
                        <input
                            type="email"
                            id="profile_email"
                            name="email"
                            class="form-control <?= isset($profileErrors['email']) ? 'is-invalid' : '' ?>"
                            value="<?= View::e($profileValues['email']) ?>"
                            maxlength="191"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($profileErrors['email'] ?? 'Please enter a valid email address.') ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Save Profile</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <h2 class="h5 fw-semibold mb-3">Change Password</h2>
                <form method="post" action="<?= View::e(View::url('/profile.php')) ?>" class="needs-validation" novalidate>
                    <?= Csrf::input() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current Password</label>
                        <input
                            type="password"
                            id="current_password"
                            name="current_password"
                            class="form-control <?= isset($passwordErrors['current_password']) ? 'is-invalid' : '' ?>"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($passwordErrors['current_password'] ?? 'Please enter your current password.') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label">New Password</label>
                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            class="form-control <?= isset($passwordErrors['new_password']) ? 'is-invalid' : '' ?>"
                            minlength="8"
                            required
                        >
                        <div class="form-text">Minimum 8 characters, including at least 1 letter and 1 number.</div>
                        <div class="invalid-feedback">
                            <?= View::e($passwordErrors['new_password'] ?? 'Please enter a valid new password.') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="new_password_confirm" class="form-label">Confirm New Password</label>
                        <input
                            type="password"
                            id="new_password_confirm"
                            name="new_password_confirm"
                            class="form-control <?= isset($passwordErrors['new_password_confirm']) ? 'is-invalid' : '' ?>"
                            data-match-target="#new_password"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($passwordErrors['new_password_confirm'] ?? 'Password confirmation must match.') ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-outline-primary">Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
