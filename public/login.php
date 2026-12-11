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
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));

    if (!Csrf::verifyRequest()) {
        $errors['general'] = 'Your session form token expired. Please try logging in again.';
    } else {
        try {
            $authService = new AuthService(new User(Database::getConnection()));
            $result = $authService->attemptLogin($_POST);

            if ($result['ok'] && $result['user'] !== null) {
                Session::loginUser($result['user']);
                Session::flash('success', 'Welcome back, ' . $result['user']['name'] . '!');
                View::redirect('/index.php');
            }

            $errors = $result['errors'];
        } catch (Throwable $e) {
            $errors['general'] = 'Unable to log in right now. Please verify your database setup.';
        }
    }
}

$pageTitle = 'Log In — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-1">Log In</h1>
                <p class="text-muted small mb-4">Access your tickets, profile, or organiser tools.</p>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-danger"><?= View::e($errors['general']) ?></div>
                <?php endif; ?>

                <form method="post" action="<?= View::e(View::url('/login.php')) ?>" class="needs-validation" novalidate>
                    <?= Csrf::input() ?>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            value="<?= View::e($email) ?>"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($errors['email'] ?? 'Please enter a valid email address.') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                            required
                        >
                        <div class="invalid-feedback">
                            <?= View::e($errors['password'] ?? 'Please enter your password.') ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Log In</button>
                </form>

                <hr class="my-4">
                <p class="text-center text-muted small mb-0">
                    Need an account? <a href="<?= View::e(View::url('/signup.php')) ?>">Sign up</a>.
                </p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
