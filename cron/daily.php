<?php
/**
 * Daily job: creates monthly bills and sends due / overdue reminders.
 * Add to cPanel > Cron Jobs (once a day, e.g. 7:00 AM):
 *   php /home/USER/public_html/cron/daily.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$_SERVER['SCRIPT_NAME'] = 'cron.php';
require dirname(__DIR__) . '/includes/bootstrap.php';
daily_tasks(true);
echo date('c') . " Esru daily tasks done\n";
