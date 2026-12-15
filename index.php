<?php
require __DIR__ . '/includes/bootstrap.php';
$u = current_user();
redirect($u ? ($u['role'] === 'admin' ? 'admin/' : 'tenant/') : 'login.php');
