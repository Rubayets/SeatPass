<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\View;

http_response_code(404);
$pageTitle = '404 Page Not Found — SeatPass';
$errorCode = 404;
$errorTitle = 'Page Not Found';
$errorMessage = 'Sorry, the page you requested does not exist or has been moved.';

require __DIR__ . '/partials/error.php';
