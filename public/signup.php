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

Auth::requireGuest();

$errors = [];
$old = [
    'name' => '',
    'email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name'] = trim((string) ($_POST['name'] ?? ''));
    $old['email'] = trim((string) ($_POST['email'] ?? ''));

    if (!Csrf::verifyRequest()) {
        $errors['general'] = 'Your session form token expired. Please try submitting again.';
    } else {
        try {
            $authService = new AuthService(new User(Database::getConnection()));
            $result = $authService->registerAttendee($_POST);

            if ($result['ok'] && $result['user'] !== null) {
                Session::loginUser($result['user']);
                Session::flash('success', 'Welcome to SeatPass! Your attendee account is ready.');
                View::redirect('/index.php');
            }

            $errors = $result['errors'];
        } catch (Throwable $e) {
            $errors['general'] = 'Unable to create your account right now. Please check database connectivity.';
        }
    }
}

$pageTitle = 'Sign Up — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-7 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-1">Create an Account</h1>
                <p class="text-muted small mb-4">Sign up as an attendee to claim tickets and track waitlists.</p>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-danger"><?= View::e($errors['general']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= View::e(View::url('/signup.php')) ?>" class="needs-validation" novalidate>
                    <?= Csrf::input() ?>

                    <div class="mb-3">
                        <label for="name" class="form-label">Full Name</label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                            value="<?= View::e($old['name']) ?>"
                            minlength="2"
                            maxlength="100"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($errors['name'] ?? 'Please enter your full name (2-100 characters).') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            value="<?= View::e($old['email']) ?>"
                            maxlength="191"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($errors['email'] ?? 'Please provide a valid email address.') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                            minlength="8"
                            required
                        >
                        <div class="form-text">Minimum 8 characters, including at least 1 letter and 1 number.</div>
                        <div class="invalid-feedback">
                            <?= View::e($errors['password'] ?? 'Password must be at least 8 characters with a letter and number.') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password_confirm" class="form-label">Confirm Password</label>
                        <input
                            type="password"
                            id="password_confirm"
                            name="password_confirm"
                            class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>"
                            data-match-target="#password"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($errors['password_confirm'] ?? 'Passwords must match.') ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Create Account</button>
                </form>

                <hr class="my-4">
                <p class="text-center text-muted small mb-0">
                    Already registered? <a href="<?= View::e(View::url('/login.php')) ?>">Log in here</a>.
                </p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
