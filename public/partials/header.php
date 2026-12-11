<?php

declare(strict_types=1);

use SeatPass\Core\Auth;
use SeatPass\Core\Csrf;
use SeatPass\Core\Session;
use SeatPass\Core\View;

$currentUser = Auth::user();
$flashes = Session::consumeFlashes();
$currentPath = basename((string) parse_url($_SERVER['REQUEST_URI'] ?? '/index.php', PHP_URL_PATH));
if ($currentPath === '' || $currentPath === 'public') {
    $currentPath = 'index.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= View::e(Csrf::token()) ?>">
    <title><?= View::e($pageTitle ?? 'SeatPass') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= View::e(View::url('/assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= View::e(View::url('/index.php')) ?>">
            <span class="brand-badge">SP</span>
            <span>SeatPass</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $currentPath === 'index.php' ? 'active' : '' ?>" href="<?= View::e(View::url('/index.php')) ?>">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($currentPath === 'events.php' || $currentPath === 'event.php') ? 'active' : '' ?>" href="<?= View::e(View::url('/events.php')) ?>">Events</a>
                </li>
                <?php if ($currentUser !== null): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPath === 'my-tickets.php' ? 'active' : '' ?>" href="<?= View::e(View::url('/my-tickets.php')) ?>">My Tickets</a>
                    </li>
                <?php endif; ?>
                <?php if (Auth::isOrganiserOrAdmin()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPath === 'manage-events.php' ? 'active' : '' ?>" href="<?= View::e(View::url('/manage-events.php')) ?>">Manage Events</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPath === 'check-in.php' ? 'active' : '' ?>" href="<?= View::e(View::url('/check-in.php')) ?>">Check-In</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPath === 'dashboard.php' ? 'active' : '' ?>" href="<?= View::e(View::url('/dashboard.php')) ?>">Dashboard</a>
                    </li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <?php if ($currentUser !== null): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPath === 'profile.php' ? 'active' : '' ?>" href="<?= View::e(View::url('/profile.php')) ?>">
                            <?= View::e($currentUser['name']) ?>
                            <span class="badge text-bg-secondary ms-1 text-capitalize"><?= View::e($currentUser['role']) ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <form method="post" action="<?= View::e(View::url('/logout.php')) ?>" class="d-inline">
                            <?= Csrf::input() ?>
                            <button type="submit" class="btn btn-outline-light btn-sm">Log out</button>
                        </form>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPath === 'login.php' ? 'active' : '' ?>" href="<?= View::e(View::url('/login.php')) ?>">Log in</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-primary btn-sm" href="<?= View::e(View::url('/signup.php')) ?>">Sign up</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container py-4 flex-grow-1">
    <?php foreach ($flashes as $flash): ?>
        <?php
        $alertType = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true)
            ? $flash['type']
            : 'info';
        ?>
        <div class="alert alert-<?= View::e($alertType) ?> alert-dismissible fade show" role="alert">
            <?= View::e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>
