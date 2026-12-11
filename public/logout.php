<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Csrf;
use SeatPass\Core\Session;
use SeatPass\Core\View;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::verifyRequest()) {
    Session::flash('danger', 'Invalid logout request.');
    View::redirect('/index.php');
}

Session::logoutUser();
Session::flash('info', 'You have been logged out.');
View::redirect('/login.php');
