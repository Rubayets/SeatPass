<?php

declare(strict_types=1);

use SeatPass\Core\View;

require __DIR__ . '/header.php';
?>
<div class="row justify-content-center py-5">
    <div class="col-md-7 col-lg-6 text-center">
        <div class="card shadow-sm border-0 p-4 p-md-5">
            <p class="display-4 fw-bold text-primary mb-2"><?= (int) ($errorCode ?? 404) ?></p>
            <h1 class="h3 fw-semibold mb-3"><?= View::e($errorTitle ?? 'Page Not Found') ?></h1>
            <p class="text-muted mb-4"><?= View::e($errorMessage ?? 'The page you are looking for does not exist or has been moved.') ?></p>
            <div>
                <a href="<?= View::e(View::url('/index.php')) ?>" class="btn btn-primary">Back to Home</a>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
