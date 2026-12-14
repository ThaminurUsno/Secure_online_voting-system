<?php
require_once __DIR__ . '/config/bootstrap.php';

(new AuthController())->logout();
redirect('index.php?logout=1');
